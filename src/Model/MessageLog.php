<?php
// src/Model/MessageLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\MessageLogRepository;

/**
 * Audit log entry for a message send attempt.
 *
 * Created by NotificationService after every notifier send
 * and by CampaignSendService after every campaign send.
 * Stores the fully rendered content so admins can review
 * exactly what was delivered.
 *
 * DB columns:
 *   message_id, source_type, source_id, type,
 *   recipient_email, recipient_phone, recipient_model,
 *   recipient_id, sender_user_id, subject_rendered,
 *   body_rendered, status, error_message, sent_at,
 *   mailbox_id, internet_id, created_at
 *
 * source_type distinguishes where the send originated:
 *   notifier  -- slug-based transactional (default)
 *   campaign  -- marketing campaign batch
 *   manual    -- admin-initiated ad-hoc
 *
 * source_id points to the originating record (message_id for
 * notifiers is the same value, but keeping source_id separate
 * allows campaigns and future source types to reference their
 * own tables).
 *
 * Read-only from the UI. Delete and forceDelete are blocked --
 * cleanup is handled by the retention task.
 */
class MessageLog extends AbstractModel
{
    protected static string $uploadDir = 'message-logs';

    // -- Source constants

    public const SOURCE_NOTIFIER = 'notifier';
    public const SOURCE_CAMPAIGN = 'campaign';
    public const SOURCE_MANUAL   = 'manual';

    public function formattedCreatedAt(): string
    {
        return $this->created_at
            ? gmdate('M j, Y g:i A', strtotime($this->created_at))
            : '--';
    }

    public static function sourceTypes(): array
    {
        return [
            self::SOURCE_NOTIFIER => 'Notifier',
            self::SOURCE_CAMPAIGN => 'Campaign',
            self::SOURCE_MANUAL   => 'Manual',
        ];
    }

    // -- Display

    /**
     * Title for list page display.
     * Uses subject if available, falls back to type.
     */
    public function getTitle(): string
    {
        if (!empty($this->subject_rendered)) {
            return $this->subject_rendered;
        }

        return ucfirst($this->type ?? 'email')
            . ' #' . $this->id;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'queued'  => 'Queued',
            'sent'    => 'Sent',
            'failed'  => 'Failed',
            'bounced' => 'Bounced',
            default   => ucfirst($this->status ?? ''),
        };
    }

    /**
     * The server's words for a send that did not go, a failed row's
     * or a bounced one's, as the log shows them. '' for a row that
     * sent.
     */
    public function shownError(): string
    {
        return in_array($this->status, ['failed', 'bounced'], true)
            ? (string) ($this->error_message ?? '')
            : '';
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'email' => 'Email',
            'mms'   => 'MMS',
            default => ucfirst($this->type ?? ''),
        };
    }

    public function sourceLabel(): string
    {
        $source = $this->source_type ?? self::SOURCE_NOTIFIER;
        return self::sourceTypes()[$source]
            ?? ucfirst($source);
    }

    /**
     * Whether this log originated from a campaign.
     */
    public function isFromCampaign(): bool
    {
        return ($this->source_type ?? self::SOURCE_NOTIFIER)
            === self::SOURCE_CAMPAIGN;
    }

    /**
     * Whether this log originated from a notifier.
     */
    public function isFromNotifier(): bool
    {
        return ($this->source_type ?? self::SOURCE_NOTIFIER)
            === self::SOURCE_NOTIFIER;
    }

    /**
     * Who received this message.
     */
    public function recipientDisplay(): string
    {
        if ($this->type === 'email') {
            return $this->recipient_email
                ?? 'Unknown';
        }

        return $this->recipient_phone ?? 'Unknown';
    }

    // -- Delete guard (logs managed by retention)

    public function delete(): bool
    {
        return false;
    }

    public function forceDelete(): bool
    {
        return false;
    }

    // -- No draft promotion
    // renove when min criteria set to true
    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Filters for list page

    public static function getAvailableFilters(): array
    {
        return ['type', 'status', 'source_type'];
    }

    public static function getFilterOptions(
        string $filterName
    ): array {
        return match ($filterName) {
            'type' => [
                'email' => 'Email',
                'mms'   => 'MMS',
            ],
            'status' => [
                'sent'    => 'Sent',
                'failed'  => 'Failed',
                'queued'  => 'Queued',
                'bounced' => 'Bounced',
            ],
            'source_type' => self::sourceTypes(),
            default => [],
        };
    }
    
    public static function totalCount(): int
    {
        return static::repo()?->totalCount() ?? 0;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return MessageLogRepository::class;
    }
}
