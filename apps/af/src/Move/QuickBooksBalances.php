<?php
// src/Move/QuickBooksBalances.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Move;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the day or the count that holds the balances and is
// thrown to code, caught by the dispatch envelope; none is written
// into HTML.

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\OpeningRows;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\AccountMapping;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\JournalEntryRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Af\Setup\SetupService;
use TSSG\Works\ImportExport\Move\AbstractMoveCard;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\ImportExport\Move\Question;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The Opening balances card of the move from QuickBooks
 * (modules/setup.md 5): the trial balance as of the day before the
 * Books start date, read whole through the chart's mappings and
 * proposed as the opening balances.
 *
 * It is no list and brings nothing in by itself. Check reads the file
 * and draws what it would post: each balance sheet account's balance
 * on the account its QuickBooks account stands for; income and
 * expense balances summed into one Retained Earnings line, so the
 * Books year starts from zero; Accounts Receivable and Accounts
 * Payable left out, since they come in with the invoices, the bills
 * and the credits themselves, and shown as the two figures to tie
 * (OpeningTieOut). QuickBooks' own Opening Balance Equity is left
 * out too: Books works that side out. An account with a balance that
 * nothing stands for stops it, by name, and so does a file that is
 * as of another day, or one whose debits and credits do not agree
 * (TrialBalanceFile::fault()), since the side Books works out would
 * hide the difference.
 *
 * Use these balances is the panel's own action
 * (MoveBooksHandler::useBalances()): before Finish the figures go
 * into the wizard's kept balances, and after it they post through
 * PeriodService::postOpeningBalances(), which replaces a standing
 * entry by reversal. It proposes no uncleared items; the ones a
 * person typed for an account are kept.
 *
 * The checklist's row ticks once the balances are posted and both
 * figures tie. Where the only gap left is invoices or bills Works
 * held that QuickBooks never had, the tie-out offers These are Works'
 * own (acknowledge()): the person's OK is kept beside the figures in
 * af_move_balances, a side at a time, with the day, who gave it and
 * the gap it covers, and the row ticks. A gap that moves later opens
 * the row again, and its note says why (the owner's answer of 19
 * November 2026, modules/setup.md 5, Opening balances).
 */
final class QuickBooksBalances extends AbstractMoveCard
{
    public const LIST = 'balances';

    public const PANEL = 'admin.modules.move.books-move-balances';
    public const TIE   = 'admin.modules.move.partials.move-balances-tie';

    // -- The card

    public static function source(): string
    {
        return Move::QUICKBOOKS;
    }

    public static function listKey(): string
    {
        return self::LIST;
    }

    public static function label(): string
    {
        return 'Opening balances';
    }

    public static function order(): int
    {
        return 70;
    }

    public static function walksRows(): bool
    {
        return false;
    }

    public static function whatToExport(): string
    {
        return 'In QuickBooks Online: Reports, Trial Balance, with the period ending on the day before your Books start date, then Export to Excel. '
            . 'In QuickBooks Desktop: Reports, Accountant & Taxes, Trial Balance, as of that day, then Excel.';
    }

