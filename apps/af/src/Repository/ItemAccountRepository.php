<?php
// src/Repository/ItemAccountRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\ItemAccount;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;

/**
 * The accounts Library items post to (modules/reports.md 3), one row
 * an item at most, which the table's unique index also guarantees.
 * No draft and no trash: a row is removed for good when its account
 * is cleared.
 */
final class ItemAccountRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_item_accounts';
    protected ?string $modelClass = ItemAccount::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    public function findByItem(int $itemRef): ?ItemAccount
    {
        if ($itemRef <= 0) {
            return null;
        }

        $row = $this->findOneBy('item_ref', $itemRef);

        return $row instanceof ItemAccount ? $row : null;
    }

    /**
     * The income account of each mapped item among those given, read
     * once: what the poster asks for an invoice's lines.
     *
     * @param int[] $itemRefs
     * @return array<int, int> item id => income account id, an item with none left out
     */
    public function incomeAccountIds(array $itemRefs): array
    {
        $itemRefs = array_values(array_unique(array_filter(array_map('intval', $itemRefs), static fn(int $id): bool => $id > 0)));
        if ($itemRefs === []) {
            return [];
        }

        $rows = $this->execute(
            $this->query()->wherePrepared(
                'item_ref IN (' . implode(',', array_fill(0, count($itemRefs), '%d')) . ')',
                ...$itemRefs
            )
        );

        $out = [];
        foreach ($rows as $row) {
            $account = (int) ($row->income_account_id ?? 0);
            if ($account > 0) {
                $out[(int) $row->item_ref] = $account;
            }
        }

        return $out;
    }
}
