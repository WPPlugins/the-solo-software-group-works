<?php
// src/Components/OpeningGrid.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Banking\BankingService;
use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\OpeningRows;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Utils\Money;

/**
 * The opening balances rows, drawn by one component for the two
 * pages that have them (modules/setup.md 7): the Periods tab, which
 * posts them, and the setup wizard's Balances step, which keeps them
 * until Finish. A row takes its balance on the side the account
 * normally carries, as the chart reads it; opening-grid.js sums the
 * rows into the Opening Balance Equity figure and reads them for
 * whichever handler the page posts to.
 *
 * $show picks the rows: all, the paying accounts alone (the bank
 * and card accounts the wizard asks about first, each as a question)
 * or the rest of the balance sheet. Where the build carries Banking
 * a bank, cash or card row can be split into the checks and deposits
 * that had not cleared, each a line of its own in the opening entry.
 *
 * rowsFor() builds the rows from balances and uncleared items in
 * the shape Ledger\OpeningRows answers, so a grid opens the same way
 * on an entry that stands and on balances the wizard kept. It is not
 * named rows(): Blade hands a component's public methods to its view
 * under their names, and a method of that name would stand in the
 * view where the $rows property should.
 */
class OpeningGrid extends Component
{
    public const SHOW_ALL    = 'all';
    public const SHOW_PAYING = 'paying';
    public const SHOW_REST   = 'rest';

    /** @var list<array<string, mixed>> the rows to draw */
    public array $rows;

    public bool $readOnly;

    /** Draw the Opening Balance Equity row under the accounts. */
    public bool $total;

    /** Draw each row as its question: what was in it, or what it owed, on the day. */
    public bool $asks;

    /** Offer the checks and deposits that had not cleared on a bank, cash or card row. */
    public bool $uncleared;

    public string $gridId;
    public string $day;

    /**
     * @param list<array<string, mixed>> $rows rowsFor(), every account's
     * @param string                     $day  the day before the Books start date as a person reads it, for the questions
     */
    public function __construct(
        array $rows,
        string $show = self::SHOW_ALL,
        bool $readOnly = false,
        bool $total = false,
        bool $asks = false,
        string $id = 'tssg-opening-grid',
        string $day = ''
    ) {
        $this->rows = array_values(array_filter(
            $rows,
            static fn(array $row): bool => $show === self::SHOW_ALL || ($show === self::SHOW_PAYING) === $row['paying']
        ));

        $this->readOnly  = $readOnly;
        $this->total     = $total;
        $this->asks      = $asks;
        $this->uncleared = class_exists(BankingService::class);
        $this->gridId    = $id;
        $this->day       = $day;
    }

    public function render(): string
    {
        return 'admin.components.opening-grid';
    }

    /**
     * One row for each live balance sheet account but the ones left
     * out, and after them each archived account that holds a figure,
     * flagged archived: its row is read-only and posting again
     * carries its figure forward. A row's value is its
     * figure on the side the account normally carries, so a credit
     * balance reads as the positive figure the chart shows.
     *
     * @param  array<int, Money>                                    $balances  account id => balance, a debit positive
     * @param  array<int, list<array{note: string, amount: Money}>> $uncleared account id => its uncleared items, money out negative
     * @param  list<string>                                         $leaveOut  system keys of the accounts not asked
     * @return list<array{id: int, name: string, type: string, normal: string, value: string, archived: bool, paying: bool, card: bool, items: list<array{note: string, direction: string, amount: string}>}>
     */
    public static function rowsFor(array $balances, array $uncleared, array $leaveOut = [SystemAccounts::OPENING_EQUITY], bool $withArchived = true): array
    {
        $accounts = new AccountRepository();
        $rows     = [];

        foreach ($accounts->findLive() as $account) {
            if (self::asked($account, $leaveOut)) {
                $rows[] = self::row($account, $balances, $uncleared, false);
            }
        }

        if (!$withArchived) {
            return $rows;
        }

        $archived = array_diff(array_keys($balances), array_column($rows, 'id'));
        foreach ($archived === [] ? [] : $accounts->findByIds($archived) as $account) {
            if ($account->isArchived() && self::asked($account, $leaveOut)) {
                $rows[] = self::row($account, $balances, $uncleared, true);
            }
        }

        return $rows;
    }

    /**
     * The side an account's opening balance is entered on: its type's
     * normal side, turned over for a contra account, so Owner's Draws
     * (equity, contra) takes a debit and accumulated depreciation (an
     * asset, contra) a credit.
     */
    public static function side(Account $account): string
    {
        return $account->hasDebitBalance() !== $account->isContra() ? 'debit' : 'credit';
    }

    /** @param list<string> $leaveOut */
    private static function asked(Account $account, array $leaveOut): bool
    {
        return !$account->isProfitAndLoss() && !in_array((string) $account->system_key, $leaveOut, true);
    }

    /**
     * @param  array<int, Money>                                    $balances
     * @param  array<int, list<array{note: string, amount: Money}>> $uncleared
     * @return array<string, mixed>
     */
    private static function row(Account $account, array $balances, array $uncleared, bool $archived): array
    {
        $id      = (int) $account->id;
        $normal  = self::side($account);
        $balance = $balances[$id] ?? null;
        $items   = [];

        foreach ($uncleared[$id] ?? [] as $item) {
            $amount  = $item['amount'];
            $items[] = [
                'note'      => (string) $item['note'],
                'direction' => $amount->isNegative() ? OpeningRows::OUT : OpeningRows::IN,
                'amount'    => ($amount->isNegative() ? $amount->negate() : $amount)->toDecimal(),
            ];
        }

        return [
            'id'       => $id,
            'name'     => (string) $account->name,
            'type'     => $account->typeLabel(),
            'normal'   => $normal,
            'value'    => $balance instanceof Money && !$balance->isZero() ? ($normal === 'debit' ? $balance : $balance->negate())->toDecimal() : '',
            'archived' => $archived,
            'paying'   => in_array((string) $account->subtype, PeriodService::UNCLEARED_SUBTYPES, true),
            'card'     => (string) $account->subtype === 'credit_card',
            'items'    => $items,
        ];
    }
}
