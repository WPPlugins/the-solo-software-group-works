<?php
// src/Ledger/LedgerQuery.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Database\Tables\AccountTable;
use TSSG\Works\Af\Database\Tables\ExpenseTable;
use TSSG\Works\Af\Database\Tables\JournalEntryTable;
use TSSG\Works\Af\Database\Tables\JournalLineTable;
use TSSG\Works\Af\Database\Tables\PostingTable;
use TSSG\Works\Af\Database\Tables\VendorCreditTable;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\ClientAliasRepository;
use TSSG\Works\Af\Repository\JournalEntryRepository;
use TSSG\Works\Af\Repository\JournalLineRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Reports\Sums;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\BillingSource;
use TSSG\Works\Contracts\Party;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The ledger's read side (REPORTS.md 1, modules/ledger.md 10): the
 * sums the chart, the account page, the panels and the reports draw
 * over the journal lines as they stand. Reversal pairs need no
 * special handling here, since a reversal cancels its entry by
 * summing to nothing. Every statement is prepared with its tables
 * bound as %i and every amount leaves as Money in the ledger's
 * currency; the decimal string a display needs comes from format(),
 * which hands FormatUtils the string and never a float.
 *
 * It is the accrual answer to Reports\Sums (modules/reports.md 5):
 * movement() and balances() are what every statement and breakdown
 * is written against, with the year-end closes left out so a closed
 * year reads what it earned, and Reports\CashBasis answers the same
 * two over this class. lines() and entries() serve the General
 * Ledger and the Journal, which are the book itself and list the
 * closes like any other entry.
 */
final class LedgerQuery implements Sums
{
    private \wpdb $db;
    private string $currency;

    /** @var ?array<int, array{debit: string, credit: string}> */
    private ?array $balances = null;

    /** @var ?array<int, array{debit: string, credit: string}> the current fiscal year's sums, read once */
    private ?array $thisYear = null;

    /** @var ?array<int, list<Account>> parent id => its sub-accounts, live and archived, read once */
    private ?array $children = null;

    /** @var array<int, array<string, array{amount: Money, entries: list<array{entry: JournalEntry, source: string}>}>> receivableLegs() by client */
    private array $legs = [];

    public function __construct()
    {
        global $wpdb;

        $this->db       = $wpdb;
        $this->currency = Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD');
    }

    public function currency(): string
    {
        return $this->currency;
    }

    // -- Balances

