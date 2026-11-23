<?php
// src/Tasks/ProcessMessageQueue.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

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
        $sent = 0;
        $failed = 0;
        $retried = 0;

        // Reclaim leases orphaned by a crashed or timed-out tick.
        // A stale 'processing' row becomes a failed attempt, so
        // the retry loop below can pick it up (or retire it once
        // attempts are spent). Without this it would stay
        // 'processing' forever and never send.
        $reclaimed = $repo->reclaimStaleLeases(self::STALE_LEASE_MINUTES);
        if ($reclaimed > 0) {
            static::log("reclaimed {$reclaimed} stale lease(s)");
        }

        // Pending rows whose time has come
        while (microtime(true) < $deadline) {
            $rows = $repo->readyToSend(self::BATCH_SIZE);
            if (empty($rows)) {
                break;
            }

            $worked = false;
            foreach ($rows as $row) {
                if (!$repo->lease((int) $row->id)) {
                    continue;
                }
                $leased = MessageQueue::find((int) $row->id);
                if (!$leased) {
                    continue;
                }

                $worked = true;
                self::dispatchGuarded($leased) ? $sent++ : $failed++;

                if (microtime(true) >= $deadline) {
                    break 2;
                }
            }

            if (!$worked) {
                break;
            }
        }

        // Failed rows within retry ceiling
        while (microtime(true) < $deadline) {
            $rows = $repo->retryable(self::RETRY_BATCH);
            if (empty($rows)) {
                break;
            }

            $worked = false;
            foreach ($rows as $row) {
                if (!$repo->leaseRetry((int) $row->id)) {
                    continue;
                }
                $leased = MessageQueue::find((int) $row->id);
                if (!$leased) {
                    continue;
                }

                $worked = true;
                if (self::dispatchGuarded($leased)) {
                    $retried++;
                }

                if (microtime(true) >= $deadline) {
                    break 2;
                }
            }

            if (!$worked) {
                break;
            }
        }

        if ($sent || $failed || $retried) {
            static::log("sent={$sent} failed={$failed} retried={$retried}");
        }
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
     * batch waited for the next tick.
     */
    private static function dispatchGuarded(MessageQueue $row): bool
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

    private static function dispatch(MessageQueue $row): bool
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

        $success = $row->isLiteral()
            ? self::dispatchLiteral($row, $recipient)
            : self::dispatchSlug($row, $recipient);

        if (!$success) {
            $row->markFailed($row->isLiteral() ? 'Send failed.' : 'All channels failed or skipped.');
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
     */
    private static function dispatchSlug(MessageQueue $row, object $recipient): bool
    {
        $ctx = $row->context();
        $forced = $ctx['force_channels'] ?? null;

        $results = NotificationService::dispatch(
            slug: (string) $row->message_slug,
            recipient: $recipient,
            objects: QueueMessageContext::buildObjects($row, $recipient),
            extraCtx: $ctx,
            forceChannels: is_array($forced) ? $forced : null
        );
        return in_array(true, $results, true);
    }

    private static function dispatchLiteral(MessageQueue $row, object $recipient): bool
    {
        $ctx = $row->context();
        $channel = (string) ($ctx['channel'] ?? 'email');

        $to = $channel === 'email'
            ? trim((string) ($recipient->email ?? ''))
            : trim((string) ($recipient->phone ?? ''));

        if ($to === '') {
            return false;
        }

        $files = (isset($ctx['files']) && is_array($ctx['files'])) ? $ctx['files'] : [];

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
            ],
            smsTier: $row->requiredTier()
        );

        return !empty($result['success']);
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
