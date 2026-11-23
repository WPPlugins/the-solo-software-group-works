<?php
// src/Move/QuickBooksBills.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Expenses\AccountOptions;
use TSSG\Works\Af\Expenses\BillService;
use TSSG\Works\Af\Expenses\CreditDraft;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\BillLine;
use TSSG\Works\Af\Model\ExpenseActivityLog;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Model\VendorAlias;
use TSSG\Works\Af\Model\VendorCredit;
use TSSG\Works\Af\Repository\BillRepository;
use TSSG\Works\Af\Repository\VendorAliasRepository;
use TSSG\Works\Af\Repository\VendorCreditRepository;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Af\Vendors\VendorService;
use TSSG\Works\ImportExport\Move\AbstractMoveCard;
use TSSG\Works\ImportExport\Move\Cells;
use TSSG\Works\ImportExport\Move\Fold;
use TSSG\Works\ImportExport\Move\ImportLinks;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\ImportExport\Move\Question;
use TSSG\Works\ImportExport\Readers\ReportSheet;
use TSSG\Works\ImportExport\Readers\RowReader;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ImportLink;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\ValidationError;

/**
 * The Unpaid bills card of the move from QuickBooks
 * (modules/setup.md 5): the accounts payable aging detail, read row
 * by row.
 *
 * A Bill row becomes a bill of one line for what is still owed,
 * dated and due as QuickBooks has it, with the vendor's own number.
 * The line needs a category, since a cash report counts the cost
 * under it the day the bill is paid: Check offers each row its
 * vendor's default category, and a row with none waits until the
 * person chooses one. A bill dated before the Books start date posts
 * its opening entry; one dated on or after it posts as any bill.
 *
 * A Vendor Credit, or a payment with something still open, is a
 * credit the vendor owes the business, kept under a second list,
 * vendor_credits, and brought in by the person's choice for each:
 * held with the vendor (BillService::holdCredit()) until it is
 * applied to one of their bills, or left out, which is remembered.
 * It takes a category too, which is what a cash report reads it on
 * the day it settles a bill.
 *
 * A row is known by its number and its vendor. The vendor is found
 * through the Vendors card's record, then by exactly its name or an
 * Also known as, and is made by name where Works has none. Any other
 * row of the report, a journal entry on the account among them, is
 * listed and left out, and written down with its amount
 * (ImportLink::LEFT_UNREAD), so the Opening balances card can name
 * it under the payable figure it explains. The card also names each
 * vendor whose export showed an open balance and who has no row in
 * the file.
 */
final class QuickBooksBills extends AbstractMoveCard
{
    public const LIST         = 'bills';
    public const LIST_CREDITS = 'vendor_credits';

    private const PANEL = 'admin.modules.move.books-move-bills';

    private const BILL    = 'bill';
    private const CREDIT  = 'credit';
    private const PAYMENT = 'payment';

    /** A credit's choice, as the panel posts it. */
    public const CHOICE_HOLD  = 'hold';
    public const CHOICE_LEAVE = 'leave';

    /** QuickBooks' transaction types, folded, => what the row is here. */
    private const TYPES = [
        'bill'          => self::BILL,
        'vendor credit' => self::CREDIT,
        'bill credit'   => self::CREDIT,
        'credit'        => self::CREDIT,
    ];

    /** The types that are money paid to a vendor when something of them is still open. */
    private const PAID = ['check', 'expense'];

    /** @var ?array<string, int> folded name => vendor id, read once a pass */
    private ?array $byName = null;

    /** @var array<string, ?Vendor> folded name => the vendor a row names, found once */
    private array $vendors = [];

    /** @var array<string, ?AbstractModel> row key => what Works already has that is the row */
    private array $found = [];

    // -- The card

    public static function source(): string
    {
        return Move::QUICKBOOKS;
    }

    public static function listKey(): string
    {
        return self::LIST;
    }

    public static function lists(): array
    {
        return [self::LIST, self::LIST_CREDITS];
    }

    public static function label(): string
    {
        return 'Unpaid bills';
    }

    public static function order(): int
    {
        return 60;
    }

