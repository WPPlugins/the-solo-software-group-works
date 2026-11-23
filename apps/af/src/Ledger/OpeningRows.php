<?php
// src/Ledger/OpeningRows.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal is thrown to code and answered by the dispatch envelope; none
// is written into HTML.

use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Utils\Money;

/**
 * The opening balances grid's rows, read one way for its two
 * callers (modules/ledger.md 6, modules/setup.md 5): the Periods
 * tab, which posts them, and the setup wizard's Balances step,
 * which keeps them until Finish. A row is {account_id, side,
 * amount}: a positive amount on the side the grid entered it, the
 * row's normal side or the other one for a figure typed negative,
 * so a change to an account's contra flag between page load and
 * post never turns a balance over. A blank or a zero is skipped.
 *
 * A bank, cash or card account's row may carry uncleared, a list
 * of {note, direction, amount}: a check or a deposit that had not
 * cleared on the day before the Books start date, out for money
 * leaving the account and in for money arriving. Each becomes a
 * line of its own in the opening entry, so the first
 * reconciliation finds it (PeriodService::postOpeningBalances()).
 * fromEntry() reads an entry that stands back into the same shape,
 * for the grid both pages draw (x-tssg.opening-grid).
 */
final class OpeningRows
{
    public const OUT = 'out';
    public const IN  = 'in';

    /** An amount as the grid sends it: positive, with its side beside it. */
    private const AMOUNT = '/^\d{1,12}(\.\d{1,2})?$/';

    /**
     * The balances by account, a debit positive, and the uncleared
     * items by account, money out negative.
     *
     * @return array{0: array<int, Money>, 1: array<int, list<array{note: string, amount: Money}>>}
     */
    public static function read(mixed $posted, string $currency): array
    {
        if (!is_array($posted)) {
            throw new LedgerException('The balances did not arrive whole.');
        }

        $balances  = [];
        $uncleared = [];

        foreach ($posted as $row) {
            $accountId = is_array($row) ? (int) ($row['account_id'] ?? 0) : 0;
            $side      = is_array($row) ? (string) ($row['side'] ?? '') : '';

            if ($accountId <= 0 || !in_array($side, ['debit', 'credit'], true)) {
                throw new LedgerException('The balances did not arrive whole.');
            }

            $money = self::amount($row['amount'] ?? '', $currency, 'Enter balances as numbers with up to two decimals.');
            if ($money !== null) {
                $signed               = $side === 'debit' ? $money : $money->negate();
                $balances[$accountId] = isset($balances[$accountId]) ? $balances[$accountId]->plus($signed) : $signed;
            }

            foreach (is_array($row['uncleared'] ?? null) ? $row['uncleared'] : [] as $item) {
                $direction = is_array($item) ? (string) ($item['direction'] ?? '') : '';
                $note      = is_array($item) ? trim((string) ($item['note'] ?? '')) : '';

                if (!in_array($direction, [self::OUT, self::IN], true)) {
                    throw new LedgerException('The balances did not arrive whole.');
                }

                $amount = self::amount($item['amount'] ?? '', $currency, 'Enter each uncleared amount as a number with up to two decimals.');
                if ($amount === null) {
                    continue;
                }
                if ($note === '') {
                    throw new LedgerException('Give each check or deposit that had not cleared a note, such as its number or who it was to.');
                }

                $uncleared[$accountId][] = [
                    'note'   => mb_substr($note, 0, 255),
                    'amount' => $direction === self::OUT ? $amount->negate() : $amount,
                ];
            }
        }

        return [$balances, $uncleared];
    }

    /**
     * The same two answers read back from an opening entry that
     * stands: each account's whole figure, a debit positive, and on a
     * bank, cash or card account the lines that are not its main
     * line, which are the uncleared items it was posted with. What
     * the Periods tab's grid opens on.
     *
     * @return array{0: array<int, Money>, 1: array<int, list<array{note: string, amount: Money}>>}
     */
    public static function fromEntry(JournalEntry $entry, string $currency): array
    {
        $balances  = [];
        $uncleared = [];

        foreach ($entry->lines() as $line) {
            $accountId = (int) $line->account_id;
            $moved     = $line->debit($currency)->minus($line->credit($currency));
            $note      = trim((string) ($line->description ?? ''));

            $balances[$accountId] = isset($balances[$accountId]) ? $balances[$accountId]->plus($moved) : $moved;

            if ($note !== '' && $note !== PeriodService::OPENING_LINE) {
                $uncleared[$accountId][] = ['note' => $note, 'amount' => $moved];
            }
        }

        return [$balances, $uncleared];
    }

    /** A posted figure as Money, null for a blank or a zero. */
    private static function amount(mixed $posted, string $currency, string $refusal): ?Money
    {
        $value = str_replace([',', ' '], '', trim((string) $posted));
        if ($value === '') {
            return null;
        }
        if (!preg_match(self::AMOUNT, $value)) {
            throw new LedgerException($refusal);
        }

        $money = Money::fromDecimal($value, $currency);

        return $money->isZero() ? null : $money;
    }
}
