<?php
// src/Ledger/PeriodService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the archived account and its opening balance and is thrown
// to code, caught by the dispatch envelope or logged; none is written into
// HTML.

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Model\Period;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\JournalEntryRepository;
use TSSG\Works\Af\Repository\JournalLineRepository;
use TSSG\Works\Af\Repository\PeriodRepository;
use TSSG\Works\Database\Transaction;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;

/**
 * Periods and the lock date (LEDGER.md 5, modules/ledger.md 5). A
 * period is a calendar month, materialised by ensure() the first time
 * an entry is posted into it, labelled with the fiscal year it falls
 * in: the calendar year the fiscal year ends in, so a July start makes
 * July 2026 part of 2027. One lock date, af_lock_date, moved only
 * through moveLockDate() and taken away only through removeLockDate(),
 * each logged with the old and new date; an entry on or before it is
 * refused or, for the engine's postings, moved to firstOpenDay() with
 * the intended date kept. closeYear() empties the
 * profit and loss accounts into Retained Earnings and moves the lock
 * date to the year end when it is earlier (decided 3 November 2026);
 * reopenYear() reverses the closing entry and leaves the lock where the
 * Admin put it. postOpeningBalances() writes the wizard's opening entry
 * and replaces an earlier one by reversal.
 */
final class PeriodService
{
    /** What an opening entry's main line on an account reads; a line that reads anything else is an uncleared item with its note. */
    public const OPENING_LINE = 'Opening balance';

    /** The account subtypes whose opening balance may be split into uncleared items: a bank or cash account, and a card. */
    public const UNCLEARED_SUBTYPES = ['bank', 'credit_card'];

    private PeriodRepository $periods;
    private JournalEntryRepository $entries;
    private JournalLineRepository $lines;
    private AccountRepository $accounts;

    public function __construct()
    {
        $this->periods  = new PeriodRepository();
        $this->entries  = new JournalEntryRepository();
        $this->lines    = new JournalLineRepository();
        $this->accounts = new AccountRepository();
    }

    // -- Periods

    /** The month a date falls in, materialised; locked at birth when it ends on or before the lock date. */
    public function ensure(string $date): Period
    {
        if (!JournalService::isDate($date)) {
            throw new LedgerException('The period date is not a valid date.');
        }

        $start    = substr($date, 0, 7) . '-01';
        $existing = $this->periods->findByStart($start);
        if ($existing instanceof Period) {
            return $existing;
        }

        $end  = (new \DateTimeImmutable($start))->modify('last day of this month')->format('Y-m-d');
        $lock = $this->lockDate();

        $period              = new Period();
        $period->starts_on   = $start;
        $period->ends_on     = $end;
        $period->fiscal_year = $this->fiscalYearOf($date);
        $period->locked_at   = $lock !== null && $end <= $lock ? current_time('mysql') : null;
        $period->locked_by   = null;

        if (!$period->save()) {
            throw new LedgerException('The period could not be written.');
        }

        return $period;
    }

    /** The month a fiscal year starts in, 1 to 12, January when unset. */
    public function fiscalYearStartMonth(): int
    {
        $month = Settings::int(SettingKeys::AF_FISCAL_YEAR_START, 1);

        return $month >= 1 && $month <= 12 ? $month : 1;
    }

    /** The fiscal year a date falls in: the calendar year that fiscal year ends in. */
    public function fiscalYearOf(string $date): int
    {
        $year  = (int) substr($date, 0, 4);
        $month = (int) substr($date, 5, 2);
        $start = $this->fiscalYearStartMonth();

        return $start === 1 || $month < $start ? $year : $year + 1;
    }

    /**
     * The first and last day of a fiscal year.
     *
     * @return array{0: string, 1: string}
     */
    public function fiscalYearBounds(int $fiscalYear): array
    {
        $start = $this->fiscalYearStartMonth();
        if ($start === 1) {
            return [sprintf('%04d-01-01', $fiscalYear), sprintf('%04d-12-31', $fiscalYear)];
        }

        $first = sprintf('%04d-%02d-01', $fiscalYear - 1, $start);
        $last  = (new \DateTimeImmutable($first))->modify('+1 year -1 day')->format('Y-m-d');

        return [$first, $last];
    }

    /** Whether a fiscal year's last day is behind today, which a close asks first. */
    public function hasEnded(int $fiscalYear): bool
    {
        return $this->fiscalYearBounds($fiscalYear)[1] < current_time('Y-m-d');
    }

    // -- The lock date

