<?php
// src/Handlers/BulkResendHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Model\MessageLog;
use TSSG\Works\Service\NotificationService;

/**
 * Resend one or more sent log entries. Routes each id through
 * NotificationService::replay(), which re-dispatches verbatim
 * using the original log's stored rendered content and writes
 * a new log row.
 *
 * Counts:
 *   sent     -- replay succeeded
 *   failed   -- replay returned but the send failed
 *   skipped  -- the source log row could not be found
 */
final class BulkResendHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_bulk_resend';
    }

    protected static function actions(): array
    {
        return ['tssg_bulk_resend' => 'handle'];
    }

    public static function handle(): array
    {
        $ids = self::optionalIds();
        if (empty($ids)) {
            throw new AjaxException('No IDs provided.');
        }

        $sent    = 0;
        $failed  = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            $log = MessageLog::find((int) $id);
            if (!$log) {
                $skipped++;
                continue;
            }

            $result = NotificationService::replay((int) $log->id);
            if (!empty($result['success'])) {
                $sent++;
            } else {
                $failed++;
            }
        }

        return [
            'sent'    => $sent,
            'failed'  => $failed,
            'skipped' => $skipped,
        ];
    }
}
