<?php
// src/Model/MessageQueue.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Mail\HostCaps;
use TSSG\Works\Repository\MessageQueueRepository;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\RawHtml;

/**
 * Queued message for deferred delivery.
 *
 * Each row is a single send. Notifier rows carry a
 * message_slug and are rendered at send time against fresh
 * data. Literal rows carry rendered_subject and rendered_body
 * and are sent as-is. ScheduleReconciler inserts notifier
 * rows one at a time; BulkMessageScheduler bulk-inserts
 * literal rows.
 *
 * The ProcessMessageQueue worker leases pending rows whose
 * scheduled_for has passed, runs the optional gate, and
 * dispatches.
 *
 * Status flow:
 *   pending -> processing -> sent
 *                         -> failed (retried up to max_attempts,
 *                            or not at all where the send was
 *                            refused for good)
 *           -> cancelled  (reconciler decided it shouldn't fire)
 *
 * A processing row whose lease expires (a tick that crashed or
 * timed out mid-send) is reclaimed to failed by
 * ProcessMessageQueue and re-enters the retry path.
 */
class MessageQueue extends AbstractModel
{
    protected static string $uploadDir = 'message-queue';

    /**
     * managed_by value for rows owned by ScheduleReconciler.
     * Rows without it are invisible to reconciliation, which is
     * what lets an admin-initiated send sit under a subject that
     * also schedules its own automatic messages.
     */
    public const MANAGED_BY_RECONCILER = 'reconciler';

    /**
     * Cancel reason for a row the schedule itself stopped asking for:
     * the reconciler's cancel pass and the subject cascade. Only a
     * row carrying it is revived when its key is desired again, so a
     * cancel someone made by hand (the Queue tab, the assistant) or a
     * worker gate refusal stays cancelled. Stored and matched as is,
     * so the wording never changes.
     */
    public const CANCEL_SUPERSEDED = 'No longer scheduled';

    /**
     * The sends to a list (MAIL.md, Pacing, decision 126): a campaign,
     * an email sent as the business from the email modal, and a
     * request for a survey or a testimonial, by the kind their batch
     * key starts with (BulkMessageScheduler::batchKey()). Their emails
     * go after every other email the hour has room for, and leave a
     * fifth of the hour to them. The copies of an email sent
     * separately from a mailbox are paced the same way by the Outbox
     * (Mail\Copies).
     */
    public const LIST_KINDS = ['campaign', 'mail.bulk', 'survey_request', 'testimonial_request'];

    /** @var array<string, string[]> slug => the notifier's active channels, request-scoped. */
    private static array $channelMemo = [];

    // -- Factory

    /**
     * Insert a single notifier queue row. Called by
     * ScheduleReconciler. Returns the persisted instance, or
     * null on failure (typically a unique-index collision
     * when another reconciler invocation got there first).
     *
     * Bulk, pre-rendered sends do not go through here -- they
     * are inserted by BulkMessageScheduler.
     *
     * @param ?string  $slug         Template slug.
     * @param object   $subject      The scheduling subject.
     * @param string   $scheduledFor MySQL datetime.
     * @param ?object  $recipient    Optional; lazy when null.
     * @param array    $context      Merge-tag + gate context.
     * @param ?array   $gate         [class, method] static gate.
     * @param int      $maxAttempts  Retry ceiling.
     * @param ?string  $managedBy    Owning system. Set by callers
     *                               that also sweep their own rows;
     *                               null leaves the row unowned.
     */
    public static function schedule(
        ?string $slug,
        object  $subject,
        string  $scheduledFor,
        ?object $recipient = null,
        array   $context = [],
        ?array  $gate = null,
        int     $maxAttempts = 3,
        ?string $managedBy = null,
        ?string $requiredTier = null
    ): ?self {
        $row = new self();

        $row->message_slug  = $slug;
        $row->subject_model = get_class($subject);
        $row->subject_id    = (int) ($subject->id ?? 0);
        $row->managed_by    = $managedBy;

        if ($recipient) {
            $row->recipient_model = get_class($recipient);
            $row->recipient_id    = self::recipientId($recipient);
        }

        if ($gate && count($gate) === 2) {
            $row->gate_class  = (string) $gate[0];
            $row->gate_method = (string) $gate[1];
        }

        $row->context_json   = $context ? wp_json_encode($context) : null;
        $row->required_tier  = self::normalizeRequiredTier($requiredTier);
        $row->scheduled_for  = $scheduledFor;
        $row->status        = 'pending';
        $row->attempts      = 0;
        $row->max_attempts  = $maxAttempts;

        if (!$row->save()) {
            // Unique index collision (another reconciler beat
            // us to it) and other write failures both return
            // false here; treat as "row exists, move on".
            return null;
        }

        return $row;
    }