    public function lockDate(): ?string
    {
        $date = Settings::string(SettingKeys::AF_LOCK_DATE, '');

        return JournalService::isDate($date) ? $date : null;
    }

    /**
     * The one way the lock date moves; the reason, when the Periods tab
     * asks for one, rides the log row. The date is held between the day
     * before the Books start date, where the openings stand, and today:
     * until pass 5 of the security review any date was taken, so a date
     * ahead of today dated every posting after it and refused every
     * entry before it, and one long before the books wrote a period row
     * for a month they never held (R1 S5).
     */
    public function moveLockDate(string $date, int $actorId, ?string $reason = null): void
    {
        if (!JournalService::isDate($date)) {
            throw new LedgerException('The lock date is not a valid date.');
        }

        $today = current_time('Y-m-d');
        if ($date > $today) {
            throw new LedgerException('The lock date cannot be later than today, ' . FormatUtils::date($today) . '.');
        }

        $start = Settings::string(SettingKeys::AF_BOOKS_START_DATE, '');
        if (JournalService::isDate($start)) {
            $floor = (new \DateTimeImmutable($start))->modify('-1 day')->format('Y-m-d');
            if ($date < $floor) {
                throw new LedgerException('The lock date cannot be before ' . FormatUtils::date($floor) . ', the day before the Books start date.');
            }
        }

        $old = $this->lockDate();
        if ($old === $date) {
            return;
        }

        Settings::set(SettingKeys::AF_LOCK_DATE, $date);
        $this->periods->applyLockDate($date, $actorId);

        $reason = $reason === null ? '' : trim($reason);

        LedgerActivityLog::recordFor(
            $this->ensure($date),
            LedgerActivityLog::ACTION_LOCK_MOVED,
            'Lock date moved from ' . ($old ?? 'none') . ' to ' . $date . ($reason === '' ? '' : ': ' . $reason),
            ['old' => $old, 'new' => $date, 'reason' => $reason],
            $actorId
        );
    }

    /**
     * Take the lock away: af_lock_date empties, every month reopens,
     * and the move is logged against the month of the old date with
     * the reason. A closed year keeps its closing entry, but with no
     * lock nothing stops an entry posting into it, which the Periods
     * tab says before the Admin confirms.
     */
    public function removeLockDate(int $actorId, ?string $reason = null): void
    {
        $old = $this->lockDate();
        if ($old === null) {
            return;
        }

        Settings::set(SettingKeys::AF_LOCK_DATE, '');
        $this->periods->applyLockDate(null, $actorId);

        $reason = $reason === null ? '' : trim($reason);

        LedgerActivityLog::recordFor(
            $this->ensure($old),
            LedgerActivityLog::ACTION_LOCK_MOVED,
            'Lock date removed (was ' . $old . ')' . ($reason === '' ? '' : ': ' . $reason),
            ['old' => $old, 'new' => null, 'reason' => $reason],
            $actorId
        );
    }

    /**
     * Lock a month from its checklist (modules/month-end.md 5): the
     * lock date moves to the month's last day through moveLockDate(),
     * with the reason written here from the checklist as it stands,
     * so the log names what was open when the month was locked and
     * never a sentence the browser sent. Refused for a month already
     * locked.
     */
    public function lockMonth(MonthEnd\MonthEnd $month, int $actorId): void
    {
        if ($month->locked) {
            throw new LedgerException($month->label . ' is already locked.');
        }

        $open   = array_column(MonthEnd\Checklist::open($month), 'label');
        $reason = $open === []
            ? 'Locked from the month-end checklist with nothing open'
            : 'Locked from the month-end checklist with ' . count($open) . (count($open) === 1 ? ' item' : ' items') . ' open: ' . implode(', ', $open);

        $this->moveLockDate($month->to, $actorId, $reason);
    }

    /** @return list<int> the fiscal years with a standing closing entry, oldest first */
    public function closedYears(): array
    {
        $closed = [];
        foreach ($this->periods->fiscalYears() as $year) {
            if ($this->closingEntry($year) instanceof JournalEntry) {
                $closed[] = $year;
            }
        }
        sort($closed);

        return $closed;
    }

