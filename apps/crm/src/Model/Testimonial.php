<?php
// src/Model/Testimonial.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\TestimonialRepository;
use TSSG\Works\Service\HasScheduledMessages;
use TSSG\Works\Service\SchedulesMessages;
use TSSG\Works\Crm\Service\TestimonialService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Utils\Log;
use TSSG\Works\Model\AbstractModel;

/**
 * Testimonial model.
 *
 * Client-submitted feedback with star rating, optional
 * photos, admin approval workflow, and public shortcode
 * display once approved.
 *
 * Two orthogonal states:
 *   draft     1 until client submits. Flips on submission.
 *   status    pending / approved / rejected. Only relevant
 *             once draft=0.
 *
 * Photos use the polymorphic File system. Capped at
 * MAX_PHOTOS per testimonial. Public display requires
 * both status=approved AND consented_at IS NOT NULL.
 */
class Testimonial extends AbstractModel implements HasScheduledMessages
{
    use SchedulesMessages;
    use HasDateFilter;

    protected static string $uploadDir = 'testimonials';

    // -- Status constants

    public const STATUS_PENDING  = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    // -- Promo policy

    public const PROMO_MODE_NONE       = 'none';
    public const PROMO_MODE_EXISTING   = 'existing';
    public const PROMO_MODE_SINGLE_USE = 'single_use';

    // -- Recurring trigger mode

    public const TRIGGER_FIRST_PAID = 'first_paid';
    public const TRIGGER_EVERY_PAID = 'every_paid';

    // -- Hardcoded behavior

