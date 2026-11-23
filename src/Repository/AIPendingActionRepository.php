<?php
// src/Repository/AIPendingActionRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AIPendingAction;

/**
 * Repository for pending Committed actions. Enforces the one row
 * per user per channel rule through replacement, resolves a row by
 * its confirm token for the confirmation handler, and sweeps
 * expired rows for the cleanup cron.
 */
final class AIPendingActionRepository extends AbstractRepository
{
    private const EXPIRY_MINUTES = 10;

    protected string $table = 'tssg_works_ai_pending_actions';
    protected ?string $modelClass = AIPendingAction::class;

    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        // pending actions are not listed in the admin views
    }

    /** The user's current pending action for a channel, or null. */
    public function forUserChannel(int $userId, string $channel): ?AIPendingAction
    {
        $query = $this->query()
            ->filter('user_id', $userId)
            ->filter('channel', $channel)
            ->limit(1);

        $rows = $this->execute($query);

        return $rows[0] ?? null;
    }

    /** Resolve a pending action by its confirm token, or null. */
    public function byToken(string $token): ?AIPendingAction
    {
        // An empty token is nobody's; '' would read as "is null".
        if ($token === '') {
            return null;
        }

        $query = $this->query()
            ->filter('confirm_token', $token)
            ->limit(1);

        $rows = $this->execute($query);

        return $rows[0] ?? null;
    }

    /**
     * Write a fresh pending action, replacing any existing one for
     * this user and channel so only one is ever live at a time.
     * created_at is set explicitly; the AI repos do not auto-set
     * it. Expiry is now plus the fixed window. The grant is the AI
     * app connection that staged an mcp row, zero elsewhere.
     */
    public function replaceFor(
        int    $userId,
        string $channel,
        string $toolName,
        array  $params,
        string $summary,
        string $token,
        int    $grantId = 0
    ): AIPendingAction {
        $existing = $this->forUserChannel($userId, $channel);
        if ($existing) {
            $this->hardDelete((int) $existing->id);
        }

        $now = current_time('mysql');

        $action = new AIPendingAction([
            'user_id'       => $userId,
            'channel'       => $channel,
            'grant_id'      => $grantId,
            'tool_name'     => $toolName,
            'params'        => wp_json_encode($params),
            'summary'       => $summary,
            'confirm_token' => $token,
            'expires_at'    => gmdate('Y-m-d H:i:s', current_time('timestamp') + (self::EXPIRY_MINUTES * 60)),
            'created_at'    => $now,
        ]);

        $action->save();

        return $action;
    }

    /** Delete one pending action row by id. */
    public function deleteRow(AIPendingAction $action): bool
    {
        return $this->hardDelete((int) $action->id);
    }

    /**
     * Take the row for execution: delete it by id and token in one
     * statement, so of two callers racing to confirm the same
     * proposal exactly one gets it. True for the one that did.
     */
    public function claim(AIPendingAction $action): bool
    {
        $query = $this->query()
            ->filter('id', (int) $action->id)
            ->filter('confirm_token', (string) $action->confirm_token);

        return $this->executeDelete($query) === 1;
    }

    /** Remove every expired pending action. Returns the row count. */
    public function deleteExpired(): int
    {
        return $this->executeDelete(
            $this->query()->wherePrepared('expires_at < %s', current_time('mysql'))
        );
    }
}
