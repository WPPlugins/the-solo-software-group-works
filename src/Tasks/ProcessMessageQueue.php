<?php
// src/Tasks/ProcessMessageQueue.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Model\MessageQueue;
use TSSG\Works\Service\HasScheduledMessages;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\QueueMessageContext;
use TSSG\Works\Service\ScheduleReconciler;

/**
 * Queue worker. Runs on the scheduler's 5-minute interval and on
 * a send-now kick (SchedulerRunner::requestImmediateTick).
 *
 * Time-budgeted: drains rows until empty or 20s elapsed. Rows
 * left over are picked up by the next tick (traffic or the
 * external cron), so a large batch drains across ticks with no
 * self-scheduled follow-up.
 *
 * Each run first reclaims stale leases so a tick that crashed or
 * timed out mid-send cannot strand a row in 'processing'.
 *
 * A run walks each of its three lists once: pending rows that are
 * no send to a list, then pending rows of sends to a list, then
 * failed ones, so single emails go first and a row it leaves where
 * it was is passed and the rows behind it still get their turn. A
 * row is left for one reason: it would send an email and the hour
 * has no room for it (MAIL.md, Pacing). The automatic mailbox has
 * sent its hour's limit; or the host turned email away for the
 * hour; or the row is a send to a list and only the fifth of the
 * hour a list leaves to every other email is left. It goes out in a
 * later run, as the hour allows.
 *
 * A row whose email the host turns away for the hour goes back in
 * line as it was, no attempt spent (MessageQueue::waitForRoom()),
 * and the run sends no more email.
 *
 * A send the mail server refused for good is never tried again: the
 * row is marked refused at once, with the server's words, where any
 * other failure is tried again up to the row's ceiling, one try a
 * run.
 *
 * Every row that reaches a terminal state announces it as
 * tssg_queue_row_sent, tssg_queue_row_failed, or
 * tssg_queue_row_cancelled. Batch completion tracking listens to
 * all three, since a batch whose last row cancels is finished
 * just as surely as one whose last row sends.
 */
class ProcessMessageQueue extends AbstractTask
{
    private const BATCH_SIZE = 50;
    private const RETRY_BATCH = 25;
    private const TIME_BUDGET = 20;

    // A row leased longer than this is treated as an orphaned
    // lease. Set well beyond any real send to avoid reclaiming
    // a row that is legitimately mid-flight.
    private const STALE_LEASE_MINUTES = 10;

    /**
     * How many more emails the automatic mailbox may send this hour,
     * as the run stands. Null where there is no automatic mailbox, or
     * nothing holds it, and nothing is paced.
     */
    private static ?int $room = null;

    /** The part of the hour a send to a list leaves to every other email (Mailboxes::keptFromLists()). */
    private static int $kept = 0;

    /** Rows this run left where they were because the hour had no room for them. */
    private static int $held = 0;

    /** @var array<int, true> the rows this run has tried, by id: a row gets one try a run */
    private static array $tried = [];

    protected static function hook(): string
    {
        return 'tssg_process_message_queue';
    }

    protected static function intervalSeconds(): int
    {
        return 300;
    }

    protected static function handle(): void
    {
        $repo = MessageQueue::repo();
        $deadline = microtime(true) + self::TIME_BUDGET;

        // Reclaim leases orphaned by a crashed or timed-out tick.
        // A stale 'processing' row becomes a failed attempt, so
        // the retry walk below can pick it up (or retire it once
        // attempts are spent). Without this it would stay
        // 'processing' forever and never send.
        $reclaimed = $repo->reclaimStaleLeases(self::STALE_LEASE_MINUTES);
        if ($reclaimed > 0) {
            static::log("reclaimed {$reclaimed} stale lease(s)");
        }

        // What the automatic mailbox may still send this hour. It is
        // read once and counted down as the run sends, so the limit
        // costs one query a run and not one a row.
        $mailbox = Mailboxes::automatic();
        self::$room = $mailbox !== null ? Mailboxes::roomThisHour($mailbox) : null;
        self::$kept = $mailbox !== null ? Mailboxes::keptFromLists($mailbox) : 0;
        self::$held = 0;
        self::$tried = [];

        // Pending rows whose time has come, single emails before the
        // sends to a list, then failed rows within their retry ceiling
        [$single, $singleFailed] = self::walk(
            static fn (int $size, ?MessageQueue $after): array => $repo->readyToSend($size, $after, false),
            $repo->lease(...),
            self::BATCH_SIZE,
            $deadline
        );
        [$listed, $listFailed] = self::walk(
            static fn (int $size, ?MessageQueue $after): array => $repo->readyToSend($size, $after, true),
            $repo->lease(...),
            self::BATCH_SIZE,
            $deadline
        );
        [$retried] = self::walk($repo->retryable(...), $repo->leaseRetry(...), self::RETRY_BATCH, $deadline);

        $sent = $single + $listed;
        $failed = $singleFailed + $listFailed;

        if ($sent || $failed || $retried || self::$held) {
            static::log("sent={$sent} failed={$failed} retried={$retried} held=" . self::$held);
        }
    }