    public const REQUEST_COOLDOWN_DAYS  = 30;
    public const REQUEST_EXPIRY_DAYS    = 14;
    public const MAX_PHOTOS             = 4;
    public const PROMO_EXPIRES_DAYS     = 30;
    public const HONOR_MARKETING_OPTOUT = false;

    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'title', 'body', 'display_name'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'body'          => 'plaintext',
            'title'         => 'text',
            'display_name'  => 'text',
            'reject_reason' => 'plaintext',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'title'         => ['max_length' => 160],
            'display_name'  => ['max_length' => 120],
            'reject_reason' => ['max_length' => 500],
            'body' => [
                'required' => true,
                'required_message' => 'Please enter a testimonial.',
                'max_length' => 5000,
            ],
            'rating' => [
                'required' => true,
                'required_message' => 'Rating is required.',
                'min_value' => 1,
                'max_value' => 5,
                'range_message' => 'Rating must be between 1 and 5.',
            ],
        ];
    }

    // -- Status helpers

    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING  => 'Pending',
            self::STATUS_APPROVED => 'Approved',
            self::STATUS_REJECTED => 'Rejected',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isSubmitted(): bool
    {
        return !empty($this->submitted_at);
    }

    public function isRequested(): bool
    {
        return !empty($this->requested_at);
    }

    /**
     * Past the window the request was good for. Submitted
     * testimonials never expire, and a row that was never requested
     * has no clock to run down.
     */
    public function isExpired(): bool
    {
        if (!empty($this->submitted_at)) {
            return false;
        }

        $requested = trim((string) ($this->requested_at ?? ''));
        if ($requested === '') {
            return false;
        }

        $requestedTs = strtotime($requested);
        $cutoff      = strtotime('-' . self::REQUEST_EXPIRY_DAYS . ' days');

        return $requestedTs !== false && $requestedTs < $cutoff;
    }

    public function hasConsented(): bool
    {
        return !empty($this->consented_at);
    }

    // -- Draft promotion (no draft tab; testimonials promote immediately on submit)

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Token + URLs

    public function publicUrl(): string
    {
        $token = trim((string) ($this->public_token ?? ''));
        if ($token === '') {
            return '';
        }

        return home_url(user_trailingslashit('tssg/testimonial/' . $token));
    }

    public function adminEditUrl(): string
    {
        if (!$this->id) {
            return '';
        }

        return admin_url(
            'admin.php?page=tssg-testimonial-edit&id='
            . (int) $this->id
        );
    }

    // -- Display helpers

    public function ratingStarsString(): string
    {
        $rating = (int) ($this->rating ?? 0);
        $out    = '';
        for ($i = 1; $i <= 5; $i++) {
            $out .= $i <= $rating
                ? "\xE2\x98\x85"
                : "\xE2\x98\x86";
        }
        return $out;
    }

    /**
     * Public-facing display name. Resolution order:
     *   1. display_name override (client-chosen)
     *   2. Client first name + last initial
     *   3. Client company title (commercial fallback)
     *   4. Empty string
     */
    public function publicDisplayName(): string
    {
        $override = trim((string) ($this->display_name ?? ''));
        if ($override !== '') {
            return $override;
        }

        return $this->deriveClientDisplayName();
    }

    /**
     * Default display name without override. Shows what
     * would appear if the override field is left blank.
     */
    public function defaultDisplayName(): string
    {
        return $this->deriveClientDisplayName();
    }

    /**
     * Derive a display name from the linked client record.
     */
    private function deriveClientDisplayName(): string
    {
        $client = $this->client();
        if (!$client) {
            return '';
        }

        $first = trim((string) ($client->first_name ?? ''));
        $last  = trim((string) ($client->last_name ?? ''));
        $li    = $last !== ''
            ? strtoupper(substr($last, 0, 1)) . '.'
            : '';

        $combined = trim($first . ' ' . $li);
        if ($combined !== '') {
            return $combined;
        }

        return trim((string) ($client->title ?? ''));
    }

    /**
     * Custom display title. Submitted testimonials show
     * "Testimonial from {name}"; unsubmitted show
     * "Testimonial Request".
     */
    public function displayTitle(): string
    {
        $title = trim((string) ($this->title ?? ''));
        if ($title !== '') {
            return $title;
        }

        if ($this->isSubmitted()) {
            $name = $this->publicDisplayName();
            return $name !== ''
                ? 'Testimonial from ' . $name
                : 'Testimonial';
        }

        return 'Testimonial Request';
    }

    public function bodySnippet(int $length = 80): string
    {
        return $this->truncateText(
            (string) ($this->body ?? ''),
            $length
        );
    }

    public function formattedSubmittedAt(): string
    {
        return $this->submitted_at
            ? FormatUtils::date($this->submitted_at)
            : '';
    }

    public function formattedApprovedAt(): string
    {
        return $this->approved_at
            ? FormatUtils::date($this->approved_at)
            : '';
    }

    public function formattedRequestedAt(): string
    {
        return $this->requested_at
            ? FormatUtils::date($this->requested_at)
            : '';
    }

    public function formattedConsentedAt(): string
    {
        return $this->consented_at
            ? FormatUtils::date($this->consented_at)
            : '';
    }

    // -- Client + source resolution

    public function client(): ?AbstractClient
    {
        if (!$this->client_id) {
            return null;
        }

        return AbstractClient::resolveById((int) $this->client_id);
    }

    public function source(): ?AbstractModel
    {
        $type = trim((string) ($this->source_type ?? ''));
        $id   = (int) ($this->source_id ?? 0);

        if ($type === '' || $id <= 0 || !class_exists($type)) {
            return null;
        }

        try {
            return $type::find($id);
        } catch (\Throwable $e) {
            Log::debug(
                '[Testimonial::source] Failed to resolve '
                . $type . '#' . $id . ': ' . $e->getMessage()
            );
            return null;
        }
    }

    public function sourceLabel(): string
    {
        $src = $this->source();
        if (!$src) {
            return '';
        }

        $ref = $src->reference_number ?? null;
        if ($ref) {
            return (string) $ref;
        }

        if (method_exists($src, 'displayTitle')) {
            return (string) $src->displayTitle();
        }

        return $this->sourceShortType() . ' #' . (int) $src->id;
    }

    public function sourceShortType(): string
    {
        $type = (string) ($this->source_type ?? '');
        if ($type === '') {
            return '';
        }
        $parts = explode('\\', $type);
        return end($parts) ?: $type;
    }

    public function promoCode(): ?PromoCode
    {
        if (!$this->promo_code_id) {
            return null;
        }
        return PromoCode::find((int) $this->promo_code_id);
    }

    // -- Auto fields (token on first insert, no double-save)

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->id && empty($this->public_token)) {
            $this->public_token = $this->generatePublicToken();
        }
    }

    // -- HasScheduledMessages

    public function desiredSchedules(): array
    {
        if (!Settings::bool(SettingKeys::ENABLE_TESTIMONIALS, true)) {
            return [];
        }

        if (!empty($this->submitted_at)) {
            return [];
        }

        if (empty($this->requested_at) || empty($this->client_id)) {
            return [];
        }

        $followupDays = (int) Settings::get(
            SettingKeys::TESTIMONIAL_FOLLOWUP_DAYS, 7
        );

        if ($followupDays <= 0
            || $followupDays >= self::REQUEST_EXPIRY_DAYS
        ) {
            return [];
        }

        $client = AbstractClient::resolveById(
            (int) $this->client_id
        );
        if (!$client) {
            return [];
        }

        $when = gmdate(
            'Y-m-d 09:00:00',
            strtotime(
                "+{$followupDays} days",
                strtotime((string) $this->requested_at)
            )
        );

        return [[
            'slug'          => 'testimonial-followup',
            'scheduled_for' => $when,
            'context'       => [
                'testimonial_id' => (int) $this->id,
                'client_id'      => (int) $this->client_id,
            ],
            'recipient'     => $client,
            'gate'          => [
                TestimonialService::class,
                'stillIncomplete',
            ],
        ]];
    }

    public function defaultRecipient(): ?object
    {
        return $this->client_id
            ? AbstractClient::resolveById((int) $this->client_id)
            : null;
    }

    // -- Filter metadata

    public static function getAvailableFilters(): array
    {
        return [
            'search',
            'status',
            'rating',
            'source_type',
            'created_at_range',
        ];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status'           => self::statuses(),
            'rating'           => self::ratingFilterOptions(),
            'source_type'      => self::sourceTypeFilterOptions(),
            'created_at_range' => static::getDateRangeOptions(),
            default            => [],
        };
    }

    private static function ratingFilterOptions(): array
    {
        return [
            '5' => '5 stars',
            '4' => '4 stars',
            '3' => '3 stars',
            '2' => '2 stars',
            '1' => '1 star',
        ];
    }

    private static function sourceTypeFilterOptions(): array
    {
        return [
            'invoice'      => 'Invoice',
            'project'      => 'Project',
            'service'      => 'Service',
            'quote'        => 'Quote',
            'estimate'     => 'Estimate',
            'custom'       => 'Custom Proposal',
            'service_plan' => 'Service Plan',
        ];
    }

    public static function resolveSourceTypeFqn(string $key): ?string
    {
        return match ($key) {
            'invoice'  => Invoice::class,
            'project'  => Project::class,
            'service'  => Service::class,
            'quote'        => Quote::class,
            'estimate'     => Estimate::class,
            'custom'       => CustomProposal::class,
            'service_plan' => ServicePlan::class,
            default        => null,
        };
    }
    
    public static function countByStatus(string $status): int
    {
        return static::repo()?->countByStatus($status) ?? 0;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return TestimonialRepository::class;
    }
}
