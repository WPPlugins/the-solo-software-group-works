<?php
// src/Tasks/CleanupMessageQueue.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\MessageQueueRepository;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * Daily cleanup of terminal message-queue rows.
 *
 * The worker marks rows sent or failed and never removes
 * them, and cancellations are a status flag, not a delete,
 * so the queue table would grow without bound. This prunes
 * rows that are done with: sent, cancelled, and failures past
 * their retry ceiling, older than the shared log retention
 * window. Live rows (pending, processing, still-retryable
 * failed) are never touched. Sent rows also live in the
 * message log, so nothing is lost.
 */
class CleanupMessageQueue extends AbstractTask
{
    protected static function hook(): string
    {
        return 'tssg_cleanup_message_queue';
    }

    protected static function handle(): void
    {
        $days = Settings::int(SettingKeys::LOG_RETENTION_DAYS, 90);
        if ($days <= 0) {
            return;
        }

        $cutoff = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        $deleted = (new MessageQueueRepository())->deleteTerminalOlderThan($cutoff);
        if ($deleted > 0) {
            static::log("Deleted {$deleted} terminal queue rows older than {$days} days");
        }
    }
}