    public static function guide(): string
    {
        return 'reads the trial balance as of the day before the Books start date, through what the Chart of accounts section kept, and proposes the opening balances: each balance sheet account on the Books account it stands for, and the income and expense balances summed into one Retained Earnings line. '
            . 'Accounts Receivable and Accounts Payable are left out of the grid, because they come in with the unpaid invoices, bills and credits themselves; the section sets the file\'s two figures beside the books and names what explains a difference: a credit left out, or a row the move does not read. '
            . 'Where neither explains it, the section names what Books counts on that day that the move did not import, the invoices and the bills Works held already by reference with their total and any credit held, and says whether they are the whole of what is not explained; naming them ties nothing, since one that QuickBooks held as well is in Works twice. '
            . 'The day is read from the report\'s own title line, "As of December 31, 2025", or from the date QuickBooks Desktop prints over its Debit and Credit columns; the day the report was run is never taken for it, and a file that names no day is refused. '
            . 'A file as of another day is refused with both dates, and an account with a balance that is not set against the chart stops it by name. '
            . 'A file whose debits and credits do not come to the same figure is refused with both totals and the difference, before anything is proposed, and so is one with an amount that cannot be read: a trial balance from QuickBooks always balances, so the report is exported again. '
            . 'It has no Import: Use these balances keeps the figures for Finish while Books is being set up, and afterwards posts them as the opening entry, replacing one that stands by reversal only when the person says so. It adds no checks or deposits that had not cleared; those are typed on the grid from QuickBooks\' reconciliation report. '
            . 'The checklist\'s row for it ticks once the balances are posted and both figures tie. '
            . 'Where the only gap left is invoices or bills Works held from before the start date that QuickBooks never had, the section offers a button, These are Works\' own: a Works Admin\'s press keeps that OK with the day, who gave it and the amount, and the row ticks. If the gap changes later, the row opens again and says so under it, and the button is offered again where the new gap is still only such documents.';
    }

    /** The chart is all it needs: the wizard opens it inside its Balances step before Books is finished. */
    public static function blocked(): ?string
    {
        return (new ChartService())->isReady() ? null : 'Create the chart of accounts first.';
    }

    public static function unblock(): array
    {
        return ['label' => 'Set up Books', 'url' => BooksSetup::wizardUrl('chart')];
    }

    public static function panel(): string
    {
        return self::PANEL;
    }

    /** Where the card stands, from what Use these balances kept. */
    public static function standing(): string
    {
        $used = self::used();
        if ($used === []) {
            return '';
        }

        $on = FormatUtils::date(substr((string) ($used['used_at'] ?? ''), 0, 10));

        return !BooksSetup::isLive()
            ? 'Kept for Books setup, ' . $on
            : (self::standingEntry() instanceof JournalEntry ? 'Posted, ' . $on : '');
    }

    /** On a later visit: the two figures beside the books as they stand that day. */
    public static function standingView(): string
    {
        return self::used() !== [] && BooksSetup::isLive() ? self::TIE : '';
    }

    /** The tie-out drawn here is of the figures in use, so it may offer These are Works' own. */
    public static function standingData(): array
    {
        return ['tie' => self::tieOut(), 'own' => true];
    }

    public static function checklist(): array
    {
        $tie = self::tieOut();

        return [
            'balances' => [
                'label'    => 'Opening balances posted, with unpaid invoices and bills tied to the trial balance',
                'complete' => self::standingEntry() instanceof JournalEntry && ($tie['tied'] ?? false),
                'note'     => self::reopened($tie),
                'order'    => 70,
            ],
        ];
    }

    /**
     * The file's two figures beside the books, from what the last
     * Use these balances kept, with the person's OK where they gave
     * one; [] while nothing was used.
     *
     * @return array<string, mixed>
     */
    public static function tieOut(): array
    {
        $used = self::used();

        return $used === []
            ? []
            : OpeningTieOut::read(self::source(), (string) $used['day'], (string) $used['receivable'], (string) $used['payable'], (array) ($used['owned'] ?? []));
    }

    /**
     * The checklist's note for a row the person's OK no longer ties:
     * the gap they called Works' own has moved since. '' otherwise.
     */
    private static function reopened(array $tie): string
    {
        foreach ((array) ($tie['sides'] ?? []) as $side) {
            if (($side['reopened'] ?? '') !== '') {
                return 'Open again: the difference you called Works\' own has changed since. The Opening balances section says by how much.';
            }
        }

        return '';
    }