    /**
     * One walk of a list, a page at a time, until the list or the
     * run's time ends. $page and $lease are the repository's pair for
     * the list: readyToSend() with lease(), retryable() with
     * leaseRetry(). Each page starts after the last row of the one
     * before, so a row the walk leaves in the list is not met twice.
     *
     * @param callable(int, ?MessageQueue): MessageQueue[] $page
     * @param callable(int): bool                          $lease
     * @return array{0: int, 1: int} the rows that sent, and the rows that did not; a row put back for the host's hour is neither
     */
    private static function walk(callable $page, callable $lease, int $size, float $deadline): array
    {
        $sent = 0;
        $failed = 0;
        $after = null;

        while (microtime(true) < $deadline) {
            $rows = $page($size, $after);
            if (empty($rows)) {
                break;
            }

            foreach ($rows as $row) {
                $after = $row;

                // A row that failed a moment ago is in the second
                // list already. Its next try is a later run's, so a
                // server that said not now is not asked again at once.
                if (isset(self::$tried[(int) $row->id])) {
                    continue;
                }

                $emails = $row->sendsEmail();

                // Held: the hour has no room for the row, or only the
                // part a send to a list leaves to every other email.
                // The row stays as it is and a later run takes it.
                if ($emails && self::$room !== null && self::$room <= ($row->isListSend() ? self::$kept : 0)) {
                    self::$held++;
                    continue;
                }

                if (!$lease((int) $row->id)) {
                    continue;
                }
                $leased = MessageQueue::find((int) $row->id);
                if (!$leased) {
                    continue;
                }

                self::$tried[(int) $row->id] = true;

                if ($emails && self::$room !== null) {
                    self::$room--;
                }

                $went = self::dispatchGuarded($leased);

                if ($went !== null) {
                    $went ? $sent++ : $failed++;
                }

                if (microtime(true) >= $deadline) {
                    break 2;
                }
            }
        }

        return [$sent, $failed];
    }

    // -- Per-row dispatch

    /**
     * dispatch(), with a throw kept to its own row. A row the throw
     * left leased is marked failed and announced like any failed
     * send, so the retry loop takes it at its next attempt; a row
     * already marked sent or cancelled keeps that state, since a send
     * that went out is never sent again. Until the review of 20
     * November 2026 one throw ended the whole run, the row waited in
     * processing for the stale-lease reclaim, and the rest of the
     * batch waited for the next tick. Null as dispatch() answers it.
     */
    private static function dispatchGuarded(MessageQueue $row): ?bool
    {
        try {
            return self::dispatch($row);
        } catch (\Throwable $e) {
            static::log('Dispatch error on row ' . (int) $row->id . ': ' . $e->getMessage());

            $stored = MessageQueue::find((int) $row->id);
            if (!$stored instanceof MessageQueue || !$stored->isProcessing()) {
                return $stored instanceof MessageQueue && $stored->isSent();
            }

            $stored->markFailed('Dispatch error: ' . $e->getMessage());
            self::announceFailure($stored);

            return false;
        }
    }

