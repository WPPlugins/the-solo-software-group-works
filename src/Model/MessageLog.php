<?php
// src/Model/MessageLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Contracts\ScopesLists;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Repository\MessageLogRepository;
use TSSG\Works\Utils\FilterCollection;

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
 *   mailbox_id, internet_id, subject_model, subject_id,
 *   created_at
 *
 * subject_model and subject_id name the record a send was about,
 * by class and id (MAIL.md, Part 11): the proposal a quote email
 * went with, or the record an email was written from. A reply finds
 * that record through the send it answers.
 *
 * source_type distinguishes where the send originated:
 *   notifier  -- slug-based transactional (default)
 *   campaign  -- marketing campaign batch
 *   manual    -- admin-initiated ad-hoc
 *   mail      -- an email a person wrote in the email modal
 *                (Mail\Outbox): source_id is its MailItem, which
 *                keeps the words, so body_rendered is empty and
 *                the row's view draws them from there
 *                (Outbox::asSent())
 *
 * source_id points to the originating record (message_id for
 * notifiers is the same value, but keeping source_id separate
 * allows campaigns and future source types to reference their
 * own tables).
 *
 * Read-only from the UI. Delete and forceDelete are blocked --
 * cleanup is handled by the retention task.
 *
 * A row of an email a person wrote (source mail) is its mailbox's
 * people's (MAIL.md, decision 211): the log lists it, and opens it,
 * only for whoever may open the mailbox it left through, as the Mail
 * page does, so the log is no way around a work email's holder or a
 * shared mailbox's members. Every other row is a send of Works' own,
 * read by whoever may open the log (canActOn(), scopeListFor()).
 */
class MessageLog extends AbstractModel implements RowScoped, ScopesLists
{
    protected static string $uploadDir = 'message-logs';

    // -- Source constants

    public const SOURCE_NOTIFIER = 'notifier';
    public const SOURCE_CAMPAIGN = 'campaign';
    public const SOURCE_MANUAL   = 'manual';
    public const SOURCE_MAIL     = 'mail';

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'subject_model' => 'text',
            'subject_id'    => 'fk',
        ];
    }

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
            self::SOURCE_MAIL     => 'Email',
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

    // -- Who may read it

    public function canActOn(string $ability, int $userId): bool
    {
        if ((string) ($this->source_type ?? '') !== self::SOURCE_MAIL) {
            return true;
        }

        $mailbox = Mailboxes::find((int) ($this->mailbox_id ?? 0));

        return $mailbox !== null && $mailbox->canActOn('view', $userId);
    }

    /** The log's lists, narrowed to the written emails of the mailboxes the viewer opens. */
    public static function scopeListFor(FilterCollection $filters, int $userId): FilterCollection
    {
        return (new MessageLogRepository())->scopeToMailboxes($filters, $userId);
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
