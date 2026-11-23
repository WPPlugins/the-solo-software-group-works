<?php
// src/Model/Survey.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Crm\Repository\SurveyRepository;
use TSSG\Works\Model\AbstractModel;

/**
 * Survey model.
 *
 * A survey is a template -- questions plus settings (promo
 * policy, testimonial CTA threshold) that gets sent to
 * clients. Filled-out copies live as SurveyResponse rows;
 * individual answers as SurveyAnswer rows.
 *
 * Three orthogonal states:
 *   draft       1 until title + first question exist
 *   is_default  1 marks the cron auto-send target (singleton)
 *   deleted_at  soft delete
 *
 * Promo policy is per-survey on this row:
 *   none         no code on completion
 *   existing     reveal a fixed shared template code
 *   single_use   mint a fresh max_uses=1 code per submit
 */
class Survey extends AbstractModel
{
    use HasDateFilter;

    // -- Question type constants

    public const Q_SCALE_5         = 'scale_5';
    public const Q_SCALE_10        = 'scale_10';
    public const Q_AGREE_DISAGREE  = 'agree_disagree';
    public const Q_TRUE_FALSE      = 'true_false';
    public const Q_MULTIPLE_CHOICE = 'multiple_choice';
    public const Q_FREE_TEXT       = 'free_text';

    // -- Score direction constants

    public const DIR_POSITIVE = 'positive';
    public const DIR_NEGATIVE = 'negative';
    public const DIR_NEUTRAL  = 'neutral';

    // -- Promo policy constants

    public const PROMO_MODE_NONE       = 'none';
    public const PROMO_MODE_EXISTING   = 'existing';
    public const PROMO_MODE_SINGLE_USE = 'single_use';

    // -- Recurring trigger mode

    public const TRIGGER_FIRST_PAID = 'first_paid';
    public const TRIGGER_EVERY_PAID = 'every_paid';

    // -- Hardcoded behavior

    public const REQUEST_COOLDOWN_DAYS  = 30;
    public const REQUEST_EXPIRY_DAYS    = 14;
    public const HONOR_MARKETING_OPTOUT = false;

    // -- New-record defaults

    public const DEFAULT_ALLOW_TESTIMONIAL_CTA     = 1;
    public const DEFAULT_TESTIMONIAL_CTA_THRESHOLD = 70;
    public const DEFAULT_PROMO_MODE                = self::PROMO_MODE_SINGLE_USE;

    /** Null means minted codes never expire. */
    public const DEFAULT_PROMO_EXPIRES_DAYS        = null;
    public const DEFAULT_INVITATION_MESSAGE =
        "Finish this short survey and we'll send you a discount code as a thank-you.";

    // -- Field declarations

    /**
     * Only the columns whose stored shape a caller could get wrong.
     * The flags are declared so a boolean or a string arriving from
     * outside the form lands as the 1 or 0 the TINYINT column
     * expects, and the money and day counts so a blank clears
     * rather than storing zero.
     */
    protected function editableFields(): array
    {
        return [
            'title', 'intro_text', 'outro_text', 'promo_mode',
            'promo_template_id', 'single_use_discount_type',
            'single_use_discount_amount', 'promo_expires_days',
            'promo_invitation_message', 'allow_testimonial_cta',
            'testimonial_cta_threshold'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'intro_text'                 => 'plaintext',
            'outro_text'                 => 'plaintext',
            'promo_invitation_message'   => 'plaintext',
            'allow_testimonial_cta'      => 'bool',
            'is_default'                 => 'bool',
            'is_system'                  => 'bool',
            'testimonial_cta_threshold'  => 'count',
            'promo_expires_days'         => 'positive_int',
            'single_use_discount_amount' => 'money',
            'promo_template_id'          => 'fk',
            'created_by'                 => 'fk',
        ];
    }

    // -- Field constraints

    protected function fieldConstraints(): array
    {
        return [
            'title' => [
                'required' => true,
                'required_message' => 'Please enter a survey title.',
                'max_length' => 255,
            ],
            'intro_text' => ['max_length' => 4000],
            'outro_text' => ['max_length' => 4000],
            'promo_invitation_message' => ['max_length' => 1000],
            'testimonial_cta_threshold' => [
                'min_value' => 0,
                'max_value' => 100,
                'range_message' => 'Threshold must be between 0 and 100.',
            ],
            'promo_expires_days' => [
                'min_value' => 1,
                'max_value' => 365,
                'range_message' => 'Expiry must be between 1 and 365 days.',
            ],
        ];
    }