    /**
     * One leased row: whether it sent, or null where the host turned
     * its email away for the hour and it went back in line.
     */
    private static function dispatch(MessageQueue $row): ?bool
    {
        // Cancel if subject record no longer exists
        if ($row->subject_model && $row->subject_id) {
            $subject = QueueMessageContext::resolveSubject($row);
            if (!$subject) {
                $row->cancel('Subject no longer exists');
                do_action('tssg_queue_row_cancelled', $row);
                return false;
            }
        }

        if ($row->gate_class && $row->gate_method) {
            if (!self::passGate($row)) {
                $row->cancel('Gate refused: ' . $row->gate_class . '::' . $row->gate_method);
                do_action('tssg_queue_row_cancelled', $row);
                return false;
            }
        }

        $recipient = QueueMessageContext::resolveRecipient($row);
        if (!$recipient) {
            $row->markFailed('Recipient not found: ' . ($row->recipient_model ?? 'null') . '#' . ((int) ($row->recipient_id ?? 0)));
            self::announceFailure($row);
            return false;
        }

        $answer = $row->isLiteral()
            ? self::dispatchLiteral($row, $recipient)
            : self::dispatchSlug($row, $recipient);

        // The host turned the email away for what the domain sent this
        // hour (MAIL.md, Pacing): the row goes back in line, and the
        // run sends no more email, since the host would turn it away
        if (!$answer['success'] && $answer['over_limit'] && $row->waitForRoom($answer['error'])) {
            self::$room = 0;
            self::$held++;
            return null;
        }

        if (!$answer['success']) {
            // A send refused for good is not tried again; any
            // other failure is, up to the row's ceiling
            $answer['final']
                ? $row->markRefused($answer['error'])
                : $row->markFailed($answer['error']);
            self::announceFailure($row);
            return false;
        }

        $row->markSent();
        do_action('tssg_notifier_sent', $row);
        do_action('tssg_queue_row_sent', $row);

        // Reconcile for tier advancement
        $subject = QueueMessageContext::resolveSubject($row);
        if ($subject instanceof HasScheduledMessages) {
            try {
                ScheduleReconciler::reconcile($subject);
            } catch (\Throwable $e) {
                static::log('Reconcile error: ' . $e->getMessage());
            }
        }

        return true;
    }

    /**
     * force_channels in the row context overrides the notifier's
     * saved trigger_active pair for this row only. A bulk send
     * picks its channels per batch, and without this the row would
     * quietly fall back to whatever the settings screen last saved.
     * Absent means "use the saved configuration".
     *
     * The row sent where any channel did. Where none did, a channel
     * refused for good is not tried again (MAIL.md, Part 8): with
     * every attempted channel refused the row is final, and with
     * another still worth a try the row is narrowed to it, so its
     * next attempt leaves the refused one out. An email the host
     * turned away for the hour is worth another try, and says so.
     *
     * @return array{success: bool, final: bool, error: string, over_limit: bool}
     */
    private static function dispatchSlug(MessageQueue $row, object $recipient): array
    {
        $ctx = $row->context();
        $forced = $ctx['force_channels'] ?? null;

        $results = NotificationService::dispatchEach(
            slug: (string) $row->message_slug,
            recipient: $recipient,
            objects: QueueMessageContext::buildObjects($row, $recipient),
            extraCtx: $ctx,
            forceChannels: is_array($forced) ? $forced : null
        );

        $refused = [];
        $again = [];
        $hour = null;
        foreach ($results as $channel => $result) {
            if ($result['success']) {
                return self::answer(true);
            }

            if (!empty($result['over_limit'])) {
                $hour = (string) ($result['error'] ?? '');
                $again[] = $channel;
            } elseif ($result['final']) {
                $refused[] = (string) $result['error'];
            } else {
                $again[] = $channel;
            }
        }

        if ($refused !== [] && $again !== []) {
            $ctx['force_channels'] = $again;
            $row->setContext($ctx);
        }

        if ($hour !== null) {
            return self::answer(false, false, $hour !== '' ? $hour : 'Your host turned email away for the hour.', true);
        }

        if ($refused === []) {
            return self::answer(false, false, 'All channels failed or skipped.');
        }

        if ($again === []) {
            return self::answer(false, true, $refused[0]);
        }

        return self::answer(false, false, 'All channels failed or skipped.');
    }

