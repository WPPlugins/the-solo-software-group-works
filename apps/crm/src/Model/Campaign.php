<?php
// src/Model/Campaign.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Data\MergeTags;
use TSSG\Works\Model\Traits\HasReferenceNumber;
use TSSG\Works\Crm\Repository\CampaignRepository;
use TSSG\Works\Crm\Service\CampaignSendService;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\MessageQueue;

/**
 * Campaign model.
 *
 * Marketing campaigns with channel selection (email/mms/both),
 * audience targeting (a saved client ID list), optional promo
 * code link, and batch send.
 *
 * Status lifecycle:
 *   DRAFT -> UNSENT -> SENDING -> SENT
 *                              -> FAILED
 *
 * "Scheduled" is not a stored status. A campaign is scheduled
 * when it has pending rows on the message queue; the state is
 * derived via scheduledFor() / isScheduled().
 */
class Campaign extends AbstractModel
{
    use HasDateFilter;
    use HasReferenceNumber;

    protected static string $uploadDir = 'campaigns';

    /**
     * Runtime-injected scheduled-send state. Not an attribute;
     * kept outside attributes so it never hits wpdb::update().
     *
     * @var string|false|null  null=not resolved, false=no, string=datetime
     */
    private string|false|null $scheduledFor = null;

    // -- Status constants

    public const STATUS_DRAFT   = 'draft';
    public const STATUS_UNSENT  = 'unsent';
    public const STATUS_SENDING = 'sending';
    public const STATUS_SENT    = 'sent';
    public const STATUS_FAILED  = 'failed';

    /** Display-only, never stored */
    public const DISPLAY_SCHEDULED = 'scheduled';