    /**
     * Why a Books document may not carry a date, or null when it may
     * (modules/expenses.md, Dates): the manual entry's rules, on or
     * after the Books start date, after the lock date and no later
     * than the end of the next fiscal year, in the sentences the
     * journal editor shows. A date after today is the editor's to
     * confirm, not a refusal.
     *
     * A bill passes $mayPrecedeStart (modules/setup.md 5, Bills from
     * before the start date): what was still owed when the books
     * began is entered as a bill with its real date and posts an
     * opening entry on the day before the start date, so for such a
     * date the lock is asked about that day and nothing else is. A
     * credit the move holds with its vendor passes it too, and names
     * itself in $what for the sentence.
     */
    public function documentDateRefusal(string $date, bool $mayPrecedeStart = false, string $what = 'Bills'): ?string
    {
        if (!JournalService::isDate($date)) {
            return 'Enter the date as a calendar date.';
        }

        $start = $this->booksStartDate();
        if ($start !== null && $date < $start) {
            if (!$mayPrecedeStart) {
                return 'The date is before the Books start date, ' . FormatUtils::date($start) . '. What came before it belongs in the opening balances.';
            }

            $opening = $this->dayBeforeStart();
            $lock    = $this->lockDate();

            return $lock !== null && $opening !== null && $opening <= $lock
                ? $what . " from before Books started can't be added while " . FormatUtils::date($opening) . ' is locked. Move the lock date first.'
                : null;
        }

        $lock = $this->lockDate();
        if ($lock !== null && $date <= $lock) {
            return 'The date is on or before the lock date, ' . FormatUtils::date($lock) . '. Date it in the open period, or move the lock date.';
        }

        $latest = $this->latestEntryDate();
        if ($date > $latest) {
            return 'The date is after ' . FormatUtils::date($latest) . ', the end of next fiscal year. Check the year.';
        }

        return null;
    }

    /** The day after the lock date; with no lock, the Books start date, else today. */
    public function firstOpenDay(): string
    {
        $lock = $this->lockDate();
        if ($lock !== null) {
            return (new \DateTimeImmutable($lock))->modify('+1 day')->format('Y-m-d');
        }

        return $this->booksStartDate() ?? current_time('Y-m-d');
    }

    /** The Books start date (af_books_start_date), or null while setup has not set one. */
    public function booksStartDate(): ?string
    {
        $start = Settings::string(SettingKeys::AF_BOOKS_START_DATE, '');

        return JournalService::isDate($start) ? $start : null;
    }

    /**
     * The day a row about a range is logged on, whose month ensure()
     * makes: the day the range ends, no later than today and no earlier
     * than the Books start date, so a request names no month the books
     * do not hold. Periods are never deleted, and until pass 5 of the
     * security review an accountant package or a handoff note for June
     * 1990 left a period for it.
     */
    public function logDayFor(string $to): string
    {
        $day   = min($to, current_time('Y-m-d'));
        $start = $this->booksStartDate();

        return $start !== null && $day < $start ? $start : $day;
    }

    /**
     * The day before the Books start date, which every opening entry
     * is dated: the opening balances, an invoice's, a bill's and a
     * credit's (POSTING.md 6). Null while no start date is set.
     */
    public function dayBeforeStart(): ?string
    {
        $start = $this->booksStartDate();

        return $start === null ? null : (new \DateTimeImmutable($start))->modify('-1 day')->format('Y-m-d');
    }

    /**
     * The last day a person may date an entry or a reversal: the end
     * of the fiscal year after the current one. Anything later is a
     * mistyped year (2062 for 2026) far more often than an accrual
     * (modules/ledger.md 5).
     */
    public function latestEntryDate(): string
    {
        [, $last] = $this->fiscalYearBounds($this->fiscalYearOf(current_time('Y-m-d')) + 1);

        return $last;
    }

    // -- The year-end close

    /**
     * One closing entry dated the fiscal year's last day: every income,
     * cost of sales and expense account's net over the year moved to
     * Retained Earnings (LEDGER.md 5.3). Refused for a year already
     * closed or whose last day is locked. Moves the lock date to the
     * year end when it is earlier, so the closed figures stand.
     */
    public function closeYear(int $fiscalYear, int $actorId): JournalEntry
    {
        return $this->holdingYears(fn (): JournalEntry => $this->closeYearHeld($fiscalYear, $actorId));
    }

