<?php
// src/Model/SurveyQuestion.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\SurveyQuestionRepository;
use TSSG\Works\Model\Traits\IsOrderedChild;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;

/**
 * SurveyQuestion model.
 *
 * One question on a Survey template. Six question types,
 * three score directions. options_json is only used by the
 * multiple_choice type; for the others it stays null.
 *
 * Score normalization to a uniform 0..100 scale lives here
 * so the public submit handler in Phase 4 can compute
 * answer_score consistently across types. Score direction
 * (positive/negative/neutral) is applied as a final step:
 * negative inverts the score, neutral excludes it from
 * avg_score by returning null.
 *
 * Soft-deleted questions are kept so historical SurveyAnswer
 * rows that reference them remain intact and renderable.
 */
class SurveyQuestion extends AbstractModel
{
    use IsOrderedChild;
    
    /**
     * Decoded options for multiple_choice. Each entry has
     * shape: ['value' => string, 'label' => string,
     * 'score' => int 0..100]. Returns [] for non-mc types
     * or when options_json is missing/invalid.
     *
     * `value` is always derived from `label` via
     * SurveyService::slugifyOptionLabel() with positional
     * collision dedup. The stored `value` field in
     * options_json is treated as a cache and ignored on
     * read -- slugifyOptions on the save path always
     * regenerates it from the label anyway, so there is no
     * scenario where the stored slug carries information the
     * label does not. This also self-heals legacy rows that
     * were seeded before slugifyOptions was wired into the
     * save path (which would otherwise have empty value
     * fields and render <input value="">).
     *
     * Empty-label options are dropped, mirroring the same
     * gate slugifyOptions uses on save.
     */
    public function options(): array
    {
        $raw = trim((string) ($this->options_json ?? ''));
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $out  = [];
        $seen = [];

        foreach ($decoded as $opt) {
            if (!is_array($opt)) {
                continue;
            }

            $label = (string) ($opt['label'] ?? '');
            if ($label === '') {
                continue;
            }

            $base  = self::slugifyOptionLabel($label);
            $value = $base;
            $i     = 2;
            while (isset($seen[$value])) {
                $value = $base . '_' . $i;
                $i++;
            }
            $seen[$value] = true;

            $out[] = [
                'value' => $value,
                'label' => $label,
                'score' => max(0, min(100, (int) ($opt['score'] ?? 0))),
            ];
        }

        return $out;
    }

    public function isMultipleChoice(): bool
    {
        return $this->question_type === Survey::Q_MULTIPLE_CHOICE;
    }

    public function isFreeText(): bool
    {
        return $this->question_type === Survey::Q_FREE_TEXT;
    }

    public function isScored(): bool
    {
        if ($this->isFreeText()) {
            return false;
        }
        // Multiple choice carries an explicit 0..100 score per
        // option, so the option set is the score source and
        // score_direction does not gate it.
        if ($this->isMultipleChoice()) {
            return true;
        }
        return $this->score_direction !== Survey::DIR_NEUTRAL;
    }

    public function isRequired(): bool
    {
        return (int) ($this->required ?? 1) === 1;
    }

    public function isDeleted(): bool
    {
        return !empty($this->deleted_at);
    }
    
    /**
     * Short label for undo banners and response payloads.
     */
    public function displayLabel(): string
    {
        $text = trim((string) ($this->question_text ?? ''));
        if ($text === '') {
            return 'New Question';
        }
        return mb_strlen($text) > 60 ? mb_substr($text, 0, 60) . '...' : $text;
    }

    /**
     * Truncate the question text for compact list display.
     */
    public function shortText(int $length = 80): string
    {
        $text = trim((string) ($this->question_text ?? ''));
        if ($text === '') {
            return '';
        }
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        return mb_substr($text, 0, $length) . "\xE2\x80\xA6";
    }

    /**
     * Normalize a raw client answer into a 0..100 score with
     * the question's score_direction applied. Returns null
     * for free_text, neutral-direction, or unparseable input.
     *
     * Used by the public submit handler in Phase 4 to populate
     * survey_answers.answer_score and feed avg_score.
     */
    public function scoreFor(mixed $rawValue): ?int
    {
        if (!$this->isScored()) {
            return null;
        }

        $base = $this->normalizeBaseScore($rawValue);
        if ($base === null) {
            return null;
        }

        // Flipping a multiple-choice score would invert the
        // per-option values the admin already set.
        if (
            !$this->isMultipleChoice()
            && $this->score_direction === Survey::DIR_NEGATIVE
        ) {
            $base = 100 - $base;
        }

        return max(0, min(100, $base));
    }