    // -- Channel constants

    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_MMS   = 'mms';
    public const CHANNEL_BOTH  = 'both';

    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'title', 'channel', 'email_subject', 'body_html',
            'body_text', 'promo_code_id'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'title'          => 'text',
            'email_subject'  => 'text',
            'body_html'      => 'email_body',
            'body_text'      => 'plaintext',
            'personal_note'  => 'plaintext',
            'recipient_count' => 'count',
            'sent_count'     => 'count',
            'failed_count'   => 'count',
            'promo_code_id'  => 'fk',
            'prepared_by'    => 'fk',
            'sent_at'        => 'date',
            'is_system'      => 'bool',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'title'         => ['max_length' => 255],
            'email_subject' => ['max_length' => 255],
        ];
    }

    // -- HasReferenceNumber config

    protected function referencePrefix(): string
    {
        return 'CAMP';
    }

    // -- Status helpers

    public static function statuses(): array
    {
        return [
            self::STATUS_DRAFT   => 'Draft',
            self::STATUS_UNSENT  => 'Unsent',
            self::STATUS_SENDING => 'Sending',
            self::STATUS_SENT    => 'Sent',
            self::STATUS_FAILED  => 'Failed',
        ];
    }

    /**
     * Stored statuses plus the synthetic 'scheduled'. Used
     * for display labels and list filter dropdown only.
     */
    public static function displayStatuses(): array
    {
        return self::statuses()
            + [self::DISPLAY_SCHEDULED => 'Scheduled'];
    }

    public static function channels(): array
    {
        return [
            self::CHANNEL_EMAIL => 'Email',
            self::CHANNEL_MMS   => 'MMS',
            self::CHANNEL_BOTH  => 'Both',
        ];
    }

    /**
     * Label for the display status, including the synthetic
     * 'scheduled' value.
     */
    public function displayStatusLabel(): string
    {
        $status = $this->displayStatus();
        return self::displayStatuses()[$status]
            ?? ucfirst($status);
    }

    public function channelLabel(): string
    {
        return self::channels()[$this->channel]
            ?? ucfirst($this->channel ?? '');
    }

    // -- State checks

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            self::STATUS_SENT,
            self::STATUS_FAILED,
        ], true);
    }

    public function isSending(): bool
    {
        return $this->status === self::STATUS_SENDING;
    }

    public function canSend(): bool
    {
        return in_array($this->status, [
            self::STATUS_UNSENT,
            self::STATUS_SENT,
            self::STATUS_FAILED,
        ], true);
    }

    public function isPreviouslySent(): bool
    {
        if (!empty($this->sent_at)) {
            return true;
        }

        return in_array($this->status, [
            self::STATUS_SENT,
            self::STATUS_FAILED,
        ], true);
    }

    public function isSystem(): bool
    {
        return (bool) ($this->is_system ?? false);
    }

    // -- Scheduled state (queue-derived)

    public function setScheduledFor(?string $datetime): void
    {
        $this->scheduledFor =
            ($datetime === null || trim($datetime) === '')
                ? false
                : $datetime;
    }

    public function scheduledFor(): ?string
    {
        if ($this->scheduledFor !== null) {
            return $this->scheduledFor === false
                ? null
                : $this->scheduledFor;
        }

        if (!$this->id) {
            $this->scheduledFor = false;
            return null;
        }

        $repo = MessageQueue::repo();
        $map = $repo
            ? $repo->findEarliestPendingBySubjectIds(
                self::class,
                [(int) $this->id]
            )
            : [];

        $value = $map[(int) $this->id] ?? null;
        $this->scheduledFor = $value ?? false;

        return $value;
    }

    public function isScheduled(): bool
    {
        return $this->scheduledFor() !== null;
    }

    /**
     * Status for display, including synthetic 'scheduled'.
     * SENDING takes precedence because a mid-send campaign
     * also has pending queue rows.
     */
    public function displayStatus(): string
    {
        if ($this->status === self::STATUS_SENDING) {
            return self::STATUS_SENDING;
        }

        if ($this->isScheduled()) {
            return self::DISPLAY_SCHEDULED;
        }

        return (string) ($this->status ?? '');
    }

    // -- Merge tags

    /** The tag groups a campaign has values for (MergeTags::contextMap()). */
    public static function mergeTags(): array
    {
        return array_intersect_key(
            MergeTags::all(),
            array_flip(MergeTags::contextMap()['campaign'])
        );
    }

    /**
     * The tags in $text a campaign send has no value for, braces
     * off. A campaign carries a client and its promo code and
     * nothing else, so a survey, payment or proposal link comes out
     * empty: an <a href=""> button that goes nowhere.
     *
     * @return string[]
     */
    public static function tagsWithoutValue(string $text): array
    {
        if (!preg_match_all('/\{([a-z0-9_]+)\}/', $text, $found)) {
            return [];
        }

        return array_values(array_intersect(
            array_unique($found[1]),
            MergeTags::outOfContextTags('campaign')
        ));
    }

    // -- Channel helpers

    public function sendsEmail(): bool
    {
        return in_array($this->channel, [
            self::CHANNEL_EMAIL,
            self::CHANNEL_BOTH,
        ], true);
    }

    public function sendsMms(): bool
    {
        return in_array($this->channel, [
            self::CHANNEL_MMS,
            self::CHANNEL_BOTH,
        ], true);
    }

    // -- Audience

    /**
     * Parse the audience_client_ids JSON column.
     *
     * @return int[]
     */
    public function audienceClientIds(): array
    {
        $raw = $this->audience_client_ids ?? '';

        if (is_array($raw)) {
            return array_map('intval', $raw);
        }

        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            return is_array($decoded)
                ? array_map('intval', $decoded)
                : [];
        }

        return [];
    }

    public function audienceLabel(): string
    {
        $count = count($this->audienceClientIds());

        if ($count === 0) {
            return 'No audience yet';
        }

        return $count . ' client'
            . ($count === 1 ? '' : 's') . ' selected';
    }

    // -- Promo code accessor

    public function promoCode(): ?PromoCode
    {
        if (empty($this->promo_code_id)) {
            return null;
        }

        return PromoCode::find((int) $this->promo_code_id);
    }

    /**
     * What the attached code will do at send time, as a sentence
     * to append to an outcome message. Empty when no code is
     * attached.
     *
     * A code that cannot be redeemed makes every promo tag resolve
     * to nothing, so the campaign would arrive promising a
     * discount and naming none. Sending refuses in that state, and
     * saying so at the moment the code is attached turns that
     * refusal into a step the operator can take now rather than a
     * wall they hit later.
     */
    public function promoAttachmentNote(): string
    {
        if (empty($this->promo_code_id)) {
            return '';
        }

        $promo = $this->promoCode();

        if (!$promo) {
            return ' The linked promo code could not be loaded.';
        }

        if ($promo->effectiveStatus() === PromoCode::STATUS_ACTIVE) {
            return ' Promo code ' . (string) $promo->code . ' is attached and active.';
        }

        return ' Promo code ' . (string) $promo->code . ' is attached but '
            . $promo->effectiveStatus() . ', so this campaign cannot send until it is activated.';
    }

    // -- Draft promotion

    protected function meetsMinimumCriteria(): bool
    {
        if (empty($this->title)) {
            return false;
        }

        $channel = $this->channel ?? self::CHANNEL_EMAIL;

        if (in_array($channel, [
            self::CHANNEL_EMAIL,
            self::CHANNEL_BOTH,
        ], true)) {
            if (empty($this->body_html)) {
                return false;
            }
        }

        if (in_array($channel, [
            self::CHANNEL_MMS,
            self::CHANNEL_BOTH,
        ], true)) {
            if (empty($this->body_text)) {
                return false;
            }
        }

        return true;
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->id && empty($this->reference_number)) {
            $this->reference_number = $this->generateReferenceNumber();
        }

        if (!$this->id && empty($this->prepared_by)) {
            $this->prepared_by = get_current_user_id() ?: null;
        }

        // Sync draft flag with status column
        $draftFlag = (int) ($this->attributes['draft'] ?? 0);
        $status    = (string) ($this->status ?? '');

        if ($draftFlag === 0 && $status === self::STATUS_DRAFT) {
            $this->status = self::STATUS_UNSENT;
        }
    }

    // -- Sanitizer overrides (enum types not in fieldTypes)

    protected function sanitizeChannel(mixed $value): string
    {
        $v = trim((string) ($value ?? ''));
        return array_key_exists($v, self::channels())
            ? $v
            : self::CHANNEL_EMAIL;
    }

    protected function sanitizeStatus(mixed $value): string
    {
        $v = trim((string) ($value ?? ''));
        return array_key_exists($v, self::statuses())
            ? $v
            : self::STATUS_DRAFT;
    }

    protected function sanitizeAudienceClientIds(mixed $value): ?string
    {
        if (is_array($value)) {
            $ids = array_map('intval',
                array_filter($value, 'is_numeric'));
            return empty($ids)
                ? null
                : wp_json_encode(array_values($ids));
        }

        $v = trim((string) ($value ?? ''));
        if ($v === '' || $v === 'null') {
            return null;
        }

        $decoded = json_decode($v, true);
        if (!is_array($decoded)) {
            return null;
        }

        $ids = array_map('intval',
            array_filter($decoded, 'is_numeric'));
        return empty($ids)
            ? null
            : wp_json_encode(array_values($ids));
    }

    // -- Filter metadata

    public static function getAvailableFilters(): array
    {
        return [
            'status',
            'channel',
            'created_at_range',
        ];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status'           => self::displayStatuses(),
            'channel'          => self::channels(),
            'created_at_range' => static::getDateRangeOptions(),
            default            => [],
        };
    }
    
    /** @return array<int, static>  promo_code_id => Campaign */
    public static function findByPromoCodeIds(array $promoCodeIds): array
    {
        return static::repo()?->findByPromoCodeIds($promoCodeIds) ?? [];
    }

    /** Admin edit URL for this campaign. */
    public function adminEditUrl(): string
    {
        if (!$this->id) {
            return '';
        }

        return admin_url('admin.php?page=tssg-campaign-edit&id=' . $this->id);
    }

    // -- Lifecycle

    /**
     * A campaign trashed while it was sending comes back settled
     * when nothing of its batch is left to send (a restore on a
     * later day revives none of the rows the trash cancelled), so
     * it never sits at Sending with no row left to move it.
     * CampaignSendService ships only in the paid build.
     */
    public function restore(): bool
    {
        if (!parent::restore()) {
            return false;
        }

        if ($this->status === self::STATUS_SENDING
            && class_exists(CampaignSendService::class)
        ) {
            CampaignSendService::settleIfDrained($this);
        }

        return true;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return CampaignRepository::class;
    }
}
