<?php
// src/Model/PromoCode.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\PromoCodeRepository;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;

/**
 * Promo code model.
 *
 * Standalone discount codes that can optionally link to a
 * campaign. No draft system -- codes are active immediately.
 *
 * Status is partially computed: DB stores active/disabled,
 * while expired/exhausted are derived at runtime.
 */
class PromoCode extends AbstractModel
{
    use HasDateFilter;

    protected static string $uploadDir = 'promo-codes';

    /**
     * Runtime-injected linked Campaign instance.
     *
     * @var Campaign|false|null  null=not resolved, false=no link
     */
    private Campaign|false|null $linkedCampaign = null;

    // -- Status constants

    public const STATUS_ACTIVE    = 'active';
    public const STATUS_DISABLED  = 'disabled';
    public const STATUS_EXPIRED   = 'expired';
    public const STATUS_EXHAUSTED = 'exhausted';

    // -- Type constants

    public const TYPE_PERCENT = 'percent';
    public const TYPE_FLAT    = 'flat';

    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'code', 'type', 'amount', 'max_uses', 'expires_at',
            'status', 'description'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'description' => 'plaintext',
            'expires_at'  => 'date',
            'prepared_by' => 'fk',
            'current_uses' => 'count',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'code' => [
                'required' => true,
                'required_message' => 'Code is required.',
                'max_length' => 50,
            ],
        ];
    }

    // -- Display title uses 'code' field, not 'title'

    protected function displayTitleField(): string
    {
        return 'code';
    }

    public function modelLabel(): string
    {
        return 'Code';
    }

    // -- Status helpers

    public static function statuses(): array
    {
        return [
            self::STATUS_ACTIVE    => 'Active',
            self::STATUS_DISABLED  => 'Disabled',
            self::STATUS_EXPIRED   => 'Expired',
            self::STATUS_EXHAUSTED => 'Exhausted',
        ];
    }

    public static function types(): array
    {
        return [
            self::TYPE_PERCENT => 'Percent',
            self::TYPE_FLAT    => 'Flat Amount',
        ];
    }

    /**
     * Real status considering expiration and usage limits.
     */
    public function effectiveStatus(): string
    {
        if ($this->status === self::STATUS_DISABLED) {
            return self::STATUS_DISABLED;
        }

        if ($this->isExpired()) {
            return self::STATUS_EXPIRED;
        }

        if ($this->isExhausted()) {
            return self::STATUS_EXHAUSTED;
        }

        return self::STATUS_ACTIVE;
    }

    /**
     * Expose effective_status as a computed attribute for
     * list column badge rendering.
     */
    public function __get(string $key)
    {
        if ($key === 'effective_status') {
            return $this->effectiveStatus();
        }

        return parent::__get($key);
    }

    /**
     * Status label using effective (computed) status.
     */
    public function statusLabel(): string
    {
        return self::statuses()[$this->effectiveStatus()]
            ?? ucfirst($this->status ?? '');
    }

    public function isUsable(): bool
    {
        return $this->effectiveStatus() === self::STATUS_ACTIVE;
    }

    /**
     * Whether the code's expiry has passed, by the site's clock, the
     * one expires_at is written on (expiryAfterDays()) and the
     * repository's filters compare with. The badge, a campaign's
     * check and a redemption all ask here, so none calls a code
     * expired before another does.
     */
    public function isExpired(): bool
    {
        return $this->expiresOnOrBefore((int) strtotime(current_time('mysql')));
    }

    /**
     * Whether the code is already expired at a given moment.
     *
     * A scheduled send has to ask about a future instant, not about
     * now, so the comparison lives here rather than being repeated
     * against time() at each call site. An unparseable stored value
     * counts as no expiry: a code is not retired by a typo.
     */
    public function expiresOnOrBefore(int $timestamp): bool
    {
        if (empty($this->expires_at)) {
            return false;
        }

        $expiry = strtotime((string) $this->expires_at);

        return $expiry !== false && $expiry <= $timestamp;
    }

    /**
     * The expiry of a code good for a number of days from now, on the
     * site's clock: the one every reader of expires_at compares with
     * (current_time()). Written in UTC, as it was, a code ran on for
     * the site's offset past its day.
     */
    public static function expiryAfterDays(int $days): string
    {
        return current_datetime()->modify('+' . max(1, $days) . ' days')->format('Y-m-d H:i:s');
    }

    public function isExhausted(): bool
    {
        if ($this->max_uses === null) {
            return false;
        }

        return (int) $this->current_uses >= (int) $this->max_uses;
    }

    public function isPercent(): bool
    {
        return $this->type === self::TYPE_PERCENT;
    }

    // -- Display helpers

    public function formattedDiscount(): string
    {
        $amount = (float) ($this->amount ?? 0);

        if ($this->isPercent()) {
            return rtrim(rtrim(number_format($amount, 2), '0'), '.') . '%';
        }

        return FormatUtils::currency($amount);
    }

    /**
     * Friendly expiry line, e.g. "Expires Dec 12, 2026". Empty when
     * the code never expires or the stored value will not parse.
     */
    public function expiresLabel(): string
    {
        $formatted = FormatUtils::date($this->expires_at);

        return $formatted === '' ? '' : 'Expires ' . $formatted;
    }

    public function usageDisplay(): string
    {
        $current = (int) ($this->current_uses ?? 0);
        $max     = $this->max_uses;

        if ($max === null) {
            return $current . ' / unlimited';
        }

        return $current . ' / ' . (int) $max;
    }

    public function maxUsesDisplay(): string
    {
        return $this->max_uses === null
            ? "\xE2\x80\x94"
            : (string) (int) $this->max_uses;
    }

    // -- Linked campaign

    public function setLinkedCampaign(?Campaign $campaign): void
    {
        $this->linkedCampaign = $campaign ?? false;
    }

    public function linkedCampaign(): ?Campaign
    {
        if ($this->linkedCampaign !== null) {
            return $this->linkedCampaign === false
                ? null
                : $this->linkedCampaign;
        }

        if (!$this->id) {
            $this->linkedCampaign = false;
            return null;
        }

        $repo = Campaign::repo();
        if (!$repo || !method_exists($repo, 'findByPromoCodeId')) {
            $this->linkedCampaign = false;
            return null;
        }

        $campaign = $repo->findByPromoCodeId((int) $this->id);
        $this->linkedCampaign = $campaign ?? false;

        return $campaign;
    }

    public function campaignTitle(): string
    {
        $c = $this->linkedCampaign();
        return $c ? $c->displayTitle() : "\xE2\x80\x94";
    }

    // -- Code generation

    public static function generateCode(): string
    {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $code  = '';

        for ($i = 0; $i < 8; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return $code;
    }

    // -- No draft system

    public function isDraft(): bool
    {
        return false;
    }

    // -- Trash behavior (disable before soft-delete)

    public function delete(): bool
    {
        if ($this->id && $this->status !== self::STATUS_DISABLED) {
            $this->status = self::STATUS_DISABLED;
            $this->save();
        }

        return parent::delete();
    }

    // -- Validators (complex, non-declarative)

    protected function validateAmount(mixed $value): true|ValidationError
    {
        $v = (float) ($value ?? 0);

        if ($v < 0) {
            return ValidationError::validation(
                field: 'amount',
                message: 'Amount cannot be negative.',
            );
        }

        if ($this->isPercent() && $v > 100) {
            return ValidationError::validation(
                field: 'amount',
                message: 'Percentage cannot exceed 100%.',
            );
        }

        return true;
    }

    /**
     * An expiry may not be moved into the past.
     *
     * Gated on the field actually changing, so an already-expired
     * code still saves when something else about it is edited. A
     * flat rule would make every such record unsaveable.
     *
     * This sits on the model rather than in the assistant's tools
     * because a model has no reliable sense of today: given a date
     * it cannot check, it will write one that was never valid.
     * Here it is refused whatever wrote it.
     */
    protected function validateExpiresAt(mixed $value): true|ValidationError
    {
        if ($value === null || $value === '' || !$this->isDirtyField('expires_at')) {
            return true;
        }

        $stamp = strtotime((string) $value);

        if ($stamp === false) {
            return ValidationError::validation(
                field: 'expires_at',
                message: 'Expiry date is not a valid date.',
            );
        }

        if ($stamp <= strtotime(current_time('mysql'))) {
            return ValidationError::validation(
                field: 'expires_at',
                message: 'Expiry date must be in the future.',
            );
        }

        return true;
    }

    protected function validateMaxUses(mixed $value): true|ValidationError
    {
        if ($value === null || $value === '') {
            return true;
        }

        $v = (int) $value;
        if ($v < 1) {
            return ValidationError::validation(
                field: 'max_uses',
                message: 'Max uses must be at least 1.',
            );
        }

        return true;
    }

    // -- Sanitizer overrides

    protected function sanitizeCode(mixed $value): ?string
    {
        $v = strtoupper(
            trim(sanitize_text_field((string) ($value ?? '')))
        );
        return $v === '' ? null : $v;
    }

    protected function sanitizeType(mixed $value): string
    {
        $v = trim((string) ($value ?? ''));
        return array_key_exists($v, self::types())
            ? $v
            : self::TYPE_PERCENT;
    }

    protected function sanitizeAmount(mixed $value): float
    {
        $clean = preg_replace('/[^\d.\-]/', '', (string) ($value ?? ''));
        return $clean === '' ? 0.00 : round((float) $clean, 2);
    }

    protected function sanitizeMaxUses(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $v = (int) $value;
        return $v >= 1 ? $v : null;
    }

    protected function sanitizeStatus(mixed $value): string
    {
        $v = trim((string) ($value ?? ''));
        return in_array($v, [
            self::STATUS_ACTIVE,
            self::STATUS_DISABLED,
        ], true) ? $v : self::STATUS_ACTIVE;
    }

    // -- Filter metadata

    public static function getAvailableFilters(): array
    {
        return [
            'status',
            'type',
            'show_generated',
            'created_at_range',
        ];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status'           => self::statuses(),
            'type'             => self::types(),
            'show_generated'   => self::showGeneratedOptions(),
            'created_at_range' => static::getDateRangeOptions(),
            default            => [],
        };
    }

    public static function showGeneratedOptions(): array
    {
        return [
            'hide' => 'Hide auto-generated',
            'show' => 'Show auto-generated',
        ];
    }
    
    /**
     * @return static[]
     */
    public static function findActive(): array
    {
        return static::repo()?->findActive() ?? [];
    }

    /** Admin edit URL for this promo code. */
    public function adminEditUrl(): string
    {
        if (!$this->id) {
            return '';
        }

        return admin_url('admin.php?page=tssg-promo-code-edit&id=' . $this->id);
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return PromoCodeRepository::class;
    }
}
