<?php
// src/Items/ItemAccounts.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Items;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\ItemAccount;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Repository\ItemAccountRepository;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\Items;
use TSSG\Works\Events\Billing\ItemSnapshot;

/**
 * The account a Library item posts to (modules/reports.md 3 and 5).
 * The item is the CRM's and Books keeps one thing about it: which
 * income account a line picked from it credits. Everything else
 * about an item, its name included, is read through core's Items
 * contract at the moment it is shown, never from a copy.
 *
 * incomeAccountFor() is what the poster asks for a line that names an
 * item. It answers only a live income account that takes sales: a
 * mapping whose account was archived, retyped or made a contra
 * account is passed over, and the line posts to the default income
 * account as a typed line does. set() is
 * the panel's one write. A changed mapping moves no posted entry; an
 * invoice edited afterwards posts its lines where the mapping then
 * points. Every refusal is a LedgerException with the sentence the
 * person reads, and every change is logged with the account before
 * and after.
 */
final class ItemAccounts
{
    private ItemAccountRepository $rows;

    /** @var array<int, ?Account> item id => its live income account, read once */
    private array $income = [];

    public function __construct()
    {
        $this->rows = new ItemAccountRepository();
    }

    // -- Reading

    /** The income account a line picked from the item credits, or null for the default. */
    public function incomeAccountFor(int $itemRef): ?Account
    {
        if ($itemRef <= 0) {
            return null;
        }

        if (!array_key_exists($itemRef, $this->income)) {
            $this->income[$itemRef] = self::liveIncome((int) ($this->rows->findByItem($itemRef)?->income_account_id ?? 0));
        }

        return $this->income[$itemRef];
    }

    /**
     * The account the item's row names, live or not: what the panel
     * shows, so an archived account reads as what it is and not as
     * no choice at all.
     */
    public function mappedAccountFor(int $itemRef): ?Account
    {
        $id      = (int) ($this->rows->findByItem($itemRef)?->income_account_id ?? 0);
        $account = $id > 0 ? Account::find($id) : null;

        return $account instanceof Account ? $account : null;
    }

    /**
     * The items among those given that have a row of their own, item
     * id => the account it names, read at once: what a list of items
     * asks where it would otherwise ask item by item.
     *
     * @param int[] $itemRefs
     * @return array<int, int>
     */
    public function mappedAccountIds(array $itemRefs): array
    {
        return $this->rows->incomeAccountIds($itemRefs);
    }

    /**
     * Every live item's name by id, through core's Items contract;
     * empty where no app provides one.
     *
     * @return array<int, string>
     */
    public function names(): array
    {
        $names = [];
        foreach (self::items()?->all() ?? [] as $item) {
            $names[$item->id] = $item->name;
        }

        return $names;
    }

    // -- Writing

    /**
     * Point an item at an income account, or back at the default
     * with null. The row is written with the first account and
     * removed when the last one is cleared.
     */
    public function set(int $itemRef, ?int $incomeAccountId, int $actorId): void
    {
        $item = $itemRef > 0 ? self::items()?->find($itemRef) : null;
        if (!$item instanceof ItemSnapshot) {
            throw new LedgerException('That item is no longer in the Library.');
        }

        $account = null;
        if ($incomeAccountId !== null && $incomeAccountId > 0) {
            $account = self::liveIncome($incomeAccountId);
            if ($account === null) {
                throw new LedgerException('Choose a live income account.');
            }
        }

        $row    = $this->rows->findByItem($itemRef);
        $before = $row instanceof ItemAccount ? (int) ($row->income_account_id ?? 0) : 0;
        $after  = $account instanceof Account ? (int) $account->id : 0;

        if ($before === $after) {
            return;
        }

        if ($after === 0 && $row instanceof ItemAccount && (int) ($row->expense_account_id ?? 0) === 0) {
            if (!$this->rows->hardDelete((int) $row->id)) {
                throw new LedgerException('The account could not be cleared.');
            }
        } else {
            $row ??= new ItemAccount();
            $row->item_ref          = $itemRef;
            $row->income_account_id = $after > 0 ? $after : null;

            if (!$row->save()) {
                throw new LedgerException('The account could not be saved.');
            }
        }

        unset($this->income[$itemRef]);
        $this->log($item, $before, $account, $actorId);
    }

    // -- Internals

    /**
     * The row is logged against the account the item now posts to,
     * or the one it left when the choice was cleared, since an
     * account is what the Accounting activity page lists; the item
     * rides the sentence and the meta.
     */
    private function log(ItemSnapshot $item, int $beforeId, ?Account $after, int $actorId): void
    {
        $before  = $beforeId > 0 ? Account::find($beforeId) : null;
        $subject = $after ?? ($before instanceof Account ? $before : null);
        if ($subject === null) {
            return;
        }

        $was = $before instanceof Account ? $before->displayTitle() : 'the default income account';
        $now = $after instanceof Account ? $after->displayTitle() : 'the default income account';

        LedgerActivityLog::recordFor(
            $subject,
            LedgerActivityLog::ACTION_ITEM_ACCOUNT_SET,
            $item->name . ' posts to ' . $now . '; it posted to ' . $was . ' before',
            [
                'item_ref'        => $item->id,
                'item'            => $item->name,
                'from_account_id' => $beforeId > 0 ? $beforeId : null,
                'to_account_id'   => $after instanceof Account ? (int) $after->id : null,
            ],
            $actorId
        );
    }

    /**
     * The account while it is a live income account that takes
     * sales, else null. A contra account (discounts, returns) is
     * income in the chart and never what an item earns.
     */
    private static function liveIncome(int $accountId): ?Account
    {
        $account = $accountId > 0 ? Account::find($accountId) : null;

        return $account instanceof Account && self::takesSales($account) ? $account : null;
    }

    /** Whether an account may be what an item posts to: what the panel offers and what set() accepts. */
    public static function takesSales(Account $account): bool
    {
        return !$account->isDraft()
            && !$account->isArchived()
            && !$account->isContra()
            && $account->type === Account::TYPE_INCOME;
    }

    private static function items(): ?Items
    {
        $items = Apps::provider(Items::class);

        return $items instanceof Items ? $items : null;
    }
}