    /**
     * These are Works' own: the person's OK for every side still open
     * whose gap is invoices or bills Works held that QuickBooks never
     * had and nothing else, kept with today's date, who gave it and
     * the gap, beside the figures in use. A side already tied by an
     * earlier OK keeps it. $seen is the gap of each side as the page
     * drew it, so an OK is never kept for a figure the person did not
     * see.
     *
     * @param  array<string, string> $seen side => the gap shown, a decimal
     * @throws LedgerException with the sentence the person reads
     */
    public static function acknowledge(int $actorId, array $seen): string
    {
        $used = self::used();
        $tie  = self::tieOut();

        if ($used === [] || !($tie['ready'] ?? false) || !self::standingEntry() instanceof JournalEntry) {
            throw new LedgerException('Use a trial balance as of the day before your Books start date first.');
        }
        if (!($tie['offer'] ?? false)) {
            throw new LedgerException('There is nothing here to call Works\' own: what is left open is not only invoices and bills Works held.');
        }

        $owned = [];
        $named = [];

        foreach ($tie['sides'] as $side) {
            $key = (string) $side['key'];

            if ($side['owned'] !== '') {
                $owned[$key] = $used['owned'][$key];
                continue;
            }
            if (!$side['works']) {
                continue;
            }
            if (($seen[$key] ?? '') !== $side['gap']) {
                throw new LedgerException('The figures have moved since this page was drawn. Reload the page and look again.');
            }

            $gap         = Money::fromDecimal((string) $side['gap'], AfSettings::currency());
            $owned[$key] = ['gap' => $gap->toDecimal(), 'on' => current_time('Y-m-d'), 'by' => $actorId];
            $named[]     = $side['label'] . ' ' . FormatUtils::currency(($gap->isNegative() ? $gap->negate() : $gap)->toDecimal(), AfSettings::currency());
        }

        Settings::set(AfSettings::MOVE_BALANCES, (string) wp_json_encode(['owned' => $owned] + $used));

        $receivable = (new AccountRepository())->findBySystemKey(SystemAccounts::AR);
        if ($receivable instanceof Account) {
            LedgerActivityLog::recordFor(
                $receivable,
                LedgerActivityLog::ACTION_MOVE_OWNED,
                'Opening balances: what the trial balance does not explain called Works\' own (' . implode(', ', $named) . ')',
                ['card' => self::LIST, 'owned' => $owned],
                $actorId
            );
        }

        return 'Kept. The difference is Works\' own, and the checklist row is ticked.';
    }

    /** @return array{day?: string, receivable?: string, payable?: string, used_at?: string, file?: string, owned?: array<string, array{gap: string, on: string, by: int}>} */
    public static function used(): array
    {
        $used = Settings::json(AfSettings::MOVE_BALANCES);

        return isset($used['day'], $used['receivable'], $used['payable']) ? $used : [];
    }

    private static function standingEntry(): ?JournalEntry
    {
        return BooksSetup::isLive() ? (new JournalEntryRepository())->findStandingOpening() : null;
    }

    // -- Columns

    protected static function columns(): array
    {
        return [
            'account' => 'Account',
            'debit'   => 'Debit',
            'credit'  => 'Credit',
        ];
    }

    protected static function expects(): array
    {
        return ['debit', 'credit'];
    }

    /**
     * A trial balance is this card's when it is as of the day before
     * the Books start date, and the comparison's when it is later:
     * the title lines above the header say which.
     */
    public static function evidence(array $headers, array $samples, array $above = []): int
    {
        $day = (new PeriodService())->dayBeforeStart();

        return $day !== null && TrialBalanceFile::dayAmong($above, $headers) === $day ? 10 : 0;
    }

    // -- The file, read whole

