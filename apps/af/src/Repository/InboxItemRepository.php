<?php
// src/Repository/InboxItemRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\InboxItem;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\PreparedFilter;

/**
 * Inbox items (modules/expenses.md 3). An item is never a draft, so
 * the Drafts view lists nothing and the default view is every
 * untrashed item; Trash is the worklist's. The waiting count is the
 * Receipts to review pill's (round C).
 */
final class InboxItemRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_inbox_items';
    protected ?string $modelClass = InboxItem::class;

    /** deleted_at without draft: the views are All and Trash. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        match ($viewMode) {
            'trash'  => $query->where('deleted_at IS NOT NULL'),
            'drafts' => $query->where('1 = 0'),
            default  => $query->excludeDeleted(),
        };
    }

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['subject', 'from_address', 'text_excerpt'],
            dateFields: ['received_at', 'created_at'],
        );
    }

    // -- Lookups

    /**
     * The item a message id names, trashed or not, so a redelivery
     * stores nothing. A mail message id is written in angle brackets
     * (<id@host>), which the builder's filters strip as a tag, so the
     * lookup is its own prepared statement.
     */
    public function findByMessageId(string $messageId): ?InboxItem
    {
        $messageId = trim($messageId);
        if ($messageId === '') {
            return null;
        }

        $row = $this->db->get_row(
            $this->db->prepare('SELECT * FROM %i WHERE message_id = %s LIMIT 1', $this->table, $messageId),
            ARRAY_A
        );

        return $row ? $this->hydrateRow($row) : null;
    }

    /** The item an expense was drafted from, trashed or not. */
    public function findByExpense(int $expenseId): ?InboxItem
    {
        if ($expenseId <= 0) {
            return null;
        }

        $rows = $this->execute(
            $this->query()
                ->filter('expense_id', $expenseId)
                ->sortBy('id', 'DESC')
                ->limit(1)
        );

        $item = $rows[0] ?? null;

        return $item instanceof InboxItem ? $item : null;
    }

    /** New and drafted items, untrashed: what waits on the worklist, for one submitter when a field-tier viewer asks. */
    /**
     * The receipts still waiting, newest first: what the matcher reads
     * for a money-out line on a card or bank account (modules/banking.md
     * 5); the reading's total is compared in PHP, since it sits inside
     * the JSON.
     *
     * @return InboxItem[]
     */
    public function findWaiting(int $limit = 200): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->wherePrepared('status IN (%s, %s)', InboxItem::STATUS_NEW, InboxItem::STATUS_DRAFTED)
                ->sortBy('received_at', 'DESC')
                ->limit(max(1, $limit))
        );
    }

    public function countWaiting(?int $userId = null): int
    {
        $query = $this->query()
            ->excludeDeleted()
            ->wherePrepared('status IN (%s, %s)', InboxItem::STATUS_NEW, InboxItem::STATUS_DRAFTED);

        if ($userId !== null && !Access::isCrmUser($userId)) {
            $query->filter('submitted_by', $userId);
        }

        return $this->executeCount($query);
    }

    // -- The row scope

    /** The viewer's own items below the core tier, as a prepared scope every paged read carries (ListHandler::scopeFilters()). */
    public function scopeToSubmitter(FilterCollection $filters, int $userId): FilterCollection
    {
        if (Access::isCrmUser($userId)) {
            return $filters;
        }

        return $filters->add(new PreparedFilter(
            'submitter_scope',
            $this->db->prepare('submitted_by = %d', max(0, $userId))
        ));
    }

    /**
     * The expense an item names as it stands now, a locking read, so
     * a request inside a transaction that began before another
     * request drafted the expense still sees it
     * (ExpenseService::fromInboxItem()). 0 while it names none.
     */
    public function currentExpenseId(int $id): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT expense_id FROM %i WHERE id = %d FOR UPDATE',
            $this->table,
            $id
        ));
    }
}