    /**
     * Type-specific raw-value -> 0..100 mapping, before any
     * direction flip.
     */
    private function normalizeBaseScore(mixed $rawValue): ?int
    {
        switch ((string) $this->question_type) {

            case Survey::Q_SCALE_5:
                $n = (int) $rawValue;
                if ($n < 1 || $n > 5) return null;
                return ($n - 1) * 25;

            case Survey::Q_SCALE_10:
                $n = (int) $rawValue;
                if ($n < 1 || $n > 10) return null;
                return (int) round((($n - 1) / 9) * 100);

            case Survey::Q_AGREE_DISAGREE:
                $n = (int) $rawValue;
                if ($n < 1 || $n > 5) return null;
                return ($n - 1) * 25;

            case Survey::Q_TRUE_FALSE:
                if ($rawValue === '' || $rawValue === null) return null;
                $truthy = in_array(
                    (string) $rawValue,
                    ['1', 'true', 'yes', 'y', 'on'],
                    true
                );
                return $truthy ? 100 : 0;

            case Survey::Q_MULTIPLE_CHOICE:
                $value = (string) $rawValue;
                foreach ($this->options() as $opt) {
                    if ($opt['value'] === $value) {
                        return (int) $opt['score'];
                    }
                }
                return null;

            default:
                return null;
        }
    }

    // -- Draft promotion

    protected function meetsMinimumCriteria(): bool
    {
        return !empty($this->survey_id)
            && trim((string) ($this->question_text ?? '')) !== '';
    }

    // -- Validation

    protected function validateQuestionText(mixed $value): true|ValidationError
    {
        $v = trim((string) $value);
        if ($v === '') {
            return new ValidationError(
                'question_text',
                'Question text is required.'
            );
        }
        if (mb_strlen($v) > 1000) {
            return new ValidationError(
                'question_text',
                'Question text is too long (1000 character limit).'
            );
        }
        return true;
    }

    protected function validateQuestionType(mixed $value): true|ValidationError
    {
        if (!array_key_exists((string) $value, Survey::questionTypes())) {
            return new ValidationError(
                'question_type',
                'Invalid question type.'
            );
        }
        return true;
    }

    protected function validateScoreDirection(mixed $value): true|ValidationError
    {
        if (!array_key_exists((string) $value, Survey::scoreDirections())) {
            return new ValidationError(
                'score_direction',
                'Invalid score direction.'
            );
        }
        return true;
    }

    protected function validateOptionsJson(mixed $value): true|ValidationError
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return true;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return new ValidationError(
                'options_json',
                'Options data is malformed.'
            );
        }
        return true;
    }

    // -- Sanitization

    /**
     * Both text columns are plain text. question_text is stripped
     * of tags; options_json is JSON whose labels may carry a bare
     * "<" ("< 1 year"), which sanitize_textarea_field would turn
     * into "&lt;" and corrupt. Declaring them plaintext routes the
     * autosave first pass through wp_strip_all_tags, which keeps
     * both intact; sanitizeOptionsJson() still runs on the JSON.
     */
    protected function fieldTypes(): array
    {
        return array_merge(parent::fieldTypes(), [
            'question_text' => 'plaintext',
            'options_json'  => 'plaintext',
        ]);
    }

    protected function sanitizeQuestionType(mixed $value): string
    {
        $v = (string) ($value ?? '');
        return array_key_exists($v, Survey::questionTypes())
            ? $v
            : Survey::Q_SCALE_5;
    }

    protected function sanitizeScoreDirection(mixed $value): string
    {
        $v = (string) ($value ?? '');
        return array_key_exists($v, Survey::scoreDirections())
            ? $v
            : Survey::DIR_POSITIVE;
    }

    /**
     * Coerce inbound options into the canonical
     * {value, label, score} shape and re-encode. Drops
     * malformed entries silently rather than failing the
     * whole save -- validation already gated the column.
     */
    protected function sanitizeOptionsJson(mixed $value): ?string
    {
        if (is_array($value)) {
            $decoded = $value;
        } else {
            $raw = trim((string) ($value ?? ''));
            if ($raw === '' || $raw === 'null') {
                return null;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return null;
            }
        }

        $clean = [];
        foreach ($decoded as $opt) {
            if (!is_array($opt)) {
                continue;
            }
            $clean[] = [
                'value' => wp_strip_all_tags(
                    (string) ($opt['value'] ?? '')
                ),
                'label' => wp_strip_all_tags(
                    (string) ($opt['label'] ?? '')
                ),
                'score' => max(0, min(100, (int) ($opt['score'] ?? 0))),
            ];
        }

        return empty($clean) ? null : wp_json_encode($clean);
    }

    // -- Repo

    protected function editableFields(): array
    {
        return [
            'question_text', 'question_type', 'required',
            'options_json', 'score_direction'
        ];
    }

    protected static function repositoryClass(): string
    {
        return SurveyQuestionRepository::class;
    }

    /**
     * Derive an option's stored value from its label: lowercase
     * ASCII, runs of anything else collapsed to one underscore.
     *
     *   "Very Satisfied"  -> "very_satisfied"
     *   "Yes!! ;)"        -> "yes"
     *   "Caf" (e-acute)   -> "caf"
     *   ""                -> "option"
     *
     * Lives on the model rather than SurveyService because the
     * model ships in every build and the service does not.
     */
    public static function slugifyOptionLabel(string $label): string
    {
        $clean = trim($label);
        if ($clean === '') {
            return 'option';
        }

        // Drop diacritics where iconv can; otherwise leave the
        // raw bytes for the regex to filter.
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT', $clean);
            if ($converted !== false) {
                $clean = $converted;
            }
        }

        $clean = strtolower($clean);
        $clean = preg_replace('/[^a-z0-9]+/', '_', $clean);
        $clean = trim((string) $clean, '_');

        return $clean !== '' ? $clean : 'option';
    }
}