    public static function whatToExport(): string
    {
        return 'In QuickBooks Online: Reports, Accounts payable aging detail, as of the day before your Books start date, then Export to Excel. '
            . 'In QuickBooks Desktop: Reports, Vendors & Payables, A/P Aging Detail, then Excel.';
    }

    public static function guide(): string
    {
        return 'reads the accounts payable aging detail. Each unpaid bill comes in as a bill of one line for what is still owed, dated and due as QuickBooks has it, under its vendor, who is made by name where Works has none. '
            . 'Every bill needs a category, because a cash report counts its cost there the day it is paid: Check offers the vendor\'s default category, one control sets the rest together, and a row with none waits. '
            . 'A bill dated before the Books start date posts as an opening balance, owed from before the books began; one dated on or after it posts as a cost of its own day. '
            . 'Vendor credits and unapplied payments in the same file are listed under Credits in this file with a category and a choice each: Hold with the vendor, which keeps the credit available until it is applied to one of that vendor\'s bills, or Leave out. '
            . 'Applying a held credit to a bill that owes less splits it: the bill takes what it owes and the rest stays with the vendor. '
            . 'A bill Works already has, by vendor and number or by vendor, date and amount, is not added again. Any other row of the report, a journal entry on the account among them, is left out, and so is a row with nothing left open; each is named under Left out with why, and the row report lists them too. '
            . 'A section heading of the report ("1 - 30 days past due") or a total is no row and is not counted. '
            . 'Under A balance with no bill it names any vendor whose vendor list showed an open balance and who has no row in this file, with the amount and the day that list was imported; the figure is the vendor list\'s, not the aging file\'s, and a vendor a later list no longer names is said to be so.';
    }

    public static function blocked(): ?string
    {
        return BooksSetup::isLive() ? null : 'Set up Books first.';
    }

    public static function unblock(): array
    {
        return ['label' => 'Set up Books', 'url' => BooksSetup::wizardUrl()];
    }

    public static function panel(): string
    {
        return self::PANEL;
    }

    public static function resultView(): string
    {
        return self::PANEL;
    }

    /**
     * The panel's two tables name every row that waits, a bill or a
     * credit, with what it waits for in its own row and the category
     * to choose beside it: the page lists none of its own.
     */
    public static function listsWaiting(): bool
    {
        return false;
    }

    /**
     * One row with the CRM's Unpaid invoices card: done when both
     * are. This card's half is done once a run has brought bills in
     * or left credits out, or once the payable ties to the trial
     * balance with none brought in: a business that owed nobody on
     * that day has no bill to bring.
     */
    public static function checklist(): array
    {
        $tie = QuickBooksBalances::tieOut();

        return [
            'invoices' => [
                'label'    => 'Unpaid invoices and bills imported, with the credits beside them imported or left out',
                'complete' => self::standing() !== '' || (($tie['ready'] ?? false) && ($tie['sides'][1]['tied'] ?? false)),
                'order'    => 60,
            ],
        ];
    }

    /** An aging detail of payables holds bills, where one of receivables holds invoices. */
    public static function evidence(array $headers, array $samples, array $above = []): int
    {
        $at = array_search('type', self::mapHeaders($headers), true);
        if ($at === false) {
            return 0;
        }

        foreach ($samples as $cells) {
            $type = Cells::header((string) ($cells[$at] ?? ''));
            if (isset(self::TYPES[$type]) || self::isBillPayment($type)) {
                return 10;
            }
        }

        return 0;
    }

    // -- What the card's own view is drawn with

