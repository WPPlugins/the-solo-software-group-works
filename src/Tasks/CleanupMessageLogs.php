<?php
// src/Tasks/CleanupMessageLogs.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\ActivityLogRepository;
use TSSG\Works\Repository\InboundSmsLogRepository;
use TSSG\Works\Repository\MessageLogRepository;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * Daily cleanup of old message log, activity log and inbound text log
 * entries.
 */
class CleanupMessageLogs extends AbstractTask
{
    protected static function hook(): string
    {
        return 'tssg_cleanup_message_logs';
    }

    protected static function handle(): void
    {
        $days = Settings::int(SettingKeys::LOG_RETENTION_DAYS, 90);
        if ($days <= 0) {
            return;
        }

        $cutoff = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        $msgDeleted = (new MessageLogRepository())->deleteOlderThan($cutoff);
        if ($msgDeleted > 0) {
            static::log("Deleted {$msgDeleted} message log entries older than {$days} days");
        }

        $actDeleted = (new ActivityLogRepository())->deleteOlderThan($cutoff);
        if ($actDeleted > 0) {
            static::log("Deleted {$actDeleted} activity log entries older than {$days} days");
        }

        // The inbound text log, which the free build does not carry.
        if (class_exists(InboundSmsLogRepository::class)) {
            $inDeleted = (new InboundSmsLogRepository())->deleteOlderThan($cutoff);
            if ($inDeleted > 0) {
                static::log("Deleted {$inDeleted} inbound text log entries older than {$days} days");
            }
        }
    }
}