    /** closeYear(), under the years' lock (holdingYears()). */
    private function closeYearHeld(int $fiscalYear, int $actorId): JournalEntry
    {
        [$start, $end] = $this->fiscalYearBounds($fiscalYear);

        if ($this->closingEntry($fiscalYear) instanceof JournalEntry) {
            throw new LedgerException('The fiscal year is already closed.');
        }

        // A year is closed once it has ended. Until pass 5 of the
        // security review the current year, or one the CRM dated years
        // ahead, could be closed: the closing entry was dated ahead and
        // the lock date followed it there (R1 L1).
        if (!$this->hasEnded($fiscalYear)) {
            throw new LedgerException('Fiscal year ' . $fiscalYear . ' ends on ' . FormatUtils::date($end) . '. A year is closed once it has ended.');
        }

        $lock = $this->lockDate();
        if ($lock !== null && $end <= $lock) {
            Log::debug('[af] refused: closing FY' . $fiscalYear . ' whose last day ' . $end . ' is on or before the lock date ' . $lock);
            throw new LedgerException('The fiscal year is locked; move the lock date first.');
        }

        $chart    = new ChartService();
        $retained = $chart->systemAccount(SystemAccounts::RETAINED_EARNINGS);
        $currency = Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD');
        $balances = $this->lines->balancesByAccount($start, $end, Account::PROFIT_AND_LOSS_TYPES);

        $draft = new EntryDraft(
            kind:      JournalEntry::KIND_CLOSING,
            entryDate: $end,
            currency:  $currency,
            memo:      'Year-end close, fiscal year ' . $fiscalYear,
            createdBy: $actorId,
        );

        $toRetained = Money::ofMinor(0, $currency);
        foreach ($balances as $accountId => $sums) {
            $net = Money::fromDecimal($sums['debit'], $currency)->minus(Money::fromDecimal($sums['credit'], $currency));
            if ($net->isZero()) {
                continue;
            }
            // A debit balance (an expense) is credited away; a credit
            // balance (income) is debited away; Retained Earnings takes
            // the other side of each, netted into one line.
            if ($net->isNegative()) {
                $draft->add(LineDraft::debit((int) $accountId, $net->negate(), 'Year-end close'));
            } else {
                $draft->add(LineDraft::credit((int) $accountId, $net, 'Year-end close'));
            }
            $toRetained = $toRetained->plus($net);
        }

        if ($draft->lines === []) {
            throw new LedgerException('The fiscal year has no profit and loss lines to close.');
        }

        if ($toRetained->isNegative()) {
            $draft->add(LineDraft::credit((int) $retained->id, $toRetained->negate(), 'Year-end close'));
        } elseif (!$toRetained->isZero()) {
            $draft->add(LineDraft::debit((int) $retained->id, $toRetained, 'Year-end close'));
        }

        return Transaction::run(function () use ($draft, $fiscalYear, $end, $lock, $actorId): JournalEntry {
            $entry = (new JournalService($this))->post($draft);

            $this->periods->setClosingEntry($fiscalYear, (int) $entry->id);

            LedgerActivityLog::recordFor(
                $entry,
                LedgerActivityLog::ACTION_CLOSING_POSTED,
                'Closed fiscal year ' . $fiscalYear,
                ['fiscal_year' => $fiscalYear],
                $actorId
            );

            if ($lock === null || $lock < $end) {
                $this->moveLockDate($end, $actorId);
            }

            return $entry;
        });
    }

    /**
     * Reverse the closing entry and clear the year's periods; the lock
     * date stays where the Admin put it. The reversal carries the
     * closing entry's date, the year's last day, so the year's figures
     * come back into the year; since a close moves the lock date to
     * that day, a reopen is refused until the Admin moves the lock
     * date before it, which keeps the one rule that nothing posts on
     * or before the lock date (a reversal moved to the first open day
     * would carry the year's profit into the next year instead).
     */
    public function reopenYear(int $fiscalYear, int $actorId): JournalEntry
    {
        return $this->holdingYears(fn (): JournalEntry => $this->reopenYearHeld($fiscalYear, $actorId));
    }

    /**
     * Runs a close or a reopen under one lock, so two presses are
     * decided one after the other on what the first wrote. Until pass 5
     * of the security review both read the year open, or closed, before
     * either wrote (R1 S7).
     */
    private function holdingYears(callable $work): JournalEntry
    {
        if (!Lock::acquire('af_fiscal_year_close', 120, 30)) {
            throw new LedgerException('A year is being closed or reopened in another window. Wait a moment, then reload this page.');
        }

        try {
            return $work();
        } finally {
            Lock::release('af_fiscal_year_close');
        }
    }