    /** @return array{success: bool, final: bool, error: string, over_limit: bool} */
    private static function dispatchLiteral(MessageQueue $row, object $recipient): array
    {
        $ctx = $row->context();
        $channel = (string) ($ctx['channel'] ?? 'email');

        // The address the send's confirm counted and its enqueue
        // checked: a business's primary contact's where it has none
        // of its own. Read off the record's own column, such a client
        // was counted, queued and never sent to, with no row in the
        // Messages log (Grok's receipt of 3.1.1-rc.1).
        $to = trim((string) ($channel === 'email'
            ? NotificationService::resolveEmail($recipient)
            : NotificationService::resolvePhone($recipient)));

        // No later try finds an address, so the row says so and stops
        if ($to === '') {
            return self::answer(false, true, $channel === 'email' ? 'There is no email address to send to.' : 'There is no phone number to send to.');
        }

        $files = QueueMessageContext::files($row);

        // The tier travels with the row. A literal row has a
        // rendered body and no slug, so nothing here can classify
        // it, and passing nothing would refuse every queued
        // transactional text against an express recipient.
        $result = NotificationService::sendRendered(
            type: $channel,
            to: $to,
            subject: (string) ($row->rendered_subject ?? ''),
            body: (string) ($row->rendered_body ?? ''),
            files: $files,
            includeFooter: (bool) ($ctx['include_footer'] ?? false),
            recipient: $recipient,
            logFields: [
                'message_id' => null,
                'source_type' => $ctx['source_type'] ?? null,
                'source_id' => isset($ctx['source_id']) ? (int) $ctx['source_id'] : null,
                'sender_user_id' => isset($ctx['sender_user_id']) ? (int) $ctx['sender_user_id'] : null,
                'subject_model' => (string) ($row->subject_model ?? ''),
                'subject_id' => (int) ($row->subject_id ?? 0),
            ],
            smsTier: $row->requiredTier(),
            marketing: !empty($ctx['marketing'])
        );

        if (!empty($result['over_limit'])) {
            return self::answer(false, false, (string) ($result['error'] ?? '') ?: 'Your host turned email away for the hour.', true);
        }

        // A refusal keeps the server's words on the row, since no
        // later attempt will say them again
        return $result['final']
            ? self::answer(false, true, (string) ($result['error'] ?? '') ?: 'Send failed.')
            : self::answer((bool) $result['success'], false, 'Send failed.');
    }

    /**
     * What a row's dispatch answers: whether it sent, and where it
     * did not, whether that is final and the error the row keeps, and
     * whether the host turned its email away for the hour.
     *
     * @return array{success: bool, final: bool, error: string, over_limit: bool}
     */
    private static function answer(bool $success, bool $final = false, string $error = '', bool $overLimit = false): array
    {
        return ['success' => $success, 'final' => $final, 'error' => $error, 'over_limit' => $overLimit];
    }

    /**
     * Announce a failed row on both hooks. tssg_notifier_failed is
     * the alerting hook, fired with the one payload
     * NotificationService::dispatch() fires it with, the details
     * array, here with the row under 'row'; tssg_queue_row_failed
     * is the batch-completion hook and always carries the row, so
     * a listener tracking a batch never has to type-check what it
     * was handed.
     */
    private static function announceFailure(MessageQueue $row): void
    {
        do_action('tssg_notifier_failed', [
            'row'       => $row,
            'slug'      => (string) ($row->message_slug ?? ''),
            'recipient' => $row->recipient(),
            'results'   => [],
            'objects'   => [],
            'extra'     => $row->context(),
        ]);
        do_action('tssg_queue_row_failed', $row);
    }

    // -- Gate

    private static function passGate(MessageQueue $row): bool
    {
        $class = (string) $row->gate_class;
        $method = (string) $row->gate_method;

        if (!class_exists($class) || !method_exists($class, $method)) {
            static::log('Gate missing: ' . $class . '::' . $method);
            return false;
        }

        $recipient = QueueMessageContext::resolveRecipient($row) ?? new \stdClass();

        try {
            return (bool) $class::$method($recipient, $row->context());
        } catch (\Throwable $e) {
            static::log('Gate threw: ' . $e->getMessage());
            return false;
        }
    }

}