    /**
     * After a check: the bills that will come in, each with its
     * category; the credits the file holds, each with its category
     * and its choice; the rows of another kind and the rows with
     * nothing left open, which are every row the count calls Left
     * out; how many rows are dated on or after the Books start date;
     * and the vendors whose export showed a balance this file has no
     * row for. After a run the same, with nothing left to choose.
     */
    public static function panelData(array $run): array
    {
        $bills   = [];
        $credits = [];
        $others  = [];
        $settled = [];

        foreach ($run['notes'] as $note) {
            match ($note['kind'] ?? '') {
                'bill'    => $bills[]   = $note,
                'credit'  => $credits[] = $note,
                'other'   => $others[]  = $note + ['label' => self::labelOf($note)],
                'settled' => $settled[] = $note + ['label' => self::labelOf($note)],
                default   => null,
            };
        }

        $state = (array) ($run['state'] ?? []);
        $known = self::knownOf($state);
        $start = (string) ($known['start'] ?? '');

        return [
            'pass'         => (string) ($state['pass'] ?? self::PASS_CHECK),
            'bills'        => $bills,
            'unset'        => count(array_filter(
                array_merge($bills, $credits),
                static fn(array $row): bool => empty($row['done']) && (int) ($row['category'] ?? 0) === 0
            )),
            'credits'      => $credits,
            'others'       => $others,
            'settled'      => $settled,
            'categories'   => AccountOptions::categoryGroups(),
            'names'        => AccountOptions::categories(),
            'startDate'    => $start !== '' ? FormatUtils::date($start) : '',
            'afterBills'   => (int) ($known['after'][self::BILL] ?? 0),
            'afterCredits' => (int) ($known['after'][self::CREDIT] ?? 0) + (int) ($known['after'][self::PAYMENT] ?? 0),
            'orphans'      => self::orphans((array) ($known['vendors'] ?? [])),
        ];
    }

    public static function resultData(array $run): array
    {
        return self::panelData($run);
    }

    /**
     * How a row the card leaves out is named in its list: what
     * QuickBooks calls it with its number, then its vendor, as far as
     * the file gives them, and the row it stands on in the file where
     * it gives neither, so no line of the list is a bare comma.
     *
     * @param array<string, mixed> $note type, num, name and the note's own row
     */
    private static function labelOf(array $note): string
    {
        $parts = array_filter([
            trim(($note['type'] ?? '') . ' ' . ($note['num'] ?? '')),
            trim((string) ($note['name'] ?? '')),
        ], static fn(string $part): bool => $part !== '');

        return $parts !== [] ? implode(', ', $parts) : 'Row ' . (int) ($note['row'] ?? 0) . ' of the file';
    }

    /**
     * The vendors whose export showed an open balance and who have no
     * row in the aging detail: a balance QuickBooks holds that no
     * bill in the file accounts for, which only the person can
     * resolve. The figure is the vendor list's and not this file's,
     * so each says which day's list it is from, and whether a vendor
     * list brought in since no longer names the vendor: the balance
     * is then the last one QuickBooks was seen to show, kept because
     * a vendor a list leaves out (an inactive one, in most exports)
     * may still be owed.
     *
     * @param  array<string, bool> $inFile the folded keys of the vendors the file names
     * @return list<array{name: string, amount: string, on: string, gone: bool}>
     */
    private static function orphans(array $inFile): array
    {
        $out   = [];
        $links = ImportLinks::carrying(self::source(), QuickBooksVendors::LIST);

        // The run that last touched the list, by its rows as they
        // stand. A row whose vendor was deleted for good is passed
        // over: forgetting it stamped the row, and that was no run.
        $latest = '';
        $stamp  = '';
        foreach ($links as $link) {
            $at = (string) ($link->updated_at ?? '');
            if (!$link->isForgotten() && (string) ($link->run_token ?? '') !== '' && $at >= $stamp) {
                $stamp  = $at;
                $latest = (string) $link->run_token;
            }
        }

        foreach ($links as $link) {
            $open = (string) ($link->carried()['open_balance'] ?? '');

            // A vendor deleted for good keeps its key and no name, so
            // there is nobody left to name.
            if ($open === '' || $link->isLeft() || $link->isForgotten() || isset($inFile[(string) $link->external_key])) {
                continue;
            }

            $day   = substr((string) ($link->updated_at ?? ''), 0, 10);
            $out[] = [
                'name'   => (string) $link->external_name,
                'amount' => self::shown($open),
                'on'     => $day !== '' ? FormatUtils::date($day) : '',
                'gone'   => $latest !== '' && (string) ($link->run_token ?? '') !== $latest,
            ];
        }

        return $out;
    }

    // -- Columns

    protected static function columns(): array
    {
        return [
            'date'         => 'Date',
            'type'         => 'Transaction Type',
            'num'          => 'Num',
            'name'         => 'Vendor',
            'due_date'     => 'Due Date',
            'amount'       => 'Amount',
            'open_balance' => 'Open Balance',
            'group'        => ReportSheet::GROUP,
        ];
    }