    /**
     * The id a recipient is stored and keyed by. A WP_User answers
     * ->ID; its ->id is a deprecated alias that logs a notice on
     * every read, and isset() reads it too. Models and
     * TssgUserRecipient answer ->id.
     */
    public static function recipientId(object $recipient): int
    {
        if ($recipient instanceof \WP_User) {
            return (int) $recipient->ID;
        }

        return (int) ($recipient->id ?? 0);
    }

    /**
     * The SMS consent a literal row needs at drain.
     *
     * Slug rows re-resolve their own notifier through
     * NotificationService and ignore this, so a promotional
     * checkbox ticked after enqueue still takes effect for them.
     * A literal row carries a rendered body and no slug, so
     * nothing at drain time can classify it and the requirement
     * has to travel with the row.
     *
     * A caller that names nothing gets written, which refuses
     * against an express recipient rather than sending ungated.
     * Nothing here is a holding: the recipient's own tier is
     * still read live, so a STOP between queueing and sending is
     * still honoured.
     */
    public function requiredTier(): string
    {
        return self::normalizeRequiredTier($this->required_tier);
    }

    private static function normalizeRequiredTier(?string $tier): string
    {
        return $tier === SmsConsentTier::EXPRESS
            ? SmsConsentTier::EXPRESS
            : SmsConsentTier::WRITTEN;
    }

    // -- Context helpers

    /**
     * Get the decoded context array.
     */
    public function context(): array
    {
        if (empty($this->context_json)) {
            return [];
        }

        $decoded = json_decode((string) $this->context_json, true);

        if (!is_array($decoded)) {
            return [];
        }

        // A queued notifier can carry markup blocks in its context.
        // json_decode returns those as plain arrays, which would
        // strip the marking that keeps them from being escaped at
        // render, so they are rebuilt here rather than at each
        // reader.
        return RawHtml::hydrateAll($decoded);
    }

    /**
     * Set the context from an array.
     */
    public function setContext(array $context): void
    {
        $this->context_json = $context ? wp_json_encode($context) : null;
    }

    // -- Content mode

    /**
     * A literal row carries pre-rendered content instead of a
     * template slug. Bulk sends (campaigns) produce these;
     * the worker sends rendered_subject / rendered_body as-is.
     */
    public function isLiteral(): bool
    {
        return empty($this->message_slug);
    }

    // -- Status helpers

    public function isPending(): bool
    {
        return ($this->status ?? '') === 'pending';
    }

    public function isProcessing(): bool
    {
        return ($this->status ?? '') === 'processing';
    }

    public function isSent(): bool
    {
        return ($this->status ?? '') === 'sent';
    }

    public function isFailed(): bool
    {
        return ($this->status ?? '') === 'failed';
    }

    public function isCancelled(): bool
    {
        return ($this->status ?? '') === 'cancelled';
    }

    /**
     * Whether this job can be retried.
     */
    public function canRetry(): bool
    {
        $attempts = (int) ($this->attempts ?? 0);
        $max      = (int) ($this->max_attempts ?? 3);

        return $this->isFailed() && $attempts < $max;
    }

    /**
     * Mark as sent. Busts the request-scoped sent-count memo
     * so the post-dispatch reconcile sees the fresh count.
     */
    public function markSent(): bool
    {
        $this->status  = 'sent';
        $this->sent_at = current_time('mysql');

        $saved = $this->save();
        if ($saved) {
            MessageQueueRepository::bustMemo();
        }
        return $saved;
    }

    /**
     * Mark as failed with an error message.
     */
    public function markFailed(string $error): bool
    {
        $this->status        = 'failed';
        $this->attempts      = (int) $this->attempts + 1;
        $this->error_message = $error;
        return $this->save();
    }

    /**
     * Mark as failed for good: the send was refused, and trying it
     * again cannot help (MAIL.md, Part 8). The row's ceiling comes
     * down to the attempts it has had, so it is past it as a row out
     * of attempts is, nothing takes it again, and the Queue tab still
     * says how many attempts were made.
     */
    public function markRefused(string $error): bool
    {
        $this->status        = 'failed';
        $this->attempts      = (int) $this->attempts + 1;
        $this->max_attempts  = (int) $this->attempts;
        $this->error_message = $error;
        return $this->save();
    }