    // -- Type registries

    public static function questionTypes(): array
    {
        return [
            self::Q_SCALE_5         => '5-Star Rating',
            self::Q_SCALE_10        => '1-10 Scale',
            self::Q_AGREE_DISAGREE  => 'Agree / Disagree',
            self::Q_TRUE_FALSE      => 'Yes / No',
            self::Q_MULTIPLE_CHOICE => 'Multiple Choice',
            self::Q_FREE_TEXT       => 'Free Text',
        ];
    }

    public static function scoreDirections(): array
    {
        return [
            self::DIR_POSITIVE => 'Better',
            self::DIR_NEGATIVE => 'Worse',
            self::DIR_NEUTRAL  => "Don't count",
        ];
    }

    public static function promoModes(): array
    {
        return [
            self::PROMO_MODE_NONE       => 'No code',
            self::PROMO_MODE_SINGLE_USE => 'Unique Code',
            self::PROMO_MODE_EXISTING   => 'Existing Code',
        ];
    }

    /**
     * Discount type options for the unique-code form. Keys match
     * the single_use_discount_type ENUM.
     *
     * @return array<string, string>
     */
    public static function discountTypes(): array
    {
        return [
            'percent' => 'Percent (%)',
            'flat'    => 'Flat ($)',
        ];
    }

    public static function thresholdTiers(): array
    {
        return [
            0   => 'Always (any submission)',
            70  => 'Mostly happy or better (70+)',
            85  => 'Very happy (85+)',
            100 => 'Only perfect scores (100)',
        ];
    }

    public static function satisfactionLevels(): array
    {
        return [
            0   => 'Very bad',
            25  => 'Bad',
            50  => 'Neutral',
            75  => 'Good',
            100 => 'Great',
        ];
    }

    public static function agreeDisagreeLabels(): array
    {
        return [
            1 => 'Strongly Disagree',
            2 => 'Disagree',
            3 => 'Neutral',
            4 => 'Agree',
            5 => 'Strongly Agree',
        ];
    }

    // -- State helpers

    public function isDefault(): bool
    {
        return (int) ($this->is_default ?? 0) === 1;
    }

    public function isSystem(): bool
    {
        return (int) ($this->is_system ?? 0) === 1;
    }

    public function defaultBadgeText(): string
    {
        return $this->isDefault() ? 'Default' : '';
    }

    public function allowTestimonialCta(): bool
    {
        return (int) ($this->allow_testimonial_cta ?? 1) === 1;
    }

    public function meetsTestimonialCtaThreshold(
        ?float $avgScore
    ): bool {
        if (!$this->allowTestimonialCta() || $avgScore === null) {
            return false;
        }
        $threshold = (int) (
            $this->testimonial_cta_threshold
                ?? self::DEFAULT_TESTIMONIAL_CTA_THRESHOLD
        );
        return $avgScore >= $threshold;
    }

    // -- Question + response helpers (cached repo access)

    public function questions(): array
    {
        if (!$this->id) {
            return [];
        }
        return SurveyQuestion::repo()
            ?->findBySurvey((int) $this->id) ?? [];
    }

    public function questionsIncludingDeleted(): array
    {
        if (!$this->id) {
            return [];
        }
        return SurveyQuestion::repo()
            ?->findBySurveyIncludingDeleted((int) $this->id) ?? [];
    }

    public function activeQuestionCount(): int
    {
        return count($this->questions());
    }

    public function totalResponseCount(): int
    {
        if (!$this->id) {
            return 0;
        }
        return SurveyResponse::repo()
            ?->countCompleted((int) $this->id) ?? 0;
    }

    public function totalSentCount(): int
    {
        if (!$this->id) {
            return 0;
        }
        return SurveyResponse::repo()
            ?->countSent((int) $this->id) ?? 0;
    }

    public function responseRate(): ?float
    {
        $sent = $this->totalSentCount();
        if ($sent === 0) {
            return null;
        }
        return $this->totalResponseCount() / $sent;
    }

    public function avgScore(): ?float
    {
        if (!$this->id) {
            return null;
        }
        return SurveyResponse::repo()
            ?->averageScore((int) $this->id);
    }

    // -- Draft promotion

    protected function meetsMinimumCriteria(): bool
    {
        $title = trim((string) ($this->title ?? ''));
        if ($title === '') {
            return false;
        }
        return $this->activeQuestionCount() > 0;
    }