    /**
     * What Check found: the proposal, as the panel draws it.
     *
     * @return array<string, mixed>
     */
    public function readWhole(string $token, array $state): array
    {
        $proposal = self::propose($state);
        $currency = AfSettings::currency();
        $shown    = static fn(Money $money): string => FormatUtils::currency($money->toDecimal(), $currency);
        $zero     = Money::ofMinor(0, $currency);
        $accounts = new AccountRepository();
        $lines    = [];
        $debits   = $zero;
        $credits  = $zero;

        foreach ($proposal['balances'] as $accountId => $net) {
            $account = $accounts->find((int) $accountId);
            if (!$account instanceof Account) {
                continue;
            }

            $debits  = $net->isNegative() ? $debits : $debits->plus($net);
            $credits = $net->isNegative() ? $credits->plus($net->negate()) : $credits;
            $lines[] = [
                'account' => $account->displayTitle(),
                'type'    => Account::TYPE_LABELS[(string) $account->type] ?? '',
                'debit'   => $net->isNegative() ? '' : $shown($net),
                'credit'  => $net->isNegative() ? $shown($net->negate()) : '',
                'from'    => implode(', ', $proposal['from'][$accountId] ?? []),
            ];
        }

        $equity   = $credits->minus($debits);
        $live     = BooksSetup::isLive();
        $standing = self::standingEntry();

        return [
            'token'       => $token,
            'refusal'     => $proposal['refusal'],
            'unmapped'    => $proposal['unmapped'],
            'lines'       => $lines,
            'debits'      => $shown($debits),
            'credits'     => $shown($credits),
            // Opening Balance Equity takes what makes the entry balance.
            'equityDebit'  => $equity->isNegative() || $equity->isZero() ? '' : $shown($equity),
            'equityCredit' => $equity->isNegative() ? $shown($equity->negate()) : '',
            'earned'      => $proposal['earned']->isZero() ? '' : $shown($proposal['earned']->isNegative() ? $proposal['earned']->negate() : $proposal['earned']),
            'earnedProfit' => $proposal['earned']->isNegative(),
            'skipped'     => array_map(static fn(array $row): array => ['name' => $row['name'], 'amount' => $shown($row['net']), 'reason' => $row['reason']], $proposal['skipped']),
            'absorbed'    => $proposal['absorbed']->isZero() ? '' : $shown($proposal['absorbed']->isNegative() ? $proposal['absorbed']->negate() : $proposal['absorbed']),
            'receivable'  => $shown($proposal['receivable']),
            'payable'     => $shown($proposal['payable']),
            'day'         => $proposal['day'] !== '' ? FormatUtils::date($proposal['day']) : '',
            'live'        => $live,
            'replaces'    => $standing instanceof JournalEntry ? (string) $standing->reference : '',
            'tie'         => $proposal['refusal'] === '' && $live
                ? OpeningTieOut::read(self::source(), $proposal['day'], $proposal['receivable']->toDecimal(), $proposal['payable']->toDecimal(), (array) (self::used()['owned'] ?? []))
                : [],
        ];
    }