    protected static function synonyms(): array
    {
        return [
            'type'             => 'type',
            'txn type'         => 'type',
            'no'               => 'num',
            'number'           => 'num',
            'bill no'          => 'num',
            'bill number'      => 'num',
            'ref no'           => 'num',
            'name'             => 'name',
            'vendor name'      => 'name',
            'bill date'        => 'date',
            'transaction date' => 'date',
            'balance'          => 'open_balance',
            'open amount'      => 'open_balance',
        ];
    }

    protected static function expects(): array
    {
        return ['type', 'name', 'open_balance'];
    }

    public function normalize(string $key, string $raw): array
    {
        if ($key === 'date' || $key === 'due_date') {
            $date = Cells::date($raw);

            return ['value' => $date, 'warning' => $date === null && trim($raw) !== '' ? 'The date "' . trim($raw) . '" could not be read' : null];
        }

        if ($key === 'amount' || $key === 'open_balance') {
            $amount = Cells::amount($raw);

            return ['value' => $amount, 'warning' => $amount === null && trim($raw) !== '' ? 'The amount "' . trim($raw) . '" could not be read' : null];
        }

        return parent::normalize($key, $raw);
    }

    // -- The loop's questions

    /**
     * Read before the first row: the Books start date, how many of
     * the file's bills and credits are dated on or after it, which
     * post as a cost or a return of their own day and not as an
     * opening balance, and every vendor the file names.
     */
    protected function begin(RowReader $reader, array $mapping): array
    {
        $start   = (string) ((new PeriodService())->booksStartDate() ?? '');
        $at      = array_flip(array_filter($mapping));
        $after   = [self::BILL => 0, self::CREDIT => 0, self::PAYMENT => 0];
        $vendors = [];

        for ($offset = 0; ; $offset += 500) {
            $rows = $reader->rows($offset, 500);

            foreach ($rows as $row) {
                $cells = (array) ($row['cells'] ?? []);
                $open  = (string) (Cells::amount((string) ($cells[$at['open_balance'] ?? -1] ?? '')) ?? '');
                $what  = self::whatIs((string) ($cells[$at['type'] ?? -1] ?? ''), $open);
                $name  = trim((string) ($cells[$at['name'] ?? -1] ?? ''));
                $date  = Cells::date((string) ($cells[$at['date'] ?? -1] ?? ''));

                if ($name !== '' && abs((float) $open) > 0.004) {
                    $vendors[Fold::key($name)] = true;
                }
                if ($what !== '' && $start !== '' && $date !== null && $date >= $start && abs((float) $open) > 0.004) {
                    $after[$what]++;
                }
            }

            if (count($rows) < 500) {
                break;
            }
        }

        return ['start' => $start, 'after' => $after, 'vendors' => $vendors];
    }

