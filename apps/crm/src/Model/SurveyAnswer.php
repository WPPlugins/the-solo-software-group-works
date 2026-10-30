<?php
// src/Model/SurveyAnswer.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\SurveyAnswerRepository;
use TSSG\Works\Model\AbstractModel;

/**
 * SurveyAnswer model.
 *
 * One row per question per response. Write-once: the table
 * has no updated_at and no deleted_at columns. setAutoFields()
 * is overridden to skip updated_at, mirroring InboundSmsLog
 * (which would otherwise produce silent INSERT failures).
 *
 * answer_value is the raw client input as text. answer_score
 * is the normalized 0..100 score post-direction-flip, computed
 * by the parent SurveyQuestion::scoreFor() at submission time.
 *
 * Free-text and neutral-direction questions store
 * answer_score = NULL and are excluded from avg_score.
 */
class SurveyAnswer extends AbstractModel
{
    /**
     * answer_value arrives from an unauthenticated public form,
     * so it is declared rather than left to the type-sniff
     * default. SurveyService calls sanitizeField() on the way in.
     */
    protected function fieldTypes(): array
    {
        return [
            'answer_value' => 'plaintext',
        ];
    }

    public function question(): ?SurveyQuestion
    {
        if (!$this->question_id) {
            return null;
        }
        return SurveyQuestion::find((int) $this->question_id);
    }

    public function response(): ?SurveyResponse
    {
        if (!$this->response_id) {
            return null;
        }
        return SurveyResponse::find((int) $this->response_id);
    }

    /**
     * Display the answer value with type awareness so the
     * response view shows "Yes" / "No" instead of "1" / "0",
     * the option label instead of the option value, etc.
     */
    public function displayValue(): string
    {
        $value = trim((string) ($this->answer_value ?? ''));
        if ($value === '') {
            return "\xE2\x80\x94";
        }

        $q = $this->question();
        if (!$q) {
            return $value;
        }

        switch ((string) $q->question_type) {

            case Survey::Q_TRUE_FALSE:
                $truthy = in_array(
                    $value,
                    ['1', 'true', 'yes', 'y', 'on'],
                    true
                );
                return $truthy ? 'Yes' : 'No';

            case Survey::Q_AGREE_DISAGREE:
                $labels = Survey::agreeDisagreeLabels();
                $n = (int) $value;
                return $labels[$n] ?? $value;

            case Survey::Q_MULTIPLE_CHOICE:
                foreach ($q->options() as $opt) {
                    if ($opt['value'] === $value) {
                        $label = trim((string) ($opt['label'] ?? ''));
                        return $label !== '' ? $label : $value;
                    }
                }
                return $value;

            case Survey::Q_SCALE_5:
                return $value . ' / 5';

            case Survey::Q_SCALE_10:
                return $value . ' / 10';

            default:
                return $value;
        }
    }

    public function scoreDisplay(): string
    {
        if ($this->answer_score === null || $this->answer_score === '') {
            return "\xE2\x80\x94";
        }
        return ((int) $this->answer_score) . ' / 100';
    }

    public function scoreTone(): string
    {
        $raw = $this->answer_score;

        return Survey::scoreTone(
            ($raw === null || $raw === '') ? null : (int) $raw
        );
    }

    // -- Auto fields override: no updated_at column

    /**
     * The survey_answers table is write-once and has no
     * updated_at column. Without this override the standard
     * setAutoFields() would attempt to write updated_at and
     * the INSERT would silently fail.
     */
    protected function setAutoFields(): void
    {
        if (!$this->id) {
            $this->created_at = current_time('mysql');
        }
    }

    // -- Draft promotion (no draft column on this model)

    protected function meetsMinimumCriteria(): bool
    {
        return !empty($this->response_id)
            && !empty($this->question_id);
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return SurveyAnswerRepository::class;
    }
}