    // -- URLs

    public function adminEditUrl(): string
    {
        if (!$this->id) {
            return '';
        }
        return admin_url(
            'admin.php?page=tssg-survey-edit&id='
            . (int) $this->id
        );
    }

    // -- Display helpers

    public function formattedCreatedAt(): string
    {
        return $this->created_at
            ? FormatUtils::date($this->created_at)
            : '';
    }

    public function formattedUpdatedAt(): string
    {
        return $this->updated_at
            ? FormatUtils::date($this->updated_at)
            : '';
    }

    public function avgScoreTone(): string
    {
        return self::scoreTone($this->avgScore());
    }

    /**
     * Single definition of the 0..100 score tone vocabulary.
     * SurveyAnswer, the cumulative chart and the public form
     * all read from here so the thresholds live in one place.
     */
    public static function scoreTone(int|float|null $score): string
    {
        if ($score === null) {
            return 'grey';
        }
        if ($score < 40)  return 'red';
        if ($score < 70)  return 'yellow';
        return 'green';
    }

    // -- Validators (complex, non-declarative)

    /**
     * The invitation line renders inside {survey_promo_invitation}, so
     * a line that holds that tag, or the block tag around it, renders
     * inside a copy of itself and leaves a raw tag in front of the
     * client. The create tool refused it; every other door now does
     * too (security pass 5, R8c E10).
     */
    public function validatePromoInvitationMessage(mixed $value): true|ValidationError
    {
        foreach (['survey_promo_invitation', 'survey_promo_block'] as $tag) {
            if (str_contains((string) ($value ?? ''), '{' . $tag . '}')) {
                return ValidationError::validation('promo_invitation_message', 'The invitation line cannot contain {' . $tag . '}, which is this line itself. Use {survey_promo_amount} for the discount.');
            }
        }

        return true;
    }

    protected function validateSingleUseDiscountType(
        mixed $value
    ): true|ValidationError {
        $v = trim((string) $value);
        if ($v === '') {
            return true;
        }
        if (!in_array($v, ['percent', 'flat'], true)) {
            return ValidationError::validation(
                field: 'single_use_discount_type',
                message: 'Pick percent or flat.',
            );
        }
        return true;
    }

    protected function validateSingleUseDiscountAmount(
        mixed $value
    ): true|ValidationError {
        if ($value === null || $value === '') {
            return true;
        }
        $n = (float) $value;
        if ($n <= 0) {
            return ValidationError::validation(
                field: 'single_use_discount_amount',
                message: 'Amount must be greater than zero.',
            );
        }
        $type = (string) ($this->single_use_discount_type ?? '');
        if ($type === 'percent' && $n > 100) {
            return ValidationError::validation(
                field: 'single_use_discount_amount',
                message: 'Percent discount cannot exceed 100.',
            );
        }
        return true;
    }

    // -- Sanitizers

    protected function sanitizePromoMode(mixed $value): string
    {
        $v = trim((string) ($value ?? ''));
        return array_key_exists($v, self::promoModes())
            ? $v
            : self::PROMO_MODE_NONE;
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->id) {
            $current = trim(
                (string) ($this->promo_invitation_message ?? '')
            );
            if ($current === '') {
                $this->promo_invitation_message =
                    self::DEFAULT_INVITATION_MESSAGE;
            }

            // The column defaults would fill these in the insert, but
            // only there: a caller reading the new survey back before
            // a reload (the assistant's "scoring 70 or above" line)
            // would read 0. An explicit 0 or off is kept.
            if ($this->testimonial_cta_threshold === null) {
                $this->testimonial_cta_threshold = self::DEFAULT_TESTIMONIAL_CTA_THRESHOLD;
            }
            if ($this->allow_testimonial_cta === null) {
                $this->allow_testimonial_cta = self::DEFAULT_ALLOW_TESTIMONIAL_CTA;
            }
        }
    }

    // -- Filter metadata

    public static function getAvailableFilters(): array
    {
        return [
            'search',
            'is_default',
            'has_responses',
            'created_at_range',
        ];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'is_default' => [
                '1' => 'Default surveys',
                '0' => 'Non-default surveys',
            ],
            'has_responses' => [
                '1' => 'With responses',
                '0' => 'Without responses',
            ],
            'created_at_range' => static::getDateRangeOptions(),
            default            => [],
        };
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return SurveyRepository::class;
    }
}