    /**
     * The host turned this row's email away for what the domain sent
     * this hour (MAIL.md, Pacing): the row goes back in line as it
     * was, pending, no attempt spent, with the host's words kept for
     * the Queue tab. False once it has gone back
     * HostCaps::MOST_WAITS times, when the answer is a failure like
     * any other, so words that only look like a host's hour cannot
     * hold a row for ever.
     */
    public function waitForRoom(string $words): bool
    {
        $ctx    = $this->context();
        $waited = (int) ($ctx['waited'] ?? 0);

        if ($waited >= HostCaps::MOST_WAITS) {
            return false;
        }

        $ctx['waited'] = $waited + 1;
        $this->setContext($ctx);

        $this->status        = 'pending';
        $this->leased_at     = null;
        $this->error_message = $words;

        return $this->save();
    }

    /**
     * Cancel this queued send. Optional reason recorded as
     * error_message for audit.
     */
    public function cancel(?string $reason = null): bool
    {
        $this->status = 'cancelled';
        if ($reason !== null) {
            $this->error_message = $reason;
        }

        $saved = $this->save();
        if ($saved) {
            MessageQueueRepository::bustMemo();
        }
        return $saved;
    }

    // -- Display

    /**
     * Headline for the queue list row and the detail view.
     * Literal rows show their rendered subject; notifier rows
     * show a humanized slug; everything else falls back to id.
     */
    public function getTitle(): string
    {
        if (!empty($this->rendered_subject)) {
            return (string) $this->rendered_subject;
        }

        if (!empty($this->message_slug)) {
            return ucwords(str_replace(['-', '_'], ' ', (string) $this->message_slug));
        }

        return 'Queued message #' . (int) $this->id;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending'    => 'Pending',
            'processing' => 'Processing',
            'sent'       => 'Sent',
            'failed'     => 'Failed',
            'cancelled'  => 'Cancelled',
            default      => ucfirst((string) ($this->status ?? '')),
        };
    }

    /**
     * Source module label derived from subject_model. The
     * class basename is split on camel case so a value like
     * "ServiceLog" reads as "Service Log".
     */
    public function moduleLabel(): string
    {
        $model = (string) ($this->subject_model ?? '');
        if ($model === '') {
            return '--';
        }

        $short = substr(strrchr($model, '\\'), 1);
        if ($short === false || $short === '') {
            $short = $model;
        }

        return trim(preg_replace('/(?<!^)([A-Z])/', ' $1', $short));
    }

    public function formattedScheduledFor(): string
    {
        return $this->scheduled_for
            ? gmdate('M j, Y g:i A', strtotime($this->scheduled_for))
            : '--';
    }

    /**
     * Delivery channels for the queue list. Literal rows carry
     * the channel in context; notifier rows resolve it from the
     * slug's active templates, memoized per slug for the page.
     */
    public function channelLabel(): string
    {
        if ($this->isLiteral()) {
            return match ((string) ($this->context()['channel'] ?? '')) {
                'email' => 'Email',
                'mms'   => 'MMS',
                'sms'   => 'SMS',
                default => '--',
            };
        }

        $slug = (string) ($this->message_slug ?? '');
        if ($slug === '') {
            return '--';
        }

        $channels = self::channelsOf($slug);

        return $channels
            ? implode(', ', array_map(
                static fn (string $c): string => $c === 'email' ? 'Email' : 'MMS',
                $channels
            ))
            : '--';
    }

    /** Whether this row is one of a send to a list (LIST_KINDS), by its batch key. */
    public function isListSend(): bool
    {
        $key = (string) ($this->batch_key ?? '');

        return $key !== '' && in_array(strstr($key, ':', true), self::LIST_KINDS, true);
    }

    /**
     * Whether this row would send an email, which is what the hourly
     * limit holds a row by (MAIL.md, Pacing): a literal row by the
     * channel it carries, as the worker reads it, and a notifier row
     * by the channels forced on it or, with none forced, by its
     * notifier's own. It is what the row says. The recipient is only
     * resolved once the row is leased, so a row whose recipient turns
     * out to have no address may wait an hour it did not need to.
     */
    public function sendsEmail(): bool
    {
        $ctx = $this->context();

        if ($this->isLiteral()) {
            return (string) ($ctx['channel'] ?? 'email') === 'email';
        }

        if (is_array($ctx['force_channels'] ?? null)) {
            return in_array('email', $ctx['force_channels'], true);
        }

        return in_array('email', self::channelsOf((string) $this->message_slug), true);
    }

    /** @return string[] a notifier's active channels, asked once a slug for the request */
    private static function channelsOf(string $slug): array
    {
        return self::$channelMemo[$slug] ??= NotificationService::channelsForSlug($slug);
    }

    /**
     * A notifier row is scheduled by ScheduleReconciler and
     * rendered at send time; a literal row is committed content.
     * The list flags the former so a row that may cancel itself
     * (an unpaid-invoice reminder) reads as system-managed.
     */
    public function isAutomated(): bool
    {
        return !$this->isLiteral();
    }

    /**
     * Plain-language send condition derived from the gate's method.
     * A method's name is shared across apps (the CRM's invoice and
     * Books' tax period both gate on stillUnpaid), so the words name
     * no record: the row's subject says which it is. Empty for a gate
     * with no line here, so the list shows the Automated flag
     * without a condition line.
     */
    public function conditionLabel(): string
    {
        return match ((string) ($this->gate_method ?? '')) {
            'stillUnpaid'     => 'sends only while still unpaid',
            'stillOwed'       => 'sends only while still owed',
            'stillIncomplete' => 'sends only while still incomplete',
            'stillPending'    => 'sends only while still pending',
            'stillScheduled'  => 'sends only while still scheduled',
            'stillConsented'  => 'sends only while they still take marketing email',
            default           => '',
        };
    }

    /**
     * Recipient class for list styling: 'admin' for a WP user,
     * 'client' for a stored CRM record, '' when unresolved.
     */
    public function recipientType(): string
    {
        $class = ltrim((string) ($this->recipient_model ?? ''), '\\');
        if ($class === 'WP_User') {
            return 'admin';
        }
        if ($class !== '' && (int) ($this->recipient_id ?? 0) > 0) {
            return 'client';
        }
        return '';
    }

    // -- Recipient resolution (display)

    /**
     * Resolve the recipient object for display. WP users via
     * get_user_by, everything else via resolveById (cache-backed
     * for clients) with a find() fallback. Resolved per row, the
     * same way the activity log resolves its actor.
     */
    public function recipient(): ?object
    {
        $class = ltrim((string) ($this->recipient_model ?? ''), '\\');
        $id    = (int) ($this->recipient_id ?? 0);

        if ($class === '' || $id === 0) {
            return null;
        }

        if ($class === 'WP_User') {
            return get_user_by('id', $id) ?: null;
        }

        if (!class_exists($class)) {
            return null;
        }

        if (method_exists($class, 'resolveById')) {
            $resolved = $class::resolveById($id);
            if ($resolved) {
                return $resolved;
            }
        }

        return $class::find($id);
    }

    /**
     * Display label for the recipient. Prefers a name, then a
     * contact value, then a typed placeholder when the record
     * is gone. Never queries beyond what recipient() resolves.
     */
    public function recipientLabel(): string
    {
        $class = ltrim((string) ($this->recipient_model ?? ''), '\\');
        $id    = (int) ($this->recipient_id ?? 0);

        if ($class === 'WP_User' && $id > 0) {
            return UserSettings::displayName($id);
        }

        $recipient = $this->recipient();

        if (!$recipient) {
            if ($class === '' || $id === 0) {
                return '--';
            }
            $short = substr(strrchr($class, '\\'), 1) ?: $class;
            return $short . ' #' . $id;
        }

        if (method_exists($recipient, 'fullName')) {
            $name = trim((string) $recipient->fullName());
            if ($name !== '') {
                return $name;
            }
        }

        foreach (['display_name', 'title'] as $nameProp) {
            $value = trim((string) ($recipient->$nameProp ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        foreach (['email', 'user_email', 'phone'] as $contactProp) {
            $value = trim((string) ($recipient->$contactProp ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return 'Recipient #' . (int) ($this->recipient_id ?? 0);
    }

    // -- No draft promotion
    // remove when abstract returns true

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /** @return array<int, string>  subject_id => earliest scheduled_at */
    public static function findEarliestPendingBySubjectIds(string $subjectClass, array $subjectIds): array
    {
        return static::repo()?->findEarliestPendingBySubjectIds($subjectClass, $subjectIds) ?? [];
    }

    /**
     * Cancel a single queued row only if it is still pending.
     * Atomic at the repository; returns true when this call
     * flipped pending -> cancelled. Used by the Queue tab bulk
     * cancel so the handler stays off the repository.
     */
    public static function cancelIfPending(int $id): bool
    {
        return static::repo()?->cancelIfPending($id) ?? false;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return MessageQueueRepository::class;
    }
}