    /**
     * The opening balances a staged trial balance gives, read through
     * the mappings: what posts on each Books account (a debit above
     * zero), the file's own receivable and payable, and why it cannot
     * be used, '' when it can.
     *
     * @param  array<string, mixed> $state the run's state
     * @return array{refusal: string, day: string, balances: array<int, Money>, from: array<int, list<string>>, receivable: Money, payable: Money, earned: Money, absorbed: Money, unmapped: list<string>, skipped: list<array{name: string, net: Money, reason: string}>}
     */
    public static function propose(array $state): array
    {
        $currency = AfSettings::currency();
        $zero     = Money::ofMinor(0, $currency);
        $periods  = new PeriodService();
        $day      = (string) ($periods->dayBeforeStart() ?? '');
        $file     = TrialBalanceFile::fromState($state);
        $mappings = new AccountMappings();
        $accounts = new AccountRepository();

        $out = [
            'refusal'    => '',
            'day'        => $day,
            'balances'   => [],
            'from'       => [],
            'receivable' => $zero,
            'payable'    => $zero,
            'earned'     => $zero,
            'absorbed'   => $zero,
            'unmapped'   => [],
            'skipped'    => [],
        ];

        if ($day === '') {
            return ['refusal' => 'Set your Books start date first. Opening balances are what stood on the day before it.'] + $out;
        }

        $asOf = $file->asOf();
        if ($asOf === null) {
            return ['refusal' => 'This file does not say what day it is as of. Export the trial balance with its title lines, as of ' . FormatUtils::date($day) . ', the day before your Books start date.'] + $out;
        }
        if ($asOf !== $day) {
            return ['refusal' => 'This trial balance is as of ' . FormatUtils::date($asOf) . '. Opening balances are what stood on ' . FormatUtils::date($day) . ', the day before your Books start date. Run the report as of that day.'] + $out;
        }

        // A file whose two columns disagree is refused before anything
        // is proposed: Opening Balance Equity takes what balances the
        // entry, so it would take the file's own error with it.
        $fault = $file->fault();
        if ($fault !== '') {
            return ['refusal' => $fault] + $out;
        }

        $earned = $zero;

        foreach ($file->rows() as $row) {
            $net = $row['net'];
            if ($net->isZero()) {
                continue;
            }

            $mapping = $mappings->find(self::source(), $row['name']);

            if ($mapping instanceof AccountMapping && $mapping->isSkipped()) {
                $out['skipped'][] = ['name' => $row['name'], 'net' => $net, 'reason' => (string) ($mapping->reason ?? '')];
                continue;
            }

            $account = $mapping instanceof AccountMapping ? $mapping->account() : null;
            if (!$account instanceof Account || $account->isArchived()) {
                $out['unmapped'][] = $row['name'];
                continue;
            }

            $key = (string) ($account->system_key ?? '');

            // What customers owed, less what they held in credit, and
            // what vendors were owed: each comes in with its documents.
            if ($key === SystemAccounts::AR || $key === SystemAccounts::CUSTOMER_CREDITS) {
                $out['receivable'] = $out['receivable']->plus($net);
                continue;
            }
            if ($key === SystemAccounts::AP) {
                $out['payable'] = $out['payable']->minus($net);
                continue;
            }
            if ($key === SystemAccounts::OPENING_EQUITY) {
                $out['absorbed'] = $out['absorbed']->plus($net);
                continue;
            }
            if ($account->isProfitAndLoss()) {
                $earned = $earned->plus($net);
                continue;
            }

            $id                   = (int) $account->id;
            $out['balances'][$id] = ($out['balances'][$id] ?? $zero)->plus($net);
            $out['from'][$id][]   = $row['name'];
        }

        // What the year had earned by that day sits in Retained
        // Earnings, so the Books year starts from zero.
        if (!$earned->isZero()) {
            $retained = $accounts->findBySystemKey(SystemAccounts::RETAINED_EARNINGS);
            if ($retained instanceof Account) {
                $id                   = (int) $retained->id;
                $out['balances'][$id] = ($out['balances'][$id] ?? $zero)->plus($earned);
                $out['from'][$id][]   = 'Income and expenses to that day';
            }
        }
        $out['earned']   = $earned;
        $out['balances'] = array_filter($out['balances'], static fn(Money $net): bool => !$net->isZero());

        if ($out['unmapped'] !== []) {
            $count          = count($out['unmapped']);
            $out['refusal'] = ($count === 1 ? 'One account has' : $count . ' accounts have')
                . ' a balance and ' . ($count === 1 ? 'is' : 'are') . ' not set against your chart. Import the Chart of accounts first, or set '
                . ($count === 1 ? 'it' : 'them') . ' there.';
        } elseif ($out['balances'] === []) {
            $out['refusal'] = 'This file holds no balance to post.';
        }

        return $out;
    }

    // -- Use these balances

