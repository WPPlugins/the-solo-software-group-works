<?php
// src/Move/ItemAccountReplay.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Items\ItemAccounts;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Events\Move\MoveCardRan;
use TSSG\Works\ImportExport\Move\ImportLinks;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\Utils\Log;

/**
 * The income account each item brought in from QuickBooks was sold
 * under, attached once Books knows it (modules/setup.md 5, The item
 * replay).
 *
 * The products and services export names an item's income account.
 * The CRM's card keeps that name with the item's link and knows
 * nothing more of it; the Chart of accounts card says which Books
 * account the name stands for. So the two files may come in either
 * order and the items file is dropped once: run() reads every item
 * link that carries an account name, finds the name in the mappings,
 * and sets the item's income account where the item has none.
 *
 * It runs when the chart card's run ends, when the items card's run
 * ends (onMoveCardRan(), from core's event) and at Finish. An item
 * is named by the id its link holds and written through
 * ItemAccounts, which reads it through core's Items contract, so no
 * class of the CRM's is named here. A name with no mapping, a
 * mapping to an account that takes no sales, and an item that has an
 * account already are each passed over: a person's choice is never
 * replaced.
 */
final class ItemAccountReplay
{
    /** The list the CRM's Products and services card keeps its links under. */
    private const ITEMS = 'items';

    /** core's MoveCardRan for the items list: the listener AfApp::listeners() names. */
    public static function onMoveCardRan(MoveCardRan $event): void
    {
        if ($event->source === Move::QUICKBOOKS && $event->list === self::ITEMS) {
            (new self())->run();
        }
    }

    /** @return int how many items took an account */
    public function run(string $source = Move::QUICKBOOKS): int
    {
        $mappings = new AccountMappings();
        if (!$mappings->any($source)) {
            return 0;
        }

        $items = new ItemAccounts();
        $actor = (int) get_current_user_id();
        $set   = 0;

        foreach (ImportLinks::carrying($source, self::ITEMS) as $link) {
            $name = trim((string) ($link->carried()['income_account'] ?? ''));
            $item = (int) ($link->target_id ?? 0);

            if ($name === '' || $item <= 0 || $link->isLeft() || $items->mappedAccountFor($item) instanceof Account) {
                continue;
            }

            $account = $mappings->accountFor($source, $name);
            if (!$account instanceof Account || !ItemAccounts::takesSales($account)) {
                continue;
            }

            try {
                $items->set($item, (int) $account->id, $actor);
                $set++;
            } catch (LedgerException $e) {
                // An item that has left the Library since: nothing to attach.
                Log::debug('[af] move: an item account could not be attached');
            }
        }

        if ($set > 0) {
            Log::debug('[af] move: ' . $set . ' items took their income account');
        }

        return $set;
    }
}