    /** reopenYear(), under the years' lock. */
    private function reopenYearHeld(int $fiscalYear, int $actorId): JournalEntry
    {
        $closing = $this->closingEntry($fiscalYear);
        if (!$closing instanceof JournalEntry) {
            throw new LedgerException('The fiscal year is not closed.');
        }

        $lock = $this->lockDate();
        if ($lock !== null && (string) $closing->entry_date <= $lock) {
            Log::debug('[af] refused: reopening FY' . $fiscalYear . ' whose closing entry is dated ' . $closing->entry_date . ', on or before the lock date ' . $lock);
            throw new LedgerException('The fiscal year is locked; move the lock date before its last day first.');
        }

        return Transaction::run(function () use ($closing, $fiscalYear, $actorId): JournalEntry {
            $reversal = (new JournalService($this))->reverse(
                $closing,
                'Reopened fiscal year ' . $fiscalYear,
                $actorId,
                ['fiscal_year' => $fiscalYear]
            );

            $this->periods->setClosingEntry($fiscalYear, null);

            LedgerActivityLog::recordFor(
                $reversal,
                LedgerActivityLog::ACTION_YEAR_REOPENED,
                'Reopened fiscal year ' . $fiscalYear,
                ['fiscal_year' => $fiscalYear],
                $actorId
            );

            return $reversal;
        });
    }

    /** The closing entry of a fiscal year that still stands, or null. */
    public function closingEntry(int $fiscalYear): ?JournalEntry
    {
        foreach ($this->periods->findByFiscalYear($fiscalYear) as $period) {
            if (!$period->isClosed()) {
                continue;
            }
            $entry = $this->entries->find((int) $period->closing_entry_id);
            if ($entry instanceof JournalEntry && !$entry->isReversed()) {
                return $entry;
            }
        }

        return null;
    }

    /** What a closing entry moved to Retained Earnings: that line's credit less its debit, positive for a profit. */
    public function closingMoved(JournalEntry $closing): Money
    {
        $currency = (string) $closing->currency;
        $retained = (new ChartService())->systemAccount(SystemAccounts::RETAINED_EARNINGS);
        $moved    = Money::ofMinor(0, $currency);

        foreach ($closing->lines() as $line) {
            if ((int) $line->account_id === (int) $retained->id) {
                $moved = $moved->plus($line->credit($currency))->minus($line->debit($currency));
            }
        }

        return $moved;
    }

    // -- Opening balances

