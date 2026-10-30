<?php
// src/Handlers/QueueCancelHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Model\MessageQueue;

/**
 * Bulk-cancel scheduled sends from the Logs hub Queue tab.
 *
 * Each id is routed through MessageQueue::cancelIfPending(),
 * which atomically flips pending -> cancelled and refuses
 * anything the worker has already leased or finished. A
 * cancelled row drops out of the pending scope on the next
 * load.
 *
 * Counts:
 *   cancelled -- flipped pending -> cancelled
 *   skipped   -- not pending (already sent, processing, or
 *                cancelled) or no longer present
 */
final class QueueCancelHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_bulk_cancel_queue';
    }

    protected static function actions(): array
    {
        return ['tssg_bulk_cancel_queue' => 'handle'];
    }

    public static function handle(): array
    {
        $ids = self::optionalIds();
        if (empty($ids)) {
            throw new AjaxException('No IDs provided.');
        }

        $cancelled = 0;
        $skipped   = 0;

        foreach ($ids as $id) {
            if (MessageQueue::cancelIfPending((int) $id)) {
                $cancelled++;
            } else {
                $skipped++;
            }
        }

        return [
            'cancelled' => $cancelled,
            'skipped'   => $skipped,
        ];
    }
}
