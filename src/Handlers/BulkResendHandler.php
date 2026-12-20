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
 *
 * reasons says why the failed ones failed, each reason once, and
 * message is the sentence the list shows: the counts, then the
 * reasons. A resend held back from a bounced address writes no log
 * row (MESSAGING.md, A bounced address), so this answer is the one
 * place the person who pressed is told how the mark is cleared.
 */
final class BulkResendHandler extends AbstractAjaxHandler
{
    /** How many different reasons one answer says. */
    private const MOST_REASONS = 3;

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
        $reasons = [];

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
                $reasons[] = trim((string) ($result['error'] ?? ''));
            }
        }

        $reasons = self::reasons($reasons);

        return [
            'sent'    => $sent,
            'failed'  => $failed,
            'skipped' => $skipped,
            'reasons' => $reasons,
            'message' => trim(
                $sent . ' sent'
                . ($failed > 0 ? ', ' . $failed . ' failed' : '')
                . ($skipped > 0 ? ', ' . $skipped . ' no longer in the log' : '')
                . '. ' . implode(' ', $reasons)
            ),
        ];
    }

    /**
     * Why the failed ones failed: each reason once, as a sentence,
     * and no more than MOST_REASONS of them, since a selection may
     * fail for as many reasons as it has rows.
     *
     * @param  list<string> $reasons one per failed resend, '' where none was given
     * @return list<string>
     */
    private static function reasons(array $reasons): array
    {
        $said = [];

        foreach (array_unique(array_filter($reasons)) as $reason) {
            $said[] = rtrim($reason, '.') . '.';
        }

        return array_slice($said, 0, self::MOST_REASONS);
    }
}