    /**
     * The opening entry, dated the day before the Books start date:
     * each balance sheet account's balance against Opening Balance
     * Equity (LEDGER.md 5.4). A positive Money is a debit balance, a
     * negative one a credit balance. An earlier opening entry from the
     * grid is reversed first; the walk's opening receivables are not
     * touched, since a posting row stands behind each of them. An
     * archived account keeps the figure the standing entry gives it
     * (carryArchived()).
     *
     * A bank, cash or card account's balance may be split
     * (modules/setup.md 5): each check or deposit that had not
     * cleared on that day is a line of its own on the account, a
     * check a credit and a deposit a debit with its note as the
     * description, and the account's main line carries the rest, so
     * the account still opens at the figure given. A reconciliation
     * then finds each under In Books, not at the bank, to match when
     * its line arrives or to carry forward (modules/banking.md 5).
     *
     * @param array<int, Money>                                   $balances  account id => balance
     * @param array<int, list<array{note: string, amount: Money}>> $uncleared account id => its uncleared items, money out negative
     */
    public function postOpeningBalances(array $balances, int $actorId, array $uncleared = []): JournalEntry
    {
        $start = Settings::string(SettingKeys::AF_BOOKS_START_DATE, '');
        if (!JournalService::isDate($start)) {
            throw new LedgerException('Finish Books setup first: opening balances are dated the day before the Books start date.');
        }

        $chart    = new ChartService();
        $equity   = $chart->systemAccount(SystemAccounts::OPENING_EQUITY);
        $currency = Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD');
        $date     = (new \DateTimeImmutable($start))->modify('-1 day')->format('Y-m-d');
        $balances = $this->carryArchived($balances, $currency);

        $draft = new EntryDraft(
            kind:      JournalEntry::KIND_OPENING,
            entryDate: $date,
            currency:  $currency,
            memo:      'Opening balances',
            createdBy: $actorId,
            movable:   true,
        );

        // An account whose figure is zero may still carry uncleared
        // items that cancel: a check and the cash that covers it.
        foreach (array_keys($uncleared) as $accountId) {
            $balances[$accountId] ??= Money::ofMinor(0, $currency);
        }

        $net = Money::ofMinor(0, $currency);
        foreach ($balances as $accountId => $balance) {
            if (!$balance instanceof Money || ($balance->isZero() && empty($uncleared[(int) $accountId]))) {
                continue;
            }
            $account = $this->accounts->find((int) $accountId);
            if (!$account instanceof Account || $account->isDraft()) {
                throw new LedgerException('An opening balance names an account that does not exist.');
            }
            if ($account->isProfitAndLoss()) {
                Log::debug('[af] refused: an opening balance on the profit and loss account ' . (int) $account->id);
                throw new LedgerException('Opening balances are for balance sheet accounts only.');
            }
            // The uncleared items first, each its own line; the main
            // line then carries what is left of the figure given.
            $rest = $balance;
            foreach ($uncleared[(int) $accountId] ?? [] as $item) {
                if (!in_array((string) $account->subtype, self::UNCLEARED_SUBTYPES, true)) {
                    Log::debug('[af] refused: an uncleared item on account ' . (int) $account->id . ', which is no bank, cash or card account');
                    throw new LedgerException('Only a bank, cash or card account takes checks and deposits that had not cleared.');
                }

                $amount = $item['amount'];
                if (!$amount instanceof Money || $amount->isZero()) {
                    continue;
                }
                $draft->add($amount->isNegative()
                    ? LineDraft::credit((int) $account->id, $amount->negate(), $item['note'])
                    : LineDraft::debit((int) $account->id, $amount, $item['note']));
                $rest = $rest->minus($amount);
            }

            if ($rest->isNegative()) {
                $draft->add(LineDraft::credit((int) $account->id, $rest->negate(), self::OPENING_LINE));
            } elseif (!$rest->isZero()) {
                $draft->add(LineDraft::debit((int) $account->id, $rest, self::OPENING_LINE));
            }
            $net = $net->plus($balance);
        }

        if ($draft->lines === []) {
            throw new LedgerException('There are no opening balances to post.');
        }

        if ($net->isNegative()) {
            $draft->add(LineDraft::debit((int) $equity->id, $net->negate(), self::OPENING_LINE));
        } elseif (!$net->isZero()) {
            $draft->add(LineDraft::credit((int) $equity->id, $net, self::OPENING_LINE));
        }

        return Transaction::run(function () use ($draft, $actorId): JournalEntry {
            $journal  = new JournalService($this);
            $standing = $this->entries->findStandingOpening();
            if ($standing instanceof JournalEntry) {
                $journal->reverse($standing, 'Replaced by new opening balances', $actorId);
            }

            $entry = $journal->post($draft);

            LedgerActivityLog::recordFor(
                $entry,
                LedgerActivityLog::ACTION_OPENING_POSTED,
                'Opening balances posted',
                [],
                $actorId
            );

            return $entry;
        });
    }

    /**
     * An archived account keeps its opening balance (modules/ledger.md,
     * Opening balances): the figure the standing opening entry gives it
     * goes into the new entry whether the grid sent it or not, so an
     * account emptied after the start date can be archived without the
     * start date's balance sheet changing. A different figure is refused,
     * and so is a figure for an archived account the standing entry does
     * not name; restoring the account makes its row editable again.
     *
     * @param array<int, Money> $balances account id => balance, a debit positive
     * @return array<int, Money>
     */
    private function carryArchived(array $balances, string $currency): array
    {
        $held     = [];
        $standing = $this->entries->findStandingOpening();
        if ($standing instanceof JournalEntry) {
            foreach ($standing->lines() as $line) {
                $id        = (int) $line->account_id;
                $held[$id] = ($held[$id] ?? Money::ofMinor(0, $currency))
                    ->plus($line->debit($currency)->minus($line->credit($currency)));
            }
        }

        $ids = array_values(array_unique(array_merge(array_keys($balances), array_keys($held))));
        foreach ($this->accounts->findByIds($ids) as $account) {
            if (!$account instanceof Account || !$account->isArchived()) {
                continue;
            }

            $id    = (int) $account->id;
            $given = $balances[$id] ?? null;
            $kept  = $held[$id] ?? null;

            if ($kept === null || $kept->isZero()) {
                if ($given instanceof Money && !$given->isZero()) {
                    throw new LedgerException($account->name . ' is archived. Restore it to give it an opening balance.');
                }
                continue;
            }

            if ($given instanceof Money && !$given->isZero() && $given->compare($kept) !== 0) {
                $onNormalSide = $account->hasDebitBalance() !== $account->isContra() ? $kept : $kept->negate();
                throw new LedgerException(
                    $account->name . ' is archived, so its opening balance stays '
                    . (new LedgerQuery())->format($onNormalSide) . '. Restore it to change the balance.'
                );
            }

            $balances[$id] = $kept;
        }

        return $balances;
    }
}