    /**
     * A line that gives no number, no vendor and no amount is the
     * report's own: a section's heading standing in a column the
     * header names ("1 - 30 days past due" under Date), where the
     * reader cannot tell it from a row. A transaction has at least
     * one of the three, so such a line is no row and is not counted.
     */
    protected function isRow(array $fields): bool
    {
        foreach (['num', 'name', 'amount', 'open_balance'] as $key) {
            if (trim((string) ($fields[$key] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * What QuickBooks calls the row, its number and its vendor; its
     * date and amount where it has no number. A bill is its number
     * and its vendor alone.
     */
    protected function nameOf(array $fields): string
    {
        $what = self::whatOf($fields);
        $num  = trim((string) ($fields['num'] ?? ''));

        if ($num === '') {
            $num = trim(($fields['date'] ?? '') . ' ' . ($what === '' ? self::asWritten($fields) : self::openOf($fields)));
        }

        $name = $num . ' | ' . trim((string) ($fields['name'] ?? ''));

        return match ($what) {
            self::BILL => $name,
            ''         => trim((string) ($fields['type'] ?? '')) . ' | ' . $name,
            default    => self::called($what) . ' | ' . $name,
        };
    }

    /** A bill under bills; a credit, and a row of a kind the card does not read, beside them. */
    protected function listOf(array $fields): string
    {
        return self::whatOf($fields) === self::BILL ? self::LIST : self::LIST_CREDITS;
    }

    protected function leftOut(array $fields): ?string
    {
        $what = self::whatOf($fields);

        if ($what === '') {
            return abs((float) self::asWritten($fields)) < 0.005 ? 'Nothing is open on it' : null;
        }

        if ((float) self::openOf($fields) < 0.005) {
            return $what === self::BILL ? 'Nothing is owed on it' : 'Nothing is open on it';
        }

        return null;
    }

    /**
     * A row of a kind the card does not read, and a credit the person
     * leaves out: each written down with its amount, so a second run
     * leaves it out as well and the tie-out can name it. A credit
     * left out before stays out until the person chooses otherwise.
     */
    protected function leaves(array $fields, ?ImportLink $link): ?array
    {
        $what = self::whatOf($fields);
        if ($what === self::BILL) {
            return null;
        }

        if ($what === '') {
            $type = trim((string) ($fields['type'] ?? ''));

            return [
                'record'  => $this->vendorOf($fields) ?? new Vendor(),
                'reason'  => 'A ' . ($type !== '' ? $type : 'row of this type') . ' is not imported',
                'carried' => array_filter([
                    'amount' => self::asWritten($fields),
                    'date'   => (string) ($fields['date'] ?? ''),
                    'vendor' => trim((string) ($fields['name'] ?? '')),
                    'called' => $type,
                    'why'    => ImportLink::LEFT_UNREAD,
                ], static fn(string $value): bool => $value !== ''),
            ];
        }

        $choice = (string) ($this->answer()['choice'] ?? '');
        $before = $link !== null && $link->isLeft() && ($link->carried()['why'] ?? '') === ImportLink::LEFT_CHOICE;

        if ($choice !== self::CHOICE_LEAVE && !($choice === '' && $before)) {
            return null;
        }

        return [
            'record'  => $this->vendorOf($fields) ?? new Vendor(),
            'reason'  => 'Left out by choice',
            'carried' => $this->carried($fields) + ['why' => ImportLink::LEFT_CHOICE],
        ];
    }

    /**
     * What only the person can give: a vendor restored, a day the
     * books are open on, a category. Nothing is asked of a row Works
     * already has.
     */
    protected function needs(array $fields): ?string
    {
        if ($this->existing($fields) !== null) {
            return null;
        }

        $vendor = $this->vendorOf($fields);
        if ($vendor instanceof Vendor && $vendor->isArchived()) {
            return $vendor->displayTitle() . ' is archived in Works. Restore it under Vendors to import this row';
        }

        $date = (string) ($fields['date'] ?? '');
        if ($date === '') {
            return 'Its date could not be read';
        }

        $refusal = (new PeriodService())->documentDateRefusal($date, true, self::whatOf($fields) === self::BILL ? 'Bills' : 'Credits');
        if ($refusal !== null) {
            return rtrim($refusal, '.');
        }

        return $this->categoryOf($fields) === 0 ? 'Choose its category' : null;
    }

    /**
     * A bill of the vendor with the row's number, then one of its
     * day and amount; a credit of the vendor, the day and the amount
     * that is not voided.
     */
    protected function existing(array $fields): AbstractModel|Question|null
    {
        $key = $this->rowKey();
        if (array_key_exists($key, $this->found)) {
            return $this->found[$key];
        }

        return $this->found[$key] = $this->alreadyHeld($fields);
    }

    /** The bill or the credit Works holds that is the row, where it holds one no other row took. */
    private function alreadyHeld(array $fields): ?AbstractModel
    {
        $vendor = $this->vendorOf($fields);
        if (!$vendor instanceof Vendor) {
            return null;
        }

        $date = (string) ($fields['date'] ?? '');
        $open = self::openOf($fields);

        if (self::whatOf($fields) !== self::BILL) {
            $credit = $date !== '' ? (new VendorCreditRepository())->findStanding((int) $vendor->id, $date, $open) : null;

            return $credit instanceof VendorCredit && !$this->taken($credit) ? $credit : null;
        }

        $num   = trim((string) ($fields['num'] ?? ''));
        $bills = (new BillRepository())->findStandingLike((int) $vendor->id, $num, $date);

        foreach ($bills as $bill) {
            if ($num !== '' && Fold::same((string) ($bill->vendor_invoice_no ?? ''), $num) && !$this->taken($bill)) {
                return $bill;
            }
        }

        foreach ($bills as $bill) {
            $same = (string) $bill->bill_date === $date
                && ($bill->balanceDue()->toDecimal() === $open || $bill->total()->toDecimal() === $open);

            if ($same && !$this->taken($bill)) {
                return $bill;
            }
        }

        return null;
    }

    protected function create(array $fields, array &$warnings): ?AbstractModel
    {
        $vendor = $this->vendorOf($fields) ?? $this->makeVendor($fields, $warnings);
        if (!$vendor instanceof Vendor) {
            return null;
        }

        return self::whatOf($fields) === self::BILL
            ? $this->makeBill($vendor, $fields, $warnings)
            : $this->holdCredit($vendor, $fields, $warnings);
    }

    /** A bill or a credit Works already had is left exactly as it is. */
    protected function fill(AbstractModel $record, array $fields, array &$warnings): bool
    {
        return false;
    }

    /** What the tie-out reads of a row it was not brought in for: its amount, its day and whose it is. */
    protected function carried(array $fields): array
    {
        $what = self::whatOf($fields);

        return array_filter([
            'amount' => self::openOf($fields),
            'date'   => (string) ($fields['date'] ?? ''),
            'vendor' => trim((string) ($fields['name'] ?? '')),
            'called' => $what === self::BILL ? '' : self::called($what),
        ], static fn(string $value): bool => $value !== '');
    }

    /** The bills that take a category, the credits and the rows of another kind, for the card's view. */
    protected function observe(array $fields, string $outcome, ?AbstractModel $record): void
    {
        $what = self::whatOf($fields);

        // A row with nothing left open has nothing to bring. It is
        // named all the same, since the count above calls it Left out.
        $open = $what === '' ? abs((float) self::asWritten($fields)) : (float) self::openOf($fields);
        if ($open < 0.005) {
            if ($outcome === self::LEFT) {
                $this->note('settled', [
                    'type' => $what === self::BILL || $what === '' ? trim((string) ($fields['type'] ?? '')) : self::called($what),
                    'num'  => trim((string) ($fields['num'] ?? '')),
                    'name' => trim((string) ($fields['name'] ?? '')),
                ]);
            }

            return;
        }

        if ($what === '') {
            $this->note('other', [
                'type'   => trim((string) ($fields['type'] ?? '')),
                'num'    => trim((string) ($fields['num'] ?? '')),
                'name'   => trim((string) ($fields['name'] ?? '')),
                'amount' => self::shown(self::asWritten($fields)),
            ]);

            return;
        }

        $date = (string) ($fields['date'] ?? '');
        $row  = [
            'vendor'   => trim((string) ($fields['name'] ?? '')),
            'num'      => trim((string) ($fields['num'] ?? '')),
            'date'     => $date !== '' ? FormatUtils::date($date) : '',
            'amount'   => self::shown(self::openOf($fields)),
            'category' => $this->categoryOf($fields),
            'need'     => $outcome === self::HELD ? (string) $this->needs($fields) : '',
        ];

        // A bill is listed while it takes a category: on a check, the
        // ones that will come in; after a run, the ones that still wait.
        if ($what === self::BILL) {
            if ($outcome === self::HELD || ($outcome === self::BROUGHT && $this->checking())) {
                $this->note('bill', $row);
            }

            return;
        }

        if (!in_array($outcome, [self::BROUGHT, self::LEFT, self::ALREADY, self::MATCHED, self::HELD], true)) {
            return;
        }

        $this->note('credit', $row + [
            'what'   => $what,
            'called' => self::called($what),
            // In Works already: listed, with no choice left to make.
            'done'   => $outcome === self::ALREADY || $outcome === self::MATCHED,
            'choice' => $outcome === self::LEFT ? self::CHOICE_LEAVE : self::CHOICE_HOLD,
        ]);
    }

    // -- Making the records

    /** A vendor the file names and Works has none of, made by name as the quick add makes one. */
    private function makeVendor(array $fields, array &$warnings): ?Vendor
    {
        $name = trim((string) ($fields['name'] ?? ''));

        try {
            $vendor = (new VendorService())->create(mb_substr($name, 0, 255), null, 30, (int) get_current_user_id(), 'import');
        } catch (LedgerException $e) {
            $warnings[] = $e->getMessage();

            return null;
        }

        $this->vendors[Fold::key($name)] = $vendor;

        return $vendor;
    }

    /**
     * One bill for what is still owed, written whole as the
     * assistant's tool writes one: the header, one line under the
     * category chosen, then the save that promotes and posts it.
     */
    private function makeBill(Vendor $vendor, array $fields, array &$warnings): ?Bill
    {
        $num  = trim((string) ($fields['num'] ?? ''));
        $date = (string) ($fields['date'] ?? '');
        $due  = (string) ($fields['due_date'] ?? '');
        $said = $num !== '' ? 'QuickBooks bill ' . $num : 'QuickBooks bill of ' . FormatUtils::date($date);

        $bill                    = new Bill();
        $bill->vendor_id         = (int) $vendor->id;
        $bill->vendor_invoice_no = $num !== '' ? mb_substr($num, 0, 100) : null;
        $bill->bill_date         = $date;
        $bill->due_date          = $due !== '' && $due >= $date ? $due : null;
        $bill->memo              = 'Balance from ' . $said;
        $bill->created_by        = get_current_user_id() ?: null;

        $dated = $bill->validateBillDate($date);
        if ($dated instanceof ValidationError) {
            $warnings[] = $dated->message;

            return null;
        }

        if (!$bill->save() || !$bill->id) {
            return null;
        }

        $line              = new BillLine();
        $line->bill_id     = (int) $bill->id;
        $line->account_id  = $this->categoryOf($fields);
        $line->description = 'Balance from ' . $said;
        $line->amount      = self::openOf($fields);
        $line->sort_order  = 0;
        $line->save();

        $fresh = Bill::find((int) $bill->id) ?? $bill;
        $fresh->settle();
        $fresh = Bill::find((int) $bill->id) ?? $fresh;

        if ($fresh->isDraft()) {
            $warnings[] = 'Made as a draft: open it under Expenses, Bills to finish it';
            Log::debug('[af] move: bill ' . $fresh->id . ' stayed a draft');
        }

        ExpenseActivityLog::recordFor(
            $fresh,
            ExpenseActivityLog::ACTION_BROUGHT_IN,
            'Imported from QuickBooks: what was still owed on ' . lcfirst(substr($said, strlen('QuickBooks '))),
            ['source' => 'import'],
            (int) get_current_user_id()
        );

        return $fresh;
    }

    /**
     * One credit held with its vendor for what is still open, on the
     * row's date and under the category chosen. Nothing is applied to
     * a bill: that is the person's, from the bill's own panel.
     */
    private function holdCredit(Vendor $vendor, array $fields, array &$warnings): ?VendorCredit
    {
        $num    = trim((string) ($fields['num'] ?? ''));
        $date   = (string) ($fields['date'] ?? '');
        $on     = FormatUtils::date($date);
        $reason = self::whatOf($fields) === self::PAYMENT
            ? 'QuickBooks payment of ' . $on . ', not yet used on a bill'
            : 'QuickBooks vendor credit' . ($num !== '' ? ' ' . $num : ' of ' . $on);

        try {
            return (new BillService())->holdCredit(
                $vendor,
                new CreditDraft($date, Money::fromDecimal(self::openOf($fields), AfSettings::currency()), $this->categoryOf($fields), $reason),
                (int) get_current_user_id()
            );
        } catch (LedgerException $e) {
            $warnings[] = $e->getMessage();

            return null;
        }
    }

    // -- Reading a row

    /** bill, credit or payment; '' for a row of any other type. */
    private static function whatOf(array $fields): string
    {
        return self::whatIs((string) ($fields['type'] ?? ''), (string) ($fields['open_balance'] ?? ''));
    }

    /**
     * What a transaction type is here. A check or an expense written
     * straight to the payable account is money paid to the vendor
     * that no bill has taken, which its negative balance says.
     */
    private static function whatIs(string $type, string $open): string
    {
        $type = Cells::header($type);

        if (isset(self::TYPES[$type])) {
            return self::TYPES[$type];
        }

        if (self::isBillPayment($type) || (in_array($type, self::PAID, true) && (float) $open < -0.004)) {
            return self::PAYMENT;
        }

        return '';
    }

    /** "Bill Payment (Check)", "Bill Payment (Credit Card)", and Desktop's "Bill Pmt -Check". */
    private static function isBillPayment(string $type): bool
    {
        return str_starts_with($type, 'bill payment') || str_starts_with($type, 'bill pmt');
    }

    private static function called(string $what): string
    {
        return $what === self::PAYMENT ? 'Payment' : 'Vendor Credit';
    }

    /**
     * What is still open on the row as a positive amount: a bill's is
     * written positive on the report, a credit's negative. A bill
     * that was overpaid, or a credit with a balance the other way,
     * has nothing to bring.
     */
    private static function openOf(array $fields): string
    {
        $open = (float) ($fields['open_balance'] ?? 0);
        $open = self::whatOf($fields) === self::BILL ? max($open, 0) : max(-$open, 0);

        return number_format($open, 2, '.', '');
    }

    /**
     * What is open on a row the card does not read, with the sign the
     * report gives it: above zero is more owed to the vendor.
     */
    private static function asWritten(array $fields): string
    {
        return number_format((float) (($fields['open_balance'] ?? '') !== '' ? $fields['open_balance'] : ($fields['amount'] ?? 0)), 2, '.', '');
    }

    private static function shown(string $amount): string
    {
        return FormatUtils::currency((float) $amount, AfSettings::currency());
    }

    /**
     * The category a row's line or credit takes: the person's choice
     * where it is a live cost or expense account, else its vendor's
     * default category. 0 while it has neither.
     */
    private function categoryOf(array $fields): int
    {
        $chosen = (int) ($this->answer()['category'] ?? 0);
        if ($chosen > 0 && BillLine::validateCategory($chosen, 'account_id') === true) {
            return $chosen;
        }

        return (int) ($this->vendorOf($fields)?->defaultCategoryId() ?? 0);
    }

    /**
     * The vendor a row names: the one the Vendors card's record
     * holds under that name, else a vendor of exactly that name, else
     * one an Also known as names exactly. Null for a vendor Works
     * does not have, or has only in the trash.
     */
    private function vendorOf(array $fields): ?Vendor
    {
        $name = trim((string) ($fields['name'] ?? ''));
        if ($name === '') {
            return null;
        }

        $key = Fold::key($name);
        if (array_key_exists($key, $this->vendors)) {
            return $this->vendors[$key];
        }

        $link   = ImportLinks::find(self::source(), QuickBooksVendors::LIST, $name);
        $vendor = $link !== null && !$link->isLeft() ? $link->target() : null;

        if (!$vendor instanceof Vendor) {
            $id     = $this->byName()[$key] ?? 0;
            $vendor = $id > 0 ? Vendor::find($id) : $this->byAlias($name);
        }

        return $this->vendors[$key] = $vendor instanceof Vendor && !$vendor->isDeleted() && !$vendor->isStaff() ? $vendor : null;
    }

    private function byAlias(string $name): ?Vendor
    {
        foreach ((new VendorAliasRepository())->findAllAliases() as $alias) {
            if ((string) $alias->match_kind === VendorAlias::MATCH_EXACT && Fold::same((string) $alias->pattern, $name)) {
                $vendor = Vendor::find((int) $alias->vendor_id);
                if ($vendor instanceof Vendor && !$vendor->isDraft()) {
                    return $vendor;
                }
            }
        }

        return null;
    }

    /** @return array<string, int> folded name => vendor id, a live vendor ahead of an archived one of the same name */
    private function byName(): array
    {
        if ($this->byName === null) {
            $this->byName = [];
            foreach ((new VendorRepository())->names() as $id => $name) {
                $this->byName[Fold::key($name)] ??= $id;
            }
        }

        return $this->byName;
    }
}