    /**
     * Debit and credit totals per account over every line, keyed by
     * account id, read once per instance; an account with no lines is
     * absent. The chart's and the account page's figure; a report
     * asks balances() for a day instead.
     *
     * @return array<int, array{debit: string, credit: string}>
     */
    private function allTimeSums(): array
    {
        if ($this->balances !== null) {
            return $this->balances;
        }

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT account_id, COALESCE(SUM(debit), 0) AS debit, COALESCE(SUM(credit), 0) AS credit
                 FROM %i
                 GROUP BY account_id",
                JournalLineTable::tableName()
            ),
            ARRAY_A
        );

        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[(int) $row['account_id']] = [
                'debit'  => (string) $row['debit'],
                'credit' => (string) $row['credit'],
            ];
        }

        return $this->balances = $out;
    }

    /**
     * An account's balance on its normal side: debits less credits for
     * an asset, cost or expense account, credits less debits for the
     * rest, and a contra account flipped, so Discounts Given reads as
     * the positive figure a bookkeeper expects.
     */
    public function balanceOf(Account $account): Money
    {
        return $this->netFor($account, $this->allTimeSums()[(int) $account->id] ?? null);
    }

    /**
     * Debit and credit totals per account over the current fiscal
     * year to today, keyed by account id, read once per instance.
     * This is what an income, cost of sales or expense row shows as
     * This year (modules/ledger.md 4): every line ever would read
     * everything since the last year-end close.
     *
     * @return array<int, array{debit: string, credit: string}>
     */
    public function balancesThisYear(): array
    {
        if ($this->thisYear !== null) {
            return $this->thisYear;
        }

        $periods = new PeriodService();
        $today   = current_time('Y-m-d');
        [$from]  = $periods->fiscalYearBounds($periods->fiscalYearOf($today));

        return $this->thisYear = (new JournalLineRepository())->balancesByAccount($from, $today);
    }

    public function thisYearOf(Account $account): Money
    {
        return $this->netFor($account, $this->balancesThisYear()[(int) $account->id] ?? null);
    }

    /** The chart's figure: as of today for a balance sheet account, this fiscal year to date for a profit and loss one. */
    public function chartFigureOf(Account $account): Money
    {
        return $account->isProfitAndLoss() ? $this->thisYearOf($account) : $this->balanceOf($account);
    }

    /** True when any sub-account, live or archived, hangs under the account. */
    public function hasSubAccounts(Account $account): bool
    {
        return ($this->subAccounts()[(int) $account->id] ?? []) !== [];
    }

    /**
     * The chart's figure for a parent with its sub-accounts in it, on
     * the same basis as chartFigureOf(): the balance for a balance
     * sheet account, this fiscal year for a profit and loss one
     * (modules/ledger.md 4).
     */
    public function familyFigureOf(Account $account): Money
    {
        return $this->familyNet($account, $account->isProfitAndLoss() ? $this->balancesThisYear() : $this->allTimeSums());
    }

    /** The account page's Balance with the sub-accounts in it: every line, as balanceOf() reads. */
    public function familyBalanceOf(Account $account): Money
    {
        return $this->familyNet($account, $this->allTimeSums());
    }

    /**
     * Every member's net on the type's normal side, summed, then the
     * parent's contra flip: a sub-account shares its parent's type, so
     * one side serves the family, and a contra sub-account (accumulated
     * depreciation under equipment) reduces the total rather than
     * adding to it. Archived sub-accounts count, since their history is
     * still in the books.
     *
     * @param array<int, array{debit: string, credit: string}> $sums
     */
    private function familyNet(Account $account, array $sums): Money
    {
        $net = Money::ofMinor(0, $this->currency);

        foreach (array_merge([$account], $this->subAccounts()[(int) $account->id] ?? []) as $member) {
            $memberSums = $sums[(int) $member->id] ?? ['debit' => '0', 'credit' => '0'];
            $debit      = $this->money($memberSums['debit']);
            $credit     = $this->money($memberSums['credit']);
            $net        = $net->plus($account->hasDebitBalance() ? $debit->minus($credit) : $credit->minus($debit));
        }

        return $account->isContra() ? $net->negate() : $net;
    }

    /** @return array<int, list<Account>> */
    private function subAccounts(): array
    {
        if ($this->children !== null) {
            return $this->children;
        }

        $this->children = [];
        foreach ((new AccountRepository())->findSubAccounts() as $child) {
            $this->children[(int) $child->parent_id][] = $child;
        }

        return $this->children;
    }

    /** @param ?array{debit: string, credit: string} $sums */
    private function netFor(Account $account, ?array $sums): Money
    {
        $sums  ??= ['debit' => '0', 'credit' => '0'];
        $debit  = $this->money($sums['debit']);
        $credit = $this->money($sums['credit']);
        $net    = $account->hasDebitBalance() ? $debit->minus($credit) : $credit->minus($debit);

        return $account->isContra() ? $net->negate() : $net;
    }

    // -- Lines

    /**
     * The last lines posted to an account, newest entry first: the
     * entry's reference, date and kind, the line's side and amount as
     * Money, and its description.
     *
     * @return list<array{entry_id: int, reference: string, date: string, kind: string, side: string, amount: Money, description: string}>
     */
    public function recentLines(int $accountId, int $limit = 10): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT e.id AS entry_id, e.reference, e.entry_date, e.kind, l.debit, l.credit, l.description
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 WHERE l.account_id = %d
                 ORDER BY e.entry_date DESC, l.id DESC
                 LIMIT %d",
                JournalLineTable::tableName(),
                JournalEntryTable::tableName(),
                $accountId,
                max(1, $limit)
            ),
            ARRAY_A
        );

        $out = [];
        foreach ($rows ?: [] as $row) {
            $debit = $this->money((string) $row['debit']);
            $out[] = [
                'entry_id'    => (int) $row['entry_id'],
                'reference'   => (string) $row['reference'],
                'date'        => (string) $row['entry_date'],
                'kind'        => (string) $row['kind'],
                'side'        => $debit->isZero() ? 'Cr' : 'Dr',
                'amount'      => $debit->isZero() ? $this->money((string) $row['credit']) : $debit,
                'description' => (string) ($row['description'] ?? ''),
            ];
        }

        return $out;
    }

    // -- Periods

    /**
     * Entries and debits per month over a window, keyed by Y-m, for
     * the Periods tab's months table; a month with nothing posted is
     * absent.
     *
     * @return array<string, array{entries: int, debits: Money}>
     */
    public function monthTotals(string $from, string $to): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT LEFT(e.entry_date, 7) AS ym, COUNT(DISTINCT e.id) AS entries, COALESCE(SUM(l.debit), 0) AS debits
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 WHERE e.entry_date BETWEEN %s AND %s
                 GROUP BY LEFT(e.entry_date, 7)",
                JournalLineTable::tableName(),
                JournalEntryTable::tableName(),
                $from,
                $to
            ),
            ARRAY_A
        );

        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[(string) $row['ym']] = [
                'entries' => (int) $row['entries'],
                'debits'  => $this->money((string) $row['debits']),
            ];
        }

        return $out;
    }

    /**
     * The net of the profit and loss accounts over a window, positive
     * for a profit: what a year-end close moves to Retained Earnings
     * (LEDGER.md 5.3). The closes themselves are left out, with the
     * reversals a reopen posts for them (modules/reports.md 2,
     * Closing entries): read with them in, a closed year netted to
     * nothing. The close does not read this; it sums the year's lines
     * itself, before its own entry exists (PeriodService::closeYear()).
     */
    public function profitAndLoss(string $from, string $to): Money
    {
        $net = Money::ofMinor(0, $this->currency);
        foreach ((new JournalLineRepository())->movementByAccount($from, $to, Account::PROFIT_AND_LOSS_TYPES) as $sums) {
            $net = $net->plus($this->money($sums['credit']))->minus($this->money($sums['debit']));
        }

        return $net;
    }

    // -- The panels

    /**
     * The entries behind every posting row carrying a billing
     * reference (the invoice, its payments and refunds) and their
     * reversals, newest first, each with the source that posted it. A
     * reversal reads through the entry it reverses, since the posting
     * row of a new revision names the new entry and the void row the
     * reversal.
     *
     * With $clientId, the entries whose receivable legs concern the
     * reference join them: the client's credit notes, and an invoice
     * carrying this one's balance (receivableLegs()).
     *
     * @return list<array{entry: JournalEntry, source: string}>
     */
    public function entriesForReference(string $reference, ?int $clientId = null): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT e.id, p.source_type
                 FROM %i e
                 INNER JOIN %i p ON p.journal_id = COALESCE(e.reverses_id, e.id)
                 WHERE p.reference = %s
                 ORDER BY e.id DESC",
                JournalEntryTable::tableName(),
                PostingTable::tableName(),
                $reference
            ),
            ARRAY_A
        );

        $sources = [];
        foreach ($rows ?: [] as $row) {
            $sources[(int) $row['id']] ??= (string) $row['source_type'];
        }
        if ($clientId !== null) {
            foreach ($this->receivableLegs($clientId)[$reference]['entries'] ?? [] as $leg) {
                $sources[(int) $leg['entry']->id] ??= $leg['source'];
            }
        }
        if ($sources === []) {
            return [];
        }

        $entries = (new JournalEntryRepository())->findByIds(array_keys($sources));
        usort($entries, static fn(JournalEntry $a, JournalEntry $b): int => (int) $b->id <=> (int) $a->id);

        return array_map(static fn(JournalEntry $entry): array => [
            'entry'  => $entry,
            'source' => Posting::sourceLabelFor($sources[(int) $entry->id]),
        ], $entries);
    }

    /**
     * The receivable Books still carries for a billing reference: the
     * Accounts Receivable debits less credits over the entries behind
     * its posting rows and their reversals. With $clientId it also
     * counts the receivable legs posted under another reference that
     * concern this one (receivableLegs(): the client's credit notes,
     * and a balance carried from one invoice to the next), which is
     * the figure the invoice's Ledger panel shows (POSTING.md 3,
     * Partial payments).
     */
    public function receivableForReference(string $reference, ?int $clientId = null): Money
    {
        $ar = (new AccountRepository())->findBySystemKey(SystemAccounts::AR);
        if (!$ar instanceof Account) {
            return Money::ofMinor(0, $this->currency);
        }

        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 WHERE l.account_id = %d
                   AND COALESCE(e.reverses_id, e.id) IN (
                       SELECT p.journal_id FROM %i p WHERE p.reference = %s AND p.journal_id IS NOT NULL
                   )",
                JournalLineTable::tableName(),
                JournalEntryTable::tableName(),
                (int) $ar->id,
                PostingTable::tableName(),
                $reference
            ),
            ARRAY_A
        );

        $own = $this->money((string) ($row['debit'] ?? '0'))->minus($this->money((string) ($row['credit'] ?? '0')));

        if ($clientId === null) {
            return $own;
        }

        $leg = $this->receivableLegs($clientId)[$reference]['amount'] ?? null;

        return $leg instanceof Money ? $own->plus($leg) : $own;
    }

    /**
     * A client's standing in Books (the Balance panel): the receivable
     * open against them, the credits they hold on account and the
     * lifetime total their invoices posted, over the lines carrying
     * their ref and the refs merged into them (client_alias).
     *
     * The receivable is summed invoice by invoice, each with the legs
     * posted elsewhere that concern it (receivableLegs()): an invoice
     * Books holds below zero is credit on account, money the client paid
     * beyond it, and counts with Customer Credits rather than netting
     * against what other invoices owe (6 November 2026).
     *
     * @return array{receivable: Money, credits: Money, billed: Money}
     */
    public function clientBalances(int $clientRef): array
    {
        $zero     = Money::ofMinor(0, $this->currency);
        $out      = ['receivable' => $zero, 'credits' => $zero, 'billed' => $zero];
        $accounts = new AccountRepository();
        $refs     = (new ClientAliasRepository())->refsFor($clientRef);
        $held     = $zero;

        $ar = $accounts->findBySystemKey(SystemAccounts::AR);
        if ($ar instanceof Account) {
            $byReference = $this->receivablesByReference((int) $ar->id, $refs);
            foreach ($this->receivableLegs($clientRef) as $reference => $leg) {
                $byReference[$reference] = ($byReference[$reference] ?? $zero)->plus($leg['amount']);
            }

            foreach ($byReference as $amount) {
                if ($amount->isNegative()) {
                    $held = $held->plus($amount->negate());
                } else {
                    $out['receivable'] = $out['receivable']->plus($amount);
                }
            }

            [$debit, $credit] = $this->clientSideSums((int) $ar->id, $refs, true);
            $out['billed'] = $debit->minus($credit);
        }

        $credits = $accounts->findBySystemKey(SystemAccounts::CUSTOMER_CREDITS);
        if ($credits instanceof Account) {
            [$debit, $credit] = $this->clientSideSums((int) $credits->id, $refs, false);
            $out['credits'] = $credit->minus($debit);
        }
        $out['credits'] = $out['credits']->plus($held);

        return $out;
    }

    /**
     * The receivable over the lines carrying any of the client refs, by
     * the reference of the posting behind each line's entry (a reversal
     * reads through the entry it reverses); lines no posting made fall
     * under ''.
     *
     * @param list<int> $refs
     * @return array<string, Money>
     */
    private function receivablesByReference(int $arId, array $refs): array
    {
        $refs = array_values(array_unique(array_map('intval', $refs)));
        if ($refs === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($refs), '%d'));
        $rows         = $this->db->get_results(
            $this->db->prepare(
                "SELECT COALESCE(p.reference, '') AS reference,
                        COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 LEFT JOIN %i p ON p.journal_id = COALESCE(e.reverses_id, e.id)
                 WHERE l.account_id = %d
                   AND l.client_ref IN ({$placeholders})
                 GROUP BY COALESCE(p.reference, '')",
                ...array_merge(
                    [JournalLineTable::tableName(), JournalEntryTable::tableName(), PostingTable::tableName(), $arId],
                    $refs
                )
            ),
            ARRAY_A
        ) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['reference']] = $this->money((string) $row['debit'])->minus($this->money((string) $row['credit']));
        }

        return $out;
    }

    /**
     * Every receivable leg posted under one reference that concerns
     * another, for one client: the credit notes' (creditLegs()) and the
     * carried balances' (carryLegs()). Keyed by reference: what to add
     * to that reference's receivable, and the entries behind it, each
     * with the source that posted it. A client's total never moves.
     *
     * @return array<string, array{amount: Money, entries: list<array{entry: JournalEntry, source: string}>}>
     */
    private function receivableLegs(int $clientId): array
    {
        if (isset($this->legs[$clientId])) {
            return $this->legs[$clientId];
        }

        $legs = $this->creditLegs($clientId);
        $this->carryLegs($clientId, $legs);

        return $this->legs[$clientId] = $legs;
    }

    /**
     * Where a carried balance moved a receivable (POSTING.md 3, Carried
     * balances). The invoice that carries an earlier one's balance
     * posts it as a credit to the receivable inside its own entry
     * (EntryMapper::carriedLabel() names the leg), so by reference the
     * carrying invoice reads short and the earlier one still owing.
     * The leg lowers the earlier invoice and lifts the carrying one by
     * what the live entry holds, read through the pairs the CRM gives
     * (BillingSource::carriedForClient()).
     *
     * @param array<string, array{amount: Money, entries: list<array{entry: JournalEntry, source: string}>}> $legs
     */
    private function carryLegs(int $clientId, array &$legs): void
    {
        $billing = Apps::provider(BillingSource::class);
        $ar      = (new AccountRepository())->findBySystemKey(SystemAccounts::AR);
        if (!$billing instanceof BillingSource || !$ar instanceof Account || $clientId <= 0) {
            return;
        }

        $postings = new PostingRepository();

        foreach ($billing->carriedForClient($clientId) as $pair) {
            $carrierId = $postings->sourceIdForReference(Posting::SOURCE_INVOICE, $pair['into']);
            $posting   = $carrierId === null ? null : $postings->latestPosted(Posting::SOURCE_INVOICE, $carrierId);
            $entry     = $posting instanceof Posting && !$posting->isVoid() ? JournalEntry::find((int) $posting->journal_id) : null;
            if (!$entry instanceof JournalEntry) {
                continue;
            }

            $label = EntryMapper::carriedLabel($pair['from'], $pair['into']);
            $moved = Money::ofMinor(0, $this->currency);
            foreach ($entry->lines() as $line) {
                if ((int) $line->account_id === (int) $ar->id && (string) $line->description === $label) {
                    $moved = $moved->plus($line->credit($this->currency))->minus($line->debit($this->currency));
                }
            }

            if (!$moved->isZero()) {
                $this->addLeg($legs, $pair['from'], $moved->negate(), $entry, Posting::SOURCE_INVOICE);
                $this->addLeg($legs, $pair['into'], $moved, null, Posting::SOURCE_INVOICE);
            }
        }
    }

    /**
     * Where a client's live credit notes move receivables (POSTING.md 3,
     * Partial payments). A credit's entry carries the credit's own
     * reference, but its receivable debit lifts the invoice an
     * overpayment credit was drawn from, and its receivable credit lowers
     * the invoice it was applied to. Keyed by reference: what to add to
     * that reference's receivable, and the credit entries behind it; the
     * credit's own reference takes the opposite, so a client's total
     * never moves. Read from each credit's live entry; empty without the
     * CRM's provider.
     *
     * @return array<string, array{amount: Money, entries: list<array{entry: JournalEntry, source: string}>}>
     */
    private function creditLegs(int $clientId): array
    {
        $billing = Apps::provider(BillingSource::class);
        $ar      = (new AccountRepository())->findBySystemKey(SystemAccounts::AR);
        if (!$billing instanceof BillingSource || !$ar instanceof Account || $clientId <= 0) {
            return [];
        }

        $postings = new PostingRepository();
        $legs     = [];

        foreach ($billing->creditsForClient($clientId) as $note) {
            $source  = $note->sourceKind === 'overpayment' ? $note->sourceInvoiceReference : null;
            $applied = $note->status === 'applied' ? $note->appliedInvoiceReference : null;
            if ($source === null && $applied === null) {
                continue;
            }

            $posting = $postings->latestPosted(Posting::SOURCE_CREDIT_NOTE, (int) $note->id);
            $entry   = $posting instanceof Posting && !$posting->isVoid() ? JournalEntry::find((int) $posting->journal_id) : null;
            if (!$entry instanceof JournalEntry) {
                continue;
            }

            $debit  = Money::ofMinor(0, $this->currency);
            $credit = Money::ofMinor(0, $this->currency);
            foreach ($entry->lines() as $line) {
                if ((int) $line->account_id === (int) $ar->id) {
                    $debit  = $debit->plus($line->debit($this->currency));
                    $credit = $credit->plus($line->credit($this->currency));
                }
            }

            if ($source !== null && !$debit->isZero()) {
                $this->addLeg($legs, $source, $debit, $entry, Posting::SOURCE_CREDIT_NOTE);
                $this->addLeg($legs, $note->reference, $debit->negate(), null, Posting::SOURCE_CREDIT_NOTE);
            }
            if ($applied !== null && !$credit->isZero()) {
                $this->addLeg($legs, $applied, $credit->negate(), $entry, Posting::SOURCE_CREDIT_NOTE);
                $this->addLeg($legs, $note->reference, $credit, null, Posting::SOURCE_CREDIT_NOTE);
            }
        }

        return $legs;
    }

    /** @param array<string, array{amount: Money, entries: list<array{entry: JournalEntry, source: string}>}> $legs */
    private function addLeg(array &$legs, string $reference, Money $amount, ?JournalEntry $entry, string $source): void
    {
        $legs[$reference] ??= ['amount' => Money::ofMinor(0, $this->currency), 'entries' => []];
        $legs[$reference]['amount'] = $legs[$reference]['amount']->plus($amount);
        if ($entry !== null) {
            $legs[$reference]['entries'][] = ['entry' => $entry, 'source' => $source];
        }
    }

    /**
     * Debit and credit sums of one account over the lines carrying any
     * of the client refs; with $invoicesOnly, over the entries behind
     * invoice postings and their reversals alone, which is what the
     * client was billed net of voids and edits.
     *
     * @param list<int> $refs
     * @return array{0: Money, 1: Money}
     */
    private function clientSideSums(int $accountId, array $refs, bool $invoicesOnly): array
    {
        $refs = array_values(array_unique(array_map('intval', $refs)));
        if ($refs === []) {
            return [Money::ofMinor(0, $this->currency), Money::ofMinor(0, $this->currency)];
        }

        $placeholders = implode(',', array_fill(0, count($refs), '%d'));
        $params       = array_merge([JournalLineTable::tableName(), JournalEntryTable::tableName(), $accountId], $refs);

        $row = $invoicesOnly
            ? $this->db->get_row(
                $this->db->prepare(
                    "SELECT COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                     FROM %i l
                     INNER JOIN %i e ON e.id = l.entry_id
                     WHERE l.account_id = %d
                       AND l.client_ref IN ({$placeholders})
                       AND COALESCE(e.reverses_id, e.id) IN (
                           SELECT p.journal_id FROM %i p WHERE p.source_type = %s AND p.journal_id IS NOT NULL
                       )",
                    ...array_merge($params, [PostingTable::tableName(), Posting::SOURCE_INVOICE])
                ),
                ARRAY_A
            )
            : $this->db->get_row(
                $this->db->prepare(
                    "SELECT COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                     FROM %i l
                     INNER JOIN %i e ON e.id = l.entry_id
                     WHERE l.account_id = %d
                       AND l.client_ref IN ({$placeholders})",
                    ...$params
                ),
                ARRAY_A
            );

        return [
            $this->money((string) ($row['debit'] ?? '0')),
            $this->money((string) ($row['credit'] ?? '0')),
        ];
    }

    // -- Sums: the journal as posted (modules/reports.md 5)

    /** The column that carries each dimension a movement may be split by; month is worked out from the entry's date. */
    private const DIMENSION_COLUMNS = [
        'client'   => 'l.client_ref',
        'job'      => 'l.job_ref',
        'item'     => 'l.item_ref',
        'vendor'   => 'l.vendor_id',
        'tax_part' => 'l.tax_component_id',
    ];

    /** A line's title as a movement splits by it: its description where it names no item, nothing where it names one. */
    public const TITLE_EXPRESSION = "CASE WHEN l.item_ref IS NULL THEN LOWER(TRIM(COALESCE(l.description, ''))) ELSE '' END";

    public function movement(string $from, string $to, array $by = [], array $where = []): array
    {
        return $this->toMovement($this->sumLines($from, $to, $by, $where, false), $by);
    }

    /**
     * movement() over the lines a cash view reads as they were posted
     * (modules/reports.md 5, rule 1): every line but the receivable
     * and payable lines that name a document, and but every line of a
     * document's own entry, of the entries its earlier revisions
     * posted and of the reversals of either, which the view reads
     * through what settled the document instead. One line reads on
     * another account than its own: the equity line of a vendor
     * credit from before the Books start date that settles a bill
     * reads on the credit's category (rule 8). With no $from it is
     * everything through $to.
     *
     * @param  list<string>         $by
     * @param  array<string, mixed> $where
     * @return list<array<string, mixed>>
     */
    public function movementOutsideDocuments(?string $from, string $to, array $by = [], array $where = []): array
    {
        return $this->toMovement($this->sumLines($from, $to, $by, $where, true), $by);
    }

    public function balances(string $asOf): array
    {
        $periods     = new PeriodService();
        [$yearStart] = $periods->fiscalYearBounds($periods->fiscalYearOf($asOf));
        $entries     = JournalEntryTable::tableName();

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT l.account_id, a.type,
                        COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit,
                        COALESCE(SUM(CASE WHEN e.entry_date >= %s THEN l.debit ELSE 0 END), 0) AS year_debit,
                        COALESCE(SUM(CASE WHEN e.entry_date >= %s THEN l.credit ELSE 0 END), 0) AS year_credit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 INNER JOIN %i a ON a.id = l.account_id
                 LEFT JOIN %i r ON r.id = e.reverses_id
                 WHERE e.entry_date <= %s
                   AND e.kind <> %s
                   AND (r.id IS NULL OR r.kind <> %s)
                 GROUP BY l.account_id, a.type",
                $yearStart,
                $yearStart,
                JournalLineTable::tableName(),
                $entries,
                AccountTable::tableName(),
                $entries,
                $asOf,
                JournalEntry::KIND_CLOSING,
                JournalEntry::KIND_CLOSING
            ),
            ARRAY_A
        );

        // A profit and loss account reads its own fiscal year, and
        // what every earlier year made goes to Retained Earnings,
        // whether a close posted it there or not.
        $out   = [];
        $prior = Money::ofMinor(0, $this->currency);
        foreach ($rows ?: [] as $row) {
            $total = $this->money((string) $row['debit'])->minus($this->money((string) $row['credit']));
            if (in_array((string) $row['type'], Account::PROFIT_AND_LOSS_TYPES, true)) {
                $year  = $this->money((string) $row['year_debit'])->minus($this->money((string) $row['year_credit']));
                $prior = $prior->plus($total->minus($year));
                $total = $year;
            }
            if (!$total->isZero()) {
                $out[(int) $row['account_id']] = $total;
            }
        }

        if (!$prior->isZero()) {
            $retained = (new AccountRepository())->findBySystemKey(SystemAccounts::RETAINED_EARNINGS);
            if ($retained instanceof Account) {
                $id       = (int) $retained->id;
                $out[$id] = ($out[$id] ?? Money::ofMinor(0, $this->currency))->plus($prior);
                if ($out[$id]->isZero()) {
                    unset($out[$id]);
                }
            }
        }

        return $out;
    }

    /**
     * The grouped sums behind movement(): debit and credit by account
     * and by each dimension asked, over the entries dated through $to
     * and from $from when one is given, the year-end closes left out
     * as JournalLineRepository::movementByAccount() leaves them. The
     * dimension list and every condition come from the constants and
     * the bound values here, never from a caller's text.
     *
     * @param  list<string>         $by
     * @param  array<string, mixed> $where
     * @return list<array<string, string>>
     */
    private function sumLines(?string $from, string $to, array $by, array $where, bool $outsideDocuments): array
    {
        $lines   = JournalLineTable::tableName();
        $entries = JournalEntryTable::tableName();
        $account = 'l.account_id';
        $joinSql = '';
        $joined  = [];
        $outside = '';
        $apart   = [];

        if ($outsideDocuments) {
            $accounts = new AccountRepository();
            $ids      = [];
            foreach ([SystemAccounts::AR, SystemAccounts::AP, SystemAccounts::OPENING_EQUITY] as $key) {
                $found     = $accounts->findBySystemKey($key);
                $ids[$key] = $found instanceof Account ? (int) $found->id : 0;
            }

            $outside = ' AND NOT (l.account_id IN (%d, %d) AND l.doc_id IS NOT NULL)
                      AND NOT EXISTS (
                          SELECT 1 FROM %i o
                          INNER JOIN %i p ON p.source_type = o.doc_type AND p.source_id = o.doc_id
                          WHERE o.entry_id = e.id AND p.journal_id = COALESCE(e.reverses_id, e.id)
                      )';
            $apart   = [$ids[SystemAccounts::AR], $ids[SystemAccounts::AP], $lines, PostingTable::tableName()];

            // A vendor credit from before the Books start date that
            // settles a bill reads on its own category, where its
            // entry holds Opening Balance Equity (modules/reports.md
            // 5, rule 8): the line joins the credit when its entry is
            // an opening credit's, or the reversal of one, and names
            // a bill on its payable line. One still available joins
            // nothing and reads as posted.
            $account = 'COALESCE(vc.account_id, l.account_id)';
            $joinSql = ' LEFT JOIN %i q ON q.journal_id = COALESCE(e.reverses_id, e.id)
                             AND q.source_type = %s AND LEFT(q.revision, %d) = %s
                             AND l.account_id = %d
                             AND EXISTS (
                                 SELECT 1 FROM %i b
                                 WHERE b.entry_id = e.id AND b.account_id = %d AND b.doc_type = %s AND b.doc_id IS NOT NULL
                             )
                         LEFT JOIN %i vc ON vc.id = q.source_id';
            $joined  = [
                PostingTable::tableName(),
                Posting::SOURCE_VENDOR_CREDIT,
                strlen(Posting::OPENING_PREFIX),
                Posting::OPENING_PREFIX,
                $ids[SystemAccounts::OPENING_EQUITY],
                $lines,
                $ids[SystemAccounts::AP],
                Posting::SOURCE_BILL,
                VendorCreditTable::tableName(),
            ];
        }

        $select = [$account . ' AS account_id'];
        $group  = [$account];

        foreach (array_values(array_intersect(Sums::BY, $by)) as $dimension) {
            $expression = match ($dimension) {
                'month' => 'LEFT(e.entry_date, 7)',
                'title' => self::TITLE_EXPRESSION,
                default => 'COALESCE(' . self::DIMENSION_COLUMNS[$dimension] . ', 0)',
            };
            $select[]   = $expression . ' AS d_' . $dimension;
            $group[]    = $expression;
        }

        $params = array_merge([$lines, $entries, AccountTable::tableName(), $entries], $joined, [$to, JournalEntry::KIND_CLOSING, JournalEntry::KIND_CLOSING]);
        $sql    = ' WHERE e.entry_date <= %s AND e.kind <> %s AND (r.id IS NULL OR r.kind <> %s)';

        if ($from !== null) {
            $sql     .= ' AND e.entry_date >= %s';
            $params[] = $from;
        }

        [$filterSql, $filterParams] = $this->lineFilters($where);
        $sql   .= $filterSql . $outside;
        $params = array_merge($params, $filterParams, $apart);

        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT ' . implode(', ', $select) . ', COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 INNER JOIN %i a ON a.id = l.account_id
                 LEFT JOIN %i r ON r.id = e.reverses_id' . $joinSql . $sql . '
                 GROUP BY ' . implode(', ', $group),
                ...$params
            ),
            ARRAY_A
        );

        return $rows ?: [];
    }

    /**
     * The conditions a caller's $where adds, as SQL on the aliases
     * sumLines() and lines() share (l, e, a) and the values to bind.
     * A client reads with the clients merged into it.
     *
     * @param  array<string, mixed> $where
     * @return array{0: string, 1: list<int|string>}
     */
    private function lineFilters(array $where): array
    {
        $sql    = '';
        $params = [];

        $accounts = array_values(array_filter(array_map('intval', (array) ($where['account'] ?? [])), static fn(int $id): bool => $id > 0));
        if ($accounts !== []) {
            $sql   .= ' AND l.account_id IN (' . implode(', ', array_fill(0, count($accounts), '%d')) . ')';
            $params = array_merge($params, $accounts);
        }

        $types = array_values(array_intersect(array_keys(Account::TYPE_LABELS), array_map('strval', (array) ($where['types'] ?? []))));
        if ($types !== []) {
            $sql   .= ' AND a.type IN (' . implode(', ', array_fill(0, count($types), '%s')) . ')';
            $params = array_merge($params, $types);
        }

        $client = (int) ($where['client'] ?? 0);
        if ($client > 0) {
            $refs   = array_values(array_unique(array_map('intval', (new ClientAliasRepository())->refsFor($client))));
            $sql   .= ' AND l.client_ref IN (' . implode(', ', array_fill(0, count($refs), '%d')) . ')';
            $params = array_merge($params, $refs);
        }

        foreach (['job' => 'l.job_ref', 'item' => 'l.item_ref', 'vendor' => 'l.vendor_id'] as $key => $column) {
            $id = (int) ($where[$key] ?? 0);
            if ($id > 0) {
                $sql     .= ' AND ' . $column . ' = %d';
                $params[] = $id;
            }
        }

        $kind = (string) ($where['kind'] ?? '');
        if (in_array($kind, JournalEntry::KINDS, true)) {
            $sql     .= ' AND e.kind = %s';
            $params[] = $kind;
        }

        return [$sql, $params];
    }

    /**
     * Raw grouped sums as movement rows: the account, each dimension
     * asked, and debits less credits as Money. A merged client's
     * lines join the client that survives it, which is why rows are
     * folded here and not left as the query grouped them.
     *
     * @param  list<array<string, string>> $rows
     * @param  list<string>                $by
     * @return list<array<string, mixed>>
     */
    private function toMovement(array $rows, array $by): array
    {
        $by       = array_values(array_intersect(Sums::BY, $by));
        $survivor = in_array('client', $by, true) ? (new ClientAliasRepository())->survivors() : [];
        $out      = [];

        foreach ($rows as $row) {
            $entry = ['account_id' => (int) $row['account_id']];
            foreach ($by as $dimension) {
                if (in_array($dimension, Sums::TEXT, true)) {
                    $entry[$dimension] = (string) ($row['d_' . $dimension] ?? '');
                    continue;
                }
                $value             = (int) ($row['d_' . $dimension] ?? 0);
                $entry[$dimension] = $dimension === 'client' ? ($survivor[$value] ?? $value) : $value;
            }

            $net = $this->money((string) $row['debit'])->minus($this->money((string) $row['credit']));
            $key = implode('|', $entry);

            if (isset($out[$key])) {
                $out[$key]['net'] = $out[$key]['net']->plus($net);
            } else {
                $out[$key] = $entry + ['net' => $net];
            }
        }

        return array_values(array_filter($out, static fn(array $row): bool => !$row['net']->isZero()));
    }

    // -- The ledger reports' readers (REPORTS.md 3.5, 3.6)

    /**
     * The General Ledger's lines: every line dated in the window, on
     * the accounts in the order given (the chart's), then by date and
     * entry, each with its entry and the document that posted it; a
     * reversal reads through the entry it reverses. count is how many
     * lines the window holds, lines the first $limit of them (all
     * with no limit), and opening each account's debits less credits
     * before the window, which a running balance starts from. The
     * year-end closes are lines here like any other: this is the
     * book, and the statements are what leave them out.
     *
     * @param  list<int>            $accountOrder every account id the report may list, in chart order
     * @param  array<string, mixed> $where        as movement() takes
     * @return array{count: int, lines: list<array<string, mixed>>, opening: array<int, Money>}
     */
    public function lines(string $from, string $to, array $accountOrder, array $where = [], ?int $limit = null): array
    {
        $accountOrder = array_values(array_unique(array_filter(array_map('intval', $accountOrder), static fn(int $id): bool => $id > 0)));
        if ($accountOrder === []) {
            return ['count' => 0, 'lines' => [], 'opening' => []];
        }

        $lines    = JournalLineTable::tableName();
        $entries  = JournalEntryTable::tableName();
        $accounts = AccountTable::tableName();

        [$filterSql, $filterParams] = $this->lineFilters($where);
        $in     = implode(', ', array_fill(0, count($accountOrder), '%d'));
        $window = ' WHERE e.entry_date BETWEEN %s AND %s AND l.account_id IN (' . $in . ')' . $filterSql;

        $count = (int) $this->db->get_var(
            $this->db->prepare(
                'SELECT COUNT(*) FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 INNER JOIN %i a ON a.id = l.account_id' . $window,
                ...array_merge([$lines, $entries, $accounts, $from, $to], $accountOrder, $filterParams)
            )
        );

        $tail   = ' ORDER BY FIELD(l.account_id, ' . $in . '), e.entry_date ASC, e.id ASC, l.sort_order ASC, l.id ASC';
        $params = array_merge([$lines, $entries, $accounts, PostingTable::tableName(), $from, $to], $accountOrder, $filterParams, $accountOrder);
        if ($limit !== null) {
            $tail    .= ' LIMIT %d';
            $params[] = max(1, $limit);
        }

        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT l.id, l.account_id, l.debit, l.credit, l.description, l.client_ref, l.job_ref, l.vendor_id,
                        e.id AS entry_id, e.reference, e.entry_date, e.original_date, e.kind, e.memo,
                        p.source_type, p.source_id, p.reference AS source_reference
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 INNER JOIN %i a ON a.id = l.account_id
                 LEFT JOIN %i p ON p.journal_id = COALESCE(e.reverses_id, e.id)' . $window . $tail,
                ...$params
            ),
            ARRAY_A
        ) ?: [];

        // The balance each account opens the window on, read under the
        // same filters so a filtered ledger still adds up.
        $before  = (new \DateTimeImmutable($from))->modify('-1 day')->format('Y-m-d');
        $opening = [];
        foreach ($this->db->get_results(
            $this->db->prepare(
                'SELECT l.account_id, COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 INNER JOIN %i a ON a.id = l.account_id
                 WHERE e.entry_date <= %s AND l.account_id IN (' . $in . ')' . $filterSql . '
                 GROUP BY l.account_id',
                ...array_merge([$lines, $entries, $accounts, $before], $accountOrder, $filterParams)
            ),
            ARRAY_A
        ) ?: [] as $row) {
            $net = $this->money((string) $row['debit'])->minus($this->money((string) $row['credit']));
            if (!$net->isZero()) {
                $opening[(int) $row['account_id']] = $net;
            }
        }

        return [
            'count'   => $count,
            'lines'   => array_map(fn(array $row): array => $this->ledgerLine($row), $rows),
            'opening' => $opening,
        ];
    }

    /**
     * The Journal's entries: every entry dated in the window, oldest
     * first, each with its lines, what posted it and the entry it
     * reverses or is reversed by. count is how many entries the
     * window holds and entries the first $limit of them.
     *
     * @param  array<string, mixed> $where 'kind'
     * @return array{count: int, entries: list<array<string, mixed>>}
     */
    public function entries(string $from, string $to, array $where = [], ?int $limit = null): array
    {
        $entries = JournalEntryTable::tableName();
        $kind    = (string) ($where['kind'] ?? '');
        $kindSql = '';
        $params  = [$from, $to];

        if (in_array($kind, JournalEntry::KINDS, true)) {
            $kindSql  = ' AND e.kind = %s';
            $params[] = $kind;
        }

        $count = (int) $this->db->get_var(
            $this->db->prepare(
                'SELECT COUNT(*) FROM %i e WHERE e.entry_date BETWEEN %s AND %s' . $kindSql,
                ...array_merge([$entries], $params)
            )
        );

        $tail = ' ORDER BY e.entry_date ASC, e.id ASC';
        $head = [$entries, PostingTable::tableName(), $entries, $entries];
        if ($limit !== null) {
            $tail    .= ' LIMIT %d';
            $params[] = max(1, $limit);
        }

        $heads = $this->db->get_results(
            $this->db->prepare(
                'SELECT e.id, e.reference, e.entry_date, e.original_date, e.kind, e.memo, e.reverses_id,
                        p.source_type, p.source_id, p.reference AS source_reference,
                        o.reference AS reverses_reference, v.reference AS reversed_by_reference, v.id AS reversed_by_id
                 FROM %i e
                 LEFT JOIN %i p ON p.journal_id = COALESCE(e.reverses_id, e.id)
                 LEFT JOIN %i o ON o.id = e.reverses_id
                 LEFT JOIN %i v ON v.reverses_id = e.id
                 WHERE e.entry_date BETWEEN %s AND %s' . $kindSql . $tail,
                ...array_merge($head, $params)
            ),
            ARRAY_A
        ) ?: [];

        if ($heads === []) {
            return ['count' => $count, 'entries' => []];
        }

        $ids     = array_map(static fn(array $row): int => (int) $row['id'], $heads);
        $byEntry = [];
        foreach ($this->db->get_results(
            $this->db->prepare(
                'SELECT l.entry_id, l.account_id, l.debit, l.credit, l.description
                 FROM %i l
                 WHERE l.entry_id IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ')
                 ORDER BY l.entry_id ASC, l.sort_order ASC, l.id ASC',
                ...array_merge([JournalLineTable::tableName()], $ids)
            ),
            ARRAY_A
        ) ?: [] as $line) {
            $byEntry[(int) $line['entry_id']][] = [
                'account_id'  => (int) $line['account_id'],
                'debit'       => $this->money((string) $line['debit']),
                'credit'      => $this->money((string) $line['credit']),
                'description' => (string) ($line['description'] ?? ''),
            ];
        }

        $out = [];
        foreach ($heads as $row) {
            $id    = (int) $row['id'];
            $out[] = [
                'entry_id'              => $id,
                'reference'             => (string) $row['reference'],
                'date'                  => (string) $row['entry_date'],
                'original_date'         => $row['original_date'] === null ? null : (string) $row['original_date'],
                'kind'                  => (string) $row['kind'],
                'memo'                  => (string) ($row['memo'] ?? ''),
                'source_type'           => (string) ($row['source_type'] ?? ''),
                'source_id'             => (int) ($row['source_id'] ?? 0),
                'source_reference'      => (string) ($row['source_reference'] ?? ''),
                'reverses_id'           => (int) ($row['reverses_id'] ?? 0),
                'reverses_reference'    => (string) ($row['reverses_reference'] ?? ''),
                'reversed_by_id'        => (int) ($row['reversed_by_id'] ?? 0),
                'reversed_by_reference' => (string) ($row['reversed_by_reference'] ?? ''),
                'lines'                 => $byEntry[$id] ?? [],
            ];
        }

        return ['count' => $count, 'entries' => $out];
    }

    /**
     * The clients, jobs and vendors the journal's lines name, which
     * is what a ledger report's filters offer: nobody is listed that
     * a filter could not find a line for.
     *
     * @return array{clients: list<int>, jobs: array<int, list<int>>, vendors: list<int>} jobs by the client each sits under, 0 for none
     */
    public function dimensionsUsed(): array
    {
        $lines   = JournalLineTable::tableName();
        $clients = $this->db->get_col($this->db->prepare('SELECT DISTINCT client_ref FROM %i WHERE client_ref IS NOT NULL', $lines)) ?: [];
        $vendors = $this->db->get_col($this->db->prepare('SELECT DISTINCT vendor_id FROM %i WHERE vendor_id IS NOT NULL', $lines)) ?: [];
        $pairs   = $this->db->get_results(
            $this->db->prepare('SELECT DISTINCT COALESCE(client_ref, 0) AS client_ref, job_ref FROM %i WHERE job_ref IS NOT NULL', $lines),
            ARRAY_A
        ) ?: [];

        $jobs = [];
        foreach ($pairs as $pair) {
            $jobs[(int) $pair['client_ref']][] = (int) $pair['job_ref'];
        }

        return [
            'clients' => array_map('intval', $clients),
            'jobs'    => $jobs,
            'vendors' => array_map('intval', $vendors),
        ];
    }

    /** @param array<string, mixed> $row */
    private function ledgerLine(array $row): array
    {
        return [
            'account_id'       => (int) $row['account_id'],
            'entry_id'         => (int) $row['entry_id'],
            'reference'        => (string) $row['reference'],
            'date'             => (string) $row['entry_date'],
            'original_date'    => $row['original_date'] === null ? null : (string) $row['original_date'],
            'kind'             => (string) $row['kind'],
            'memo'             => (string) ($row['memo'] ?? ''),
            'description'      => (string) ($row['description'] ?? ''),
            'debit'            => $this->money((string) $row['debit']),
            'credit'           => $this->money((string) $row['credit']),
            'client_ref'       => (int) ($row['client_ref'] ?? 0),
            'job_ref'          => (int) ($row['job_ref'] ?? 0),
            'vendor_id'        => (int) ($row['vendor_id'] ?? 0),
            'source_type'      => (string) ($row['source_type'] ?? ''),
            'source_id'        => (int) ($row['source_id'] ?? 0),
            'source_reference' => (string) ($row['source_reference'] ?? ''),
        ];
    }

    // -- Unapplied deposits

    /**
     * The deposits no live invoice uses (core GLOSSARY.md), as display
     * rows for the Accounting pill, the Customer Deposits list and a
     * deposit's Ledger panel. Read through the CRM's
     * BillingSource::unappliedDeposits() each time: the walk never reads
     * a deposit again when its invoice goes away, so nothing in the
     * postings says so. One client's when $clientId is given; none
     * without a billing source or before the chart is set up.
     *
     * @return list<array{id: int, reference: string, url: string, client: string, amount: string, reason: string}>
     */
    public function unappliedDeposits(?int $clientId = null): array
    {
        $source = Apps::provider(BillingSource::class);
        if (!$source instanceof BillingSource || !(new ChartService())->isReady()) {
            return [];
        }

        $party = Apps::provider(Party::class);
        $names = [];
        $rows  = [];

        foreach ($source->unappliedDeposits($clientId) as $item) {
            $deposit = $item['deposit'];
            $client  = (int) $deposit->clientId;

            if (!array_key_exists($client, $names)) {
                $snapshot       = $party instanceof Party ? $party->find($client) : null;
                $names[$client] = $snapshot !== null ? (string) $snapshot->displayName : '';
            }

            $rows[] = [
                'id'        => (int) $deposit->id,
                'reference' => (string) $deposit->reference,
                'url'       => admin_url('admin.php?page=tssg-invoice-edit&id=' . (int) $deposit->id),
                'client'    => $names[$client],
                // In Money, as every Books figure: the decimal strings the
                // snapshot hands over, never floats.
                'amount'    => FormatUtils::currency(Money::fromDecimal($deposit->total, $deposit->currency)->minus(Money::fromDecimal($deposit->writtenOff, $deposit->currency))->toDecimal(), $deposit->currency),
                'reason'    => self::unappliedReason($deposit->parentReference, $item['parent_state']),
            ];
        }

        return $rows;
    }

    /** Why a deposit is unapplied, in NAVIGATION.md 5's words. */
    private static function unappliedReason(?string $parent, ?string $state): string
    {
        if ($state === null || $parent === null || $parent === '') {
            return 'Not applied to an invoice';
        }

        return 'Applied to ' . $parent . match ($state) {
            'trashed'   => ', which is in the trash',
            'cancelled' => ', which was cancelled',
            default     => ', which was superseded',
        };
    }

    // -- Sales tax (modules/taxes.md 5)

    /**
     * The movement on one account over a window, both ends inclusive
     * and either end open, grouped by what posted the entry and by
     * the part a line names: what a filing period's figures are built
     * from. An entry's source is its posting row's, and a reversal no
     * posting row names reads through the entry it reverses, so the
     * two halves of an edited invoice both count as the invoice's;
     * '' is an entry a person typed. base_credit and base_debit are
     * the taxable amounts on each side.
     *
     * @return list<array{source: string, component_id: ?int, debit: Money, credit: Money, base_credit: Money, base_debit: Money}>
     */
    public function taxMovement(int $accountId, ?string $from = null, ?string $to = null): array
    {
        $postings = PostingTable::tableName();
        $params   = [$postings, $postings, JournalLineTable::tableName(), JournalEntryTable::tableName(), $accountId];
        $dates    = '';

        if ($from !== null) {
            $dates   .= ' AND e.entry_date >= %s';
            $params[] = $from;
        }
        if ($to !== null) {
            $dates   .= ' AND e.entry_date <= %s';
            $params[] = $to;
        }

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT COALESCE(
                            (SELECT MIN(p.source_type) FROM %i p WHERE p.journal_id = e.id),
                            (SELECT MIN(p.source_type) FROM %i p WHERE p.journal_id = e.reverses_id),
                            ''
                        ) AS source,
                        l.tax_component_id AS component_id,
                        COALESCE(SUM(l.debit), 0) AS debit,
                        COALESCE(SUM(l.credit), 0) AS credit,
                        COALESCE(SUM(CASE WHEN l.credit > 0 THEN l.tax_base ELSE 0 END), 0) AS base_credit,
                        COALESCE(SUM(CASE WHEN l.debit > 0 THEN l.tax_base ELSE 0 END), 0) AS base_debit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 WHERE l.account_id = %d" . $dates . "
                 GROUP BY source, l.tax_component_id",
                ...$params
            ),
            ARRAY_A
        );

        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[] = [
                'source'       => (string) $row['source'],
                'component_id' => $row['component_id'] === null ? null : (int) $row['component_id'],
                'debit'        => $this->money((string) $row['debit']),
                'credit'       => $this->money((string) $row['credit']),
                'base_credit'  => $this->money((string) $row['base_credit']),
                'base_debit'   => $this->money((string) $row['base_debit']),
            ];
        }

        return $out;
    }

    /**
     * The lines on one account over a window, both ends inclusive, in
     * the journal's order: what is behind a filing period's figures.
     * Each carries its entry, what posted it (through the entry it
     * reverses when no posting row names it, as taxMovement() reads),
     * the part it names, the taxable amount and the tax, a credit
     * being tax charged and a debit tax taken back. One more than the
     * limit is asked for and dropped, so the caller knows there is
     * more without a second count.
     *
     * @return array{lines: list<array{entry_id: int, date: string, entry_reference: string, source_type: string, source_id: int, reference: string, component_id: ?int, base: Money, tax: Money}>, more: bool}
     */
    public function taxLines(int $accountId, string $from, string $to, int $limit = 200): array
    {
        $postings = PostingTable::tableName();
        $limit    = max(1, $limit);

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT e.id AS entry_id, e.entry_date, e.reference AS entry_reference,
                        COALESCE(p.source_type, rp.source_type, '') AS source_type,
                        COALESCE(p.source_id, rp.source_id, 0) AS source_id,
                        COALESCE(p.reference, rp.reference, '') AS reference,
                        l.tax_component_id AS component_id,
                        l.debit, l.credit, COALESCE(l.tax_base, 0) AS tax_base
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 LEFT JOIN %i p ON p.id = (SELECT MIN(p1.id) FROM %i p1 WHERE p1.journal_id = e.id)
                 LEFT JOIN %i rp ON rp.id = (SELECT MIN(p2.id) FROM %i p2 WHERE p2.journal_id = e.reverses_id)
                 WHERE l.account_id = %d AND e.entry_date >= %s AND e.entry_date <= %s
                 ORDER BY e.entry_date ASC, e.id ASC, l.id ASC
                 LIMIT %d",
                JournalLineTable::tableName(),
                JournalEntryTable::tableName(),
                $postings,
                $postings,
                $postings,
                $postings,
                $accountId,
                $from,
                $to,
                $limit + 1
            ),
            ARRAY_A
        );

        $rows = $rows ?: [];
        $more = count($rows) > $limit;
        $out  = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            $debit  = $this->money((string) $row['debit']);
            $credit = $this->money((string) $row['credit']);
            $base   = $this->money((string) $row['tax_base']);
            $back   = $credit->isZero() && !$debit->isZero();

            $out[] = [
                'entry_id'        => (int) $row['entry_id'],
                'date'            => (string) $row['entry_date'],
                'entry_reference' => (string) $row['entry_reference'],
                'source_type'     => (string) $row['source_type'],
                'source_id'       => (int) $row['source_id'],
                'reference'       => (string) $row['reference'],
                'component_id'    => $row['component_id'] === null ? null : (int) $row['component_id'],
                'base'            => $back ? $base->negate() : $base,
                'tax'             => $credit->minus($debit),
            ];
        }

        return ['lines' => $out, 'more' => $more];
    }

    /**
     * Net sales over a window: the credit movement, less the debits,
     * of the income accounts of subtype sales, the contra accounts
     * (discounts, returns) among them, every year-end close left out.
     * The Profit and Loss's net sales, and a return's Total sales.
     */
    public function netSales(string $from, string $to): Money
    {
        $entries = JournalEntryTable::tableName();

        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 INNER JOIN %i a ON a.id = l.account_id
                 LEFT JOIN %i r ON r.id = e.reverses_id
                 WHERE e.entry_date BETWEEN %s AND %s
                   AND a.type = %s AND a.subtype = %s
                   AND e.kind <> %s
                   AND (r.id IS NULL OR r.kind <> %s)",
                JournalLineTable::tableName(),
                $entries,
                AccountTable::tableName(),
                $entries,
                $from,
                $to,
                Account::TYPE_INCOME,
                'sales',
                JournalEntry::KIND_CLOSING,
                JournalEntry::KIND_CLOSING
            ),
            ARRAY_A
        );

        return $this->money((string) ($row['credit'] ?? '0'))->minus($this->money((string) ($row['debit'] ?? '0')));
    }

    /**
     * The entries that stand with tax on an account and no part
     * behind it, the oldest first: what reads Not assigned on the
     * parent Sales Tax Payable. An entry that was reversed, and the
     * reversal itself, are left out, since the pair sums to nothing;
     * each row carries what posted it, so an invoice's is told from a
     * refund's and from a line a person typed.
     *
     * @return list<array{entry_id: int, entry_date: string, entry_reference: string, source_type: string, source_id: int, reference: string, credit: Money, debit: Money}>
     */
    public function unassignedTax(int $accountId, int $limit = 500): array
    {
        $entries = JournalEntryTable::tableName();

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT e.id AS entry_id, e.entry_date, e.reference AS entry_reference,
                        COALESCE(MIN(p.source_type), '') AS source_type,
                        COALESCE(MIN(p.source_id), 0) AS source_id,
                        COALESCE(MIN(p.reference), '') AS reference,
                        COALESCE(SUM(l.debit), 0) AS debit,
                        COALESCE(SUM(l.credit), 0) AS credit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 LEFT JOIN %i p ON p.journal_id = e.id
                 LEFT JOIN %i r ON r.reverses_id = e.id
                 WHERE l.account_id = %d
                   AND l.tax_component_id IS NULL
                   AND e.reverses_id IS NULL
                   AND r.id IS NULL
                 GROUP BY e.id, e.entry_date, e.reference
                 HAVING SUM(l.credit) <> SUM(l.debit)
                 ORDER BY e.entry_date ASC, e.id ASC
                 LIMIT %d",
                JournalLineTable::tableName(),
                $entries,
                PostingTable::tableName(),
                $entries,
                $accountId,
                max(1, $limit)
            ),
            ARRAY_A
        );

        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[] = [
                'entry_id'        => (int) $row['entry_id'],
                'entry_date'      => (string) $row['entry_date'],
                'entry_reference' => (string) $row['entry_reference'],
                'source_type'     => (string) $row['source_type'],
                'source_id'       => (int) $row['source_id'],
                'reference'       => (string) $row['reference'],
                'debit'           => $this->money((string) $row['debit']),
                'credit'          => $this->money((string) $row['credit']),
            ];
        }

        return $out;
    }

    // -- Formatting

    /** A Money as the house currency string, through its decimal form. */
    /**
     * What everyday spending cost over a range, for the cash outlook
     * (modules/month-end.md 5): the movement of the expense and cost
     * of sales accounts in the entries an expense or a confirmed
     * statement line posted, reversals and all, less the expenses that
     * repeat (a source and the copies made from it), which the outlook
     * counts on their own line. A bill, a mileage trip and an entry
     * typed by hand are no everyday spending.
     */
    public function spendingBetween(string $from, string $to): Money
    {
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 INNER JOIN %i a ON a.id = l.account_id
                 WHERE e.entry_date BETWEEN %s AND %s
                   AND a.type IN (%s, %s)
                   AND COALESCE(e.reverses_id, e.id) IN (
                       SELECT p.journal_id FROM %i p
                       WHERE p.journal_id IS NOT NULL
                         AND (p.source_type = %s
                              OR (p.source_type = %s AND p.source_id NOT IN (
                                  SELECT x.id FROM %i x WHERE x.is_recurring = 1 OR x.recurring_source_id IS NOT NULL
                              )))
                   )",
                JournalLineTable::tableName(),
                JournalEntryTable::tableName(),
                AccountTable::tableName(),
                $from,
                $to,
                Account::TYPE_EXPENSE,
                Account::TYPE_COST_OF_SALES,
                PostingTable::tableName(),
                Posting::SOURCE_BANK_LINE,
                Posting::SOURCE_EXPENSE,
                ExpenseTable::tableName()
            ),
            ARRAY_A
        );

        return $this->money((string) ($row['debit'] ?? '0'))->minus($this->money((string) ($row['credit'] ?? '0')));
    }

    public function format(Money $money): string
    {
        return FormatUtils::currency($money->toDecimal(), $money->currency());
    }

    private function money(string $decimal): Money
    {
        return Money::fromDecimal($decimal === '' ? '0' : $decimal, $this->currency);
    }
}