    /**
     * The proposal put to use: into the wizard's kept balances while
     * Books is being set up, posted as the opening entry once it is
     * live. A standing entry is replaced only when the person has
     * said so ($confirmed); until then the answer is the sentence
     * that asks. The checks and deposits a person typed against an
     * account are kept beside its new balance.
     *
     * @param  array<string, mixed> $state the run's state
     * @return array{done: bool, posted: bool, message: string}
     * @throws LedgerException with the sentence the person reads
     */
    public static function take(array $state, int $actorId, bool $confirmed): array
    {
        $proposal = self::propose($state);
        if ($proposal['refusal'] !== '') {
            throw new LedgerException($proposal['refusal']);
        }

        if (!BooksSetup::isLive()) {
            $typed = [];
            foreach ((array) (BooksSetup::progress()['opening'] ?? []) as $row) {
                $typed[(int) ($row['account_id'] ?? 0)] = (array) ($row['uncleared'] ?? []);
            }

            $rows = [];
            foreach ($proposal['balances'] as $accountId => $net) {
                $rows[] = [
                    'account_id' => (int) $accountId,
                    'side'       => $net->isNegative() ? 'credit' : 'debit',
                    'amount'     => ($net->isNegative() ? $net->negate() : $net)->toDecimal(),
                    'uncleared'  => $typed[(int) $accountId] ?? [],
                ];
            }

            (new SetupService())->saveOpening($rows);
            self::remember($proposal, $state, 'kept for Finish', $actorId);

            return ['done' => true, 'posted' => false, 'message' => 'Kept. These post as your opening balances when you finish Books setup.'];
        }

        $standing = (new JournalEntryRepository())->findStandingOpening();
        if ($standing instanceof JournalEntry && !$confirmed) {
            return [
                'done'    => false,
                'posted'  => false,
                'message' => 'Opening balances are posted already, as ' . $standing->reference . '. Using these replaces that entry by reversal.',
            ];
        }

        $uncleared = [];
        if ($standing instanceof JournalEntry) {
            [, $items] = OpeningRows::fromEntry($standing, AfSettings::currency());
            $uncleared = array_intersect_key($items, $proposal['balances']);
        }

        $entry = (new PeriodService())->postOpeningBalances($proposal['balances'], $actorId, $uncleared);
        self::remember($proposal, $state, 'posted as ' . $entry->reference, $actorId);

        return ['done' => true, 'posted' => true, 'message' => 'Opening balances posted as ' . $entry->reference . '.'];
    }

    /**
     * What the tie-out and the checklist read once the file has gone:
     * the day and the file's two figures, and the person's OK where
     * they gave one, which is about Works' own documents and not the
     * file, so it stands while the gap is the one it was given for.
     * And the run's line in the ledger's log, against Accounts
     * Receivable as every Books card's run is.
     */
    private static function remember(array $proposal, array $state, string $how, int $actorId): void
    {
        Settings::set(AfSettings::MOVE_BALANCES, (string) wp_json_encode([
            'day'        => $proposal['day'],
            'receivable' => $proposal['receivable']->toDecimal(),
            'payable'    => $proposal['payable']->toDecimal(),
            'file'       => (string) ($state['name'] ?? ''),
            'used_at'    => current_time('mysql'),
            'owned'      => (array) (self::used()['owned'] ?? []),
        ]));

        $receivable = (new AccountRepository())->findBySystemKey(SystemAccounts::AR);
        if ($receivable instanceof Account) {
            $count = count($proposal['balances']);

            LedgerActivityLog::recordFor(
                $receivable,
                LedgerActivityLog::ACTION_MOVE_RAN,
                'Opening balances imported from QuickBooks: ' . $count . ($count === 1 ? ' account, ' : ' accounts, ') . $how,
                ['card' => self::LIST, 'file' => (string) ($state['name'] ?? '')],
                $actorId
            );
        }
    }

    // -- A card that walks no rows asks none of the loop's questions

    protected function nameOf(array $fields): string
    {
        return '';
    }

    protected function existing(array $fields): AbstractModel|Question|null
    {
        return null;
    }

    protected function create(array $fields, array &$warnings): ?AbstractModel
    {
        return null;
    }

    protected function fill(AbstractModel $record, array $fields, array &$warnings): bool
    {
        return false;
    }
}
