<?php
// src/ImportExport/Move/QuickBooksInvoices.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\LedgerStart;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Model\InvoiceLineItem;
use TSSG\Works\Crm\Model\ResidentialClient;
use TSSG\Works\Crm\Repository\CreditNoteRepository;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\ResidentialClientRepository;
use TSSG\Works\Crm\Service\CreditNoteService;
use TSSG\Works\Crm\Service\InvoiceChaseService;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\ImportExport\Move\AbstractMoveCard;
use TSSG\Works\ImportExport\Move\Cells;
use TSSG\Works\ImportExport\Move\ImportLinks;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\ImportExport\Move\Question;
use TSSG\Works\ImportExport\Readers\ReportSheet;
use TSSG\Works\ImportExport\Readers\RowReader;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Model\ImportLink;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;

/**
 * The Unpaid invoices card of the move from QuickBooks
 * (IMPORT_EXPORT.md, The move): the accounts receivable aging detail,
 * read row by row.
 *
 * An Invoice row becomes an invoice of one line for what is still
 * owed, dated and due as QuickBooks has it, with no tax, marked as
 * sent with no email and held: no reminder and no late fee follows
 * it until a person turns them on (InvoiceChaseService). The line
 * reads "Balance from QuickBooks invoice 1042", which is all the
 * report says of it.
 *
 * A Credit Memo or a Payment with something still open is a credit
 * the customer holds, kept under a second list, credits, and brought
 * in by the person's choice for each: a payment as the client's
 * money; a credit memo as a goodwill credit, which comes off an
 * invoice and is never paid out, unless the person says the client
 * paid it; or left out, which is remembered. Nothing is applied to
 * an invoice and nobody is told. On a site with no credit notes each
 * is left out and remembered as one the site could not hold, so the
 * run's reminders pass over that client's invoices.
 *
 * A row is known by its number and its customer, since QuickBooks
 * lets a business reuse a number. Its customer is found through the
 * Customers card's record, then by name; a row whose customer Works
 * does not have, or has two of by that name with nothing to say
 * which, waits for Customers to be imported. Any other
 * row of the report, a journal entry on the account among them, is
 * listed and left out, and written down with its amount
 * (ImportLink::LEFT_UNREAD), so a card that sets the books beside
 * the report can name it under the figure it explains.
 *
 * The card keeps two lists and core counts a pass by outcome alone,
 * so its own views say what came in as what: invoices, and credits.
 * Check names every row it leaves out with the reason, and the result
 * says where each credit of the file went.
 */
final class QuickBooksInvoices extends AbstractMoveCard
{
    public const LIST         = 'invoices';
    public const LIST_CREDITS = 'credits';

    private const PANEL  = 'admin.modules.move.crm-move-invoices-panel';
    private const RESULT = 'admin.modules.move.crm-move-invoices-result';

    private const INVOICE = 'invoice';
    private const MEMO    = 'memo';
    private const PAYMENT = 'payment';

    /** A credit's choice, as the panel posts it. */
    public const CHOICE_GOODWILL = 'goodwill';
    public const CHOICE_MONEY    = 'money';
    public const CHOICE_LEAVE    = 'leave';

    /** Why the card leaves a row out, as the row report and Check's list say it. */
    private const NOTHING_OPEN = 'Nothing is open on it';
    private const BY_CHOICE    = 'Left out by choice';
    private const NO_CREDITS   = 'This site has no credit notes, so the credit stays out of Works';

    /** QuickBooks' transaction types, folded, => what the row is here. */
    private const TYPES = [
        'invoice'          => self::INVOICE,
        'credit memo'      => self::MEMO,
        'credit'           => self::MEMO,
        'payment'          => self::PAYMENT,
        'receive payment'  => self::PAYMENT,
        'received payment' => self::PAYMENT,
    ];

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
        return 'Unpaid invoices';
    }

    public static function order(): int
    {
        return 50;
    }

    public static function whatToExport(): string
    {
        return 'In QuickBooks Online: Reports, Accounts receivable aging detail, as of the day you stop using QuickBooks, then Export to Excel. '
            . 'In QuickBooks Desktop: Reports, Customers & Receivables, A/R Aging Detail, then Excel.';
    }

    public static function guide(): string
    {
        return 'reads the accounts receivable aging detail. Each unpaid invoice comes in as an invoice of one line, "Balance from QuickBooks invoice 1042", for what is still owed, dated and due as QuickBooks has it and marked as sent with no email. '
            . 'Reminders and late fees are held on every one until the button on the result is pressed, which reads Turn on reminders for 12 invoices with the run\'s own count and turns late fees on with them, or Turn on reminders and late fees on an invoice\'s own page; the run\'s button passes over a client who holds a credit that has not been used. '
            . 'Credit memos and unapplied payments in the same file are listed under Credits in this file with a choice each: a payment comes in as money the client paid; a credit memo comes in as a goodwill credit, which comes off an invoice and is never paid out, unless the person says the client paid it; or Leave out. Nothing is applied for them and no client is told. '
            . 'An invoice Works already has, by its number or by client, date and balance, is not added again. Any other row of the report, a journal entry on the account among them, is left out, and so is a row with nothing open; Check lists each row it leaves out with the reason. The report\'s own lines, a bucket heading or a subtotal, are no rows and are not counted. '
            . 'The page counts rows by outcome, so the section says how many of the rows imported are invoices and how many credits, and its result says which client holds each credit of the file. Clients who hold a credit are listed with that credit, one Works held before the move among them, beside the invoices of the run that wait for it. '
            . 'Import Customers first: a row whose customer Works does not have waits, and so does one whose customer\'s name two clients go by. Check lists each waiting row with what it waits for.';
    }

    /** Mark as Sent will not work without the name an invoice is issued under. */
    public static function blocked(): ?string
    {
        return Settings::companyName() === ''
            ? 'Set your Company Name first. An invoice is marked as sent as it comes in, and it is issued under that name.'
            : null;
    }

    public static function unblock(): array
    {
        return [
            'label' => 'Open Settings, Company',
            'url'   => admin_url('admin.php?page=tssg-settings&tab=company'),
        ];
    }

    public static function panel(): string
    {
        return self::PANEL;
    }

    public static function resultView(): string
    {
        return self::RESULT;
    }

    /**
     * On a later visit: the hold on the last run's invoices, for as
     * long as one of them is held, with the button that releases it.
     */
    public static function standingView(): string
    {
        $run = ImportLinks::latestRun(self::source(), self::LIST);

        return $run !== '' && InvoiceChaseService::heldOfRun($run) !== [] ? self::RESULT : '';
    }

    public static function standingData(): array
    {
        return self::holdData(ImportLinks::latestRun(self::source(), self::LIST));
    }

    /** What the result view is drawn with for a run, on any day. */
    public static function holdData(string $token): array
    {
        return self::holdSummary($token) + [
            'creditNotes'     => self::holdsCredits(),
            'unavailable'     => 0,
            'broughtInvoices' => 0,
            'broughtCredits'  => 0,
        ];
    }

    /**
     * Where the card stands, with its two lists told apart: "3
     * invoices and 1 credit imported, 2 left out, Nov 15, 2026".
     * Core's line adds the lists together, which reads as four
     * invoices beside a button that counts three.
     */
    public static function standing(): string
    {
        $counts   = ImportLinks::counts(self::source());
        $invoices = $counts[self::LIST] ?? [];
        $credits  = $counts[self::LIST_CREDITS] ?? [];
        $linked   = (int) ($invoices['linked'] ?? 0) + (int) ($credits['linked'] ?? 0);
        $left     = (int) ($invoices['left'] ?? 0) + (int) ($credits['left'] ?? 0);
        $made     = (int) ($invoices['created'] ?? 0);
        $credited = (int) ($credits['created'] ?? 0);

        if ($made + $credited + $linked + $left === 0) {
            return '';
        }

        $parts = [self::broughtAs($made, $credited) . ' imported'];
        if ($linked > 0) {
            $parts[] = number_format_i18n($linked) . ' matched to ' . ($linked === 1 ? 'one' : 'ones') . ' you had';
        }
        if ($left > 0) {
            $parts[] = number_format_i18n($left) . ' left out';
        }

        $last = max((string) ($invoices['last'] ?? ''), (string) ($credits['last'] ?? ''));
        if ($last !== '') {
            $parts[] = FormatUtils::date($last);
        }

        return implode(', ', $parts);
    }

    /** "3 invoices and 1 credit", "1 invoice": what a figure of rows imported is made of. */
    private static function broughtAs(int $invoices, int $credits): string
    {
        $said = number_format_i18n($invoices) . ($invoices === 1 ? ' invoice' : ' invoices');

        return $credits > 0
            ? $said . ' and ' . number_format_i18n($credits) . ($credits === 1 ? ' credit' : ' credits')
            : $said;
    }

    public static function checklist(): array
    {
        return [
            'invoices' => [
                'label'    => 'Unpaid invoices imported, with the credits beside them imported or left out',
                'complete' => self::standing() !== '',
                'order'    => 60,
            ],
        ];
    }

    /** An aging detail of receivables holds invoices, where one of payables holds bills. */
    public static function evidence(array $headers, array $samples, array $above = []): int
    {
        $at = array_search('type', self::mapHeaders($headers), true);
        if ($at === false) {
            return 0;
        }

        foreach ($samples as $cells) {
            if (isset(self::TYPES[Cells::header((string) ($cells[$at] ?? ''))])) {
                return 10;
            }
        }

        return 0;
    }

    // -- What the card's own views are drawn with

    /**
     * After a check: what the rows to import are, invoices and
     * credits; the credits the file holds, each with its choice;
     * every row left out, with why; and how many rows the books will
     * read as a sale or a credit of their own day.
     */
    public static function panelData(array $run): array
    {
        $credits = [];
        $left    = [];

        foreach ($run['notes'] as $note) {
            if (($note['kind'] ?? '') === 'credit') {
                $credits[] = $note;
            } elseif (($note['kind'] ?? '') === 'left') {
                $left[] = ['reason' => lcfirst((string) ($note['reason'] ?? ''))] + $note;
            }
        }

        $known = self::knownOf((array) ($run['state'] ?? []));
        $start = (string) ($known['start'] ?? '');

        return self::broughtOf($run) + [
            'credits'       => $credits,
            'memoCount'     => count(array_filter($credits, static fn(array $c): bool => ($c['what'] ?? '') === self::MEMO && empty($c['done']))),
            'creditNotes'   => self::holdsCredits(),
            'left'          => $left,
            'leftShown'     => array_slice($left, 0, 5),
            'leftMore'      => array_slice($left, 5),
            'unread'        => count(array_filter($left, static fn(array $row): bool => !empty($row['unread']))),
            'startDate'     => $start !== '' ? FormatUtils::date($start) : '',
            'afterInvoices' => (int) ($known['after'][self::INVOICE] ?? 0),
            'afterMemos'    => (int) ($known['after'][self::MEMO] ?? 0),
            'afterPayments' => (int) ($known['after'][self::PAYMENT] ?? 0),
        ];
    }

    /**
     * After a run: what came in as what, the invoices of it that are
     * still held, the clients who hold a credit beside one of them,
     * where each credit of the file went, and the credits the site
     * could not hold.
     */
    public static function resultData(array $run): array
    {
        $token = (string) ($run['token'] ?? '');

        return self::holdSummary($token) + self::broughtOf($run) + [
            'creditNotes' => self::holdsCredits(),
            'unavailable' => count(array_filter(
                $run['notes'],
                static fn(array $n): bool => ($n['kind'] ?? '') === 'credit' && ($n['why'] ?? '') === ImportLink::LEFT_UNAVAILABLE
            )),
        ];
    }

    /**
     * A pass's Imported figure, To import after a check, as what it is
     * made of. Core counts a row by its outcome and this card's rows
     * are of two lists, so four imported may be three invoices and a
     * credit. The credits are the ones the pass noted; the rest are
     * invoices.
     *
     * @return array{broughtInvoices: int, broughtCredits: int}
     */
    private static function broughtOf(array $run): array
    {
        $credits = count(array_filter(
            $run['notes'],
            static fn(array $n): bool => ($n['kind'] ?? '') === 'credit' && ($n['came'] ?? '') === self::BROUGHT
        ));

        return [
            'broughtInvoices' => max(0, (int) ($run['counters'][self::BROUGHT] ?? 0) - $credits),
            'broughtCredits'  => $credits,
        ];
    }

    /**
     * What stands of a run's hold, for the result and for the card on
     * a later day: how many of its invoices are still held; each
     * client who holds an unused credit beside one of them, with the
     * credits that make it up and the run's invoices that wait for
     * it; and where each credit of the run's file went.
     *
     * The invoices listed are the run's own. A client's older ones
     * are no part of what the run's button passes over, and listing
     * them read as if the move had brought them in.
     *
     * @return array{token: string, held: int, holders: list<array{client: string, credit: string, credits: list<array{said: string, url: string, amount: string, from: string}>, invoices: list<array{reference: string, url: string, balance: string}>}>, fileCredits: list<array{said: string, customer: string, went: string, reference: string, url: string}>}
     */
    public static function holdSummary(string $token): array
    {
        $held     = InvoiceChaseService::heldOfRun($token);
        $byClient = [];

        foreach ($held as $invoice) {
            $byClient[(int) $invoice->client_id][] = $invoice;
        }

        $holders = [];
        foreach ($byClient as $clientId => $invoices) {
            $credit = InvoiceChaseService::unusedCredit($clientId);
            if ($credit < 0.005) {
                continue;
            }

            $currency  = $invoices[0]->effectiveCurrency();
            $holders[] = [
                'client'   => (string) (AbstractClient::resolveById($clientId)?->title ?? ''),
                'credit'   => FormatUtils::currency($credit, $currency),
                'credits'  => self::creditsHeld($clientId, $currency),
                'invoices' => array_map(static fn(Invoice $owed): array => [
                    'reference' => (string) $owed->reference_number,
                    'url'       => $owed->adminEditUrl(),
                    'balance'   => $owed->formattedBalance(),
                ], $invoices),
            ];
        }

        return ['token' => $token, 'held' => count($held), 'holders' => $holders, 'fileCredits' => self::creditsOfRun($token)];
    }

    /**
     * The credits a client holds that have not been used, each as
     * what it is: one the move brought in reads as QuickBooks called
     * it, one Works held already says so, and one this site could not
     * hold is named from what its link carries. Together they are
     * InvoiceChaseService::unusedCredit().
     *
     * @return list<array{said: string, url: string, amount: string, from: string}>
     */
    private static function creditsHeld(int $clientId, string $currency): array
    {
        $credits = [];

        foreach ((new CreditNoteRepository())->findAvailable($clientId) as $credit) {
            $moved = array_filter(
                ImportLinks::forRecord($credit),
                static fn(ImportLink $link): bool => (string) $link->list === self::LIST_CREDITS && !$link->isLeft()
            ) !== [];

            $credits[] = [
                'said'   => (string) $credit->reference_number,
                'url'    => $credit->adminViewUrl(),
                'amount' => $credit->formattedAmount(),
                'from'   => $moved && trim((string) ($credit->reason ?? '')) !== ''
                    ? trim((string) $credit->reason)
                    : 'not from QuickBooks',
            ];
        }

        $client = AbstractClient::resolveById($clientId);
        foreach ($client ? ImportLinks::forRecord($client) : [] as $link) {
            $carried = $link->carried();

            if ((string) $link->list === self::LIST_CREDITS
                && $link->isLeft()
                && ($carried['why'] ?? '') === ImportLink::LEFT_UNAVAILABLE
            ) {
                $credits[] = [
                    'said'   => self::saidOfLink($link),
                    'url'    => '',
                    'amount' => FormatUtils::currency(abs((float) ($carried['amount'] ?? 0)), $currency),
                    'from'   => 'left out, since this site has no credit notes',
                ];
            }
        }

        return $credits;
    }

    /**
     * Where each credit of a run's file went, from the record of the
     * move: the credit note it became and the client who holds it, by
     * the name that client has in Works, or that it was left out and
     * why. A row of a kind the card does not read is no credit and is
     * passed over.
     *
     * @return list<array{said: string, customer: string, went: string, reference: string, url: string}>
     */
    private static function creditsOfRun(string $token): array
    {
        $out = [];

        foreach ($token !== '' ? ImportLinks::ofRun($token, self::LIST_CREDITS) : [] as $link) {
            $carried = $link->carried();
            $why     = (string) ($carried['why'] ?? '');

            if ($link->isForgotten() || ($link->isLeft() && $why === ImportLink::LEFT_UNREAD)) {
                continue;
            }

            $row = [
                'said'      => self::saidOfLink($link),
                'customer'  => self::customerOfLink($link),
                'went'      => '',
                'reference' => '',
                'url'       => '',
            ];

            if ($link->isLeft()) {
                $row['went'] = $why === ImportLink::LEFT_UNAVAILABLE
                    ? 'left out, since this site has no credit notes'
                    : 'left out, by your choice';
                $out[] = $row;
                continue;
            }

            $credit = $link->target();
            if (!$credit instanceof CreditNote) {
                $row['went'] = 'imported, and deleted since';
                $out[]       = $row;
                continue;
            }

            $holder = (string) (AbstractClient::resolveById((int) $credit->client_id)?->title ?? '') ?: 'its client';
            $kind   = $credit->isGoodwill() ? 'a goodwill credit' : "the client's money";

            $row['reference'] = (string) $credit->reference_number;
            $row['url']       = $credit->adminViewUrl();
            $row['went']      = $credit->formattedAmount() . ', ' . match ((string) $credit->status) {
                CreditNote::STATUS_APPLIED  => $kind . ', applied since to an invoice of ' . $holder,
                CreditNote::STATUS_REFUNDED => $kind . ', refunded since to ' . $holder,
                CreditNote::STATUS_VOIDED   => 'voided since',
                default                     => $kind . ', held by ' . $holder,
            };
            $out[]            = $row;
        }

        return $out;
    }

    /**
     * "Credit Memo 1055", "Payment of Nov 25, 2025": a credit's link
     * as QuickBooks called the row, read from the name the row is
     * known by (nameOf()), where a date and an amount stand in for a
     * number the row did not have.
     */
    private static function saidOfLink(ImportLink $link): string
    {
        $parts = array_map('trim', explode(' | ', (string) $link->external_name));
        if (count($parts) < 3) {
            return (string) $link->external_name;
        }

        return preg_match('/^(\d{4}-\d{2}-\d{2})(\s|$)/', $parts[1], $m)
            ? $parts[0] . ' of ' . FormatUtils::date($m[1])
            : $parts[0] . ' ' . $parts[1];
    }

    /** The customer a credit's link names: the last part of the name the row is known by. */
    private static function customerOfLink(ImportLink $link): string
    {
        $parts = array_map('trim', explode(' | ', (string) $link->external_name));

        return count($parts) >= 3 ? implode(' | ', array_slice($parts, 2)) : '';
    }

    /** Whether this site can hold a credit: the build carries credit notes and the license opens them. */
    private static function holdsCredits(): bool
    {
        return Access::available(Access::FEATURE_CREDIT_NOTES) && class_exists(CreditNoteService::class);
    }

    // -- Columns

    protected static function columns(): array
    {
        return [
            'date'         => 'Date',
            'type'         => 'Transaction Type',
            'num'          => 'Num',
            'name'         => 'Customer',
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
            'invoice no'       => 'num',
            'invoice number'   => 'num',
            'name'             => 'name',
            'customer name'    => 'name',
            'invoice date'     => 'date',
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

            return ['value' => $date, 'warning' => $date === null ? 'The date "' . trim($raw) . '" could not be read' : null];
        }

        if ($key === 'amount' || $key === 'open_balance') {
            $amount = Cells::amount($raw);

            return ['value' => $amount, 'warning' => $amount === null ? 'The amount "' . trim($raw) . '" could not be read' : null];
        }

        return parent::normalize($key, $raw);
    }

    // -- The loop's questions

    /**
     * Read before the first row: the Books start date, where books
     * are kept, and how many of the file's invoices and credits are
     * dated on or after it. Those reach the books as a sale, a
     * discount or a receipt of their own day and not as an opening
     * balance, which the person is told before anything is written.
     */
    protected function begin(RowReader $reader, array $mapping): array
    {
        $start = Apps::provider(LedgerStart::class)?->startDate();
        if ($start === null) {
            return ['start' => '', 'after' => []];
        }

        $at    = array_flip(array_filter($mapping));
        $after = [self::INVOICE => 0, self::MEMO => 0, self::PAYMENT => 0];

        for ($offset = 0; ; $offset += 500) {
            $rows = $reader->rows($offset, 500);

            foreach ($rows as $row) {
                $cells = (array) ($row['cells'] ?? []);
                $what  = self::TYPES[Cells::header((string) ($cells[$at['type'] ?? -1] ?? ''))] ?? '';
                $date  = Cells::date((string) ($cells[$at['date'] ?? -1] ?? ''));
                $open  = (float) (Cells::amount((string) ($cells[$at['open_balance'] ?? -1] ?? '')) ?? 0);

                if ($what !== '' && $date !== null && $date >= $start && abs($open) > 0.004) {
                    $after[$what]++;
                }
            }

            if (count($rows) < 500) {
                break;
            }
        }

        return ['start' => $start, 'after' => $after];
    }

    /**
     * An aging report lays out more than its transactions: each
     * bucket's heading ("Current", "1 - 30 days past due") and, in
     * some files, a subtotal with no label beside it. QuickBooks
     * Online puts a heading in a column the header leaves unnamed,
     * where the reader takes it for what it is. A report saved again,
     * or built by hand, has it under a column the header names, and
     * it reaches the card as a row with nothing to call it by. A
     * transaction fills at least two of its number, its type, its
     * customer and an amount; a line with one of them, or with none,
     * is the report's own and passes as an empty one does.
     */
    protected function isRow(array $fields): bool
    {
        $has = [
            trim((string) ($fields['num'] ?? '')) !== '',
            trim((string) ($fields['type'] ?? '')) !== '',
            trim((string) ($fields['name'] ?? '')) !== '',
            abs((float) ($fields['open_balance'] ?? 0)) >= 0.005 || abs((float) ($fields['amount'] ?? 0)) >= 0.005,
        ];

        return count(array_filter($has)) >= 2;
    }

    /**
     * What QuickBooks calls the row, its number and its customer; a
     * credit's date and amount where it has no number. An invoice is
     * its number and its customer alone.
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
            self::INVOICE => $name,
            ''            => trim((string) ($fields['type'] ?? '')) . ' | ' . $name,
            default       => self::called($what) . ' | ' . $name,
        };
    }

    protected function listOf(array $fields): string
    {
        return self::whatOf($fields) === self::INVOICE ? self::LIST : self::LIST_CREDITS;
    }

    /** A row that waits is listed as the report names it, with its customer: "Invoice 1042, Heron Dental". */
    protected function said(array $fields): string
    {
        $customer = trim((string) ($fields['name'] ?? ''));

        return self::saidOf($fields) . ($customer !== '' ? ', ' . $customer : '');
    }

    protected function leftOut(array $fields): ?string
    {
        $what = self::whatOf($fields);

        if ($what === '') {
            return abs((float) self::asWritten($fields)) < 0.005 ? self::NOTHING_OPEN : null;
        }

        if ((float) self::openOf($fields) < 0.005) {
            return self::NOTHING_OPEN;
        }

        return null;
    }

    /**
     * A row of a kind the card does not read, written down with its
     * amount; and a credit the person leaves out, or one this site
     * cannot hold, written down under its client, so a second run
     * leaves it out as well and the run's reminders know the client
     * holds it. A credit left out before stays out until the person
     * chooses otherwise.
     */
    protected function leaves(array $fields, ?ImportLink $link): ?array
    {
        $what = self::whatOf($fields);
        if ($what === self::INVOICE) {
            return null;
        }

        if ($what === '') {
            return [
                'record'  => $this->clientOf($fields) ?? new ResidentialClient(),
                'reason'  => self::notRead($fields),
                'carried' => array_filter([
                    'amount' => self::asWritten($fields),
                    'called' => trim((string) ($fields['type'] ?? '')),
                    'date'   => (string) ($fields['date'] ?? ''),
                    'why'    => ImportLink::LEFT_UNREAD,
                ], static fn(string $value): bool => $value !== ''),
            ];
        }

        $client = $this->clientOf($fields);
        if ($client === null) {
            return null;
        }

        $carried = [
            'amount' => self::openOf($fields),
            'called' => self::called($what),
            'date'   => (string) ($fields['date'] ?? ''),
        ];

        if (!self::holdsCredits()) {
            return [
                'record'  => $client,
                'reason'  => self::NO_CREDITS,
                'carried' => $carried + ['why' => ImportLink::LEFT_UNAVAILABLE],
            ];
        }

        $choice = (string) ($this->answer()['choice'] ?? '');
        $before = $link !== null && $link->isLeft() && ($link->carried()['why'] ?? '') === ImportLink::LEFT_CHOICE;

        if ($choice !== self::CHOICE_LEAVE && !($choice === '' && $before)) {
            return null;
        }

        return [
            'record'  => $client,
            'reason'  => self::BY_CHOICE,
            'carried' => $carried + ['why' => ImportLink::LEFT_CHOICE],
        ];
    }

    /**
     * A row waits while Works cannot say whose it is: its customer is
     * not here yet, or two clients go by that name and the record of
     * the move names neither. The Customers card settles both, and
     * the sentence says so, since the page lists a waiting row with
     * what it waits for. A row the report gives no customer is said
     * as that: no card can settle it.
     */
    protected function needs(array $fields): ?string
    {
        if ($this->clientOf($fields) !== null) {
            return null;
        }

        $name = trim((string) ($fields['name'] ?? ''));
        if ($name === '') {
            return 'The report names no customer on this row, so Works cannot tell whose it is';
        }

        return count(self::namesakes($name)) > 1
            ? 'Works has more than one client named ' . QuickBooksCustomers::worksName($name)
                . '. Import Customers first, so the right one is known'
            : 'Its customer is not in Works yet. Import Customers first, then check this file again';
    }

    protected function existing(array $fields): AbstractModel|Question|null
    {
        $client = $this->clientOf($fields);
        if ($client === null) {
            return null;
        }

        if (self::whatOf($fields) !== self::INVOICE) {
            return ($fields['date'] ?? '') !== ''
                ? (new CreditNoteRepository())->findStanding((int) $client->id, (string) $fields['date'], (float) self::openOf($fields))
                : null;
        }

        $repo = new InvoiceRepository();
        $num  = trim((string) ($fields['num'] ?? ''));

        // The number as a Works reference: what this site's own
        // QuickBooks export wrote there as the invoice's number.
        $byRef = $num !== '' ? $repo->findOneBy('reference_number', $num) : null;
        if ($byRef instanceof Invoice && (int) $byRef->client_id === (int) $client->id) {
            return $byRef;
        }

        return ($fields['date'] ?? '') !== ''
            ? $repo->findIssuedLike((int) $client->id, (string) $fields['date'], (float) self::openOf($fields))
            : null;
    }

    protected function create(array $fields, array &$warnings): ?AbstractModel
    {
        $client = $this->clientOf($fields);
        if ($client === null) {
            return null;
        }

        return self::whatOf($fields) === self::INVOICE
            ? $this->makeInvoice($client, $fields, $warnings)
            : $this->makeCredit($client, $fields, $warnings);
    }

    /** An invoice or a credit Works already had is left exactly as it is. */
    protected function fill(AbstractModel $record, array $fields, array &$warnings): bool
    {
        return false;
    }

    /**
     * For the card's panel: every row left out, with why, and the
     * credits, each with how it came out, which is what tells a
     * credit brought in from an invoice brought in.
     */
    protected function observe(array $fields, string $outcome, ?AbstractModel $record): void
    {
        $what = self::whatOf($fields);
        $open = $what === '' ? self::asWritten($fields) : self::openOf($fields);

        if ($outcome === self::LEFT) {
            $this->note('left', [
                'said'   => self::saidOf($fields),
                'name'   => (string) ($fields['name'] ?? ''),
                'amount' => abs((float) $open) >= 0.005 ? self::shown($open) : '',
                'reason' => self::whyLeft($fields, $record),
                'unread' => $what === '' && abs((float) $open) >= 0.005,
            ]);
        }

        if ($what === '' || $what === self::INVOICE || !in_array($outcome, [self::BROUGHT, self::LEFT, self::ALREADY, self::MATCHED], true)) {
            return;
        }
        if ($outcome === self::LEFT && (float) $open < 0.005) {
            return;
        }

        $link = $this->linkOf(self::LIST_CREDITS, $this->nameOf($fields));
        $left = $outcome === self::LEFT;

        $this->note('credit', [
            'what'   => $what,
            'called' => self::called($what),
            'num'    => (string) ($fields['num'] ?? ''),
            'client' => (string) ($fields['name'] ?? ''),
            'date'   => ($fields['date'] ?? '') !== '' ? FormatUtils::date((string) $fields['date']) : '',
            'amount' => self::shown($open),
            'came'   => $outcome,
            // In Works already: listed, with no choice left to make.
            'done'   => $outcome === self::ALREADY || $outcome === self::MATCHED,
            'choice' => $left ? self::CHOICE_LEAVE : ((string) ($this->answer()['choice'] ?? '') ?: self::defaultChoice($what)),
            'why'    => $left ? (string) (($link?->carried()['why'] ?? '') ?: (self::holdsCredits() ? ImportLink::LEFT_CHOICE : ImportLink::LEFT_UNAVAILABLE)) : '',
        ]);
    }

    /**
     * Why a row was left out. The loop hands observe() no reason, so
     * it is read from what the loop passed: no record where the row
     * was never the card's or its record is gone for good, the client
     * where leaves() answered, and the record itself where it is in
     * the trash.
     */
    private static function whyLeft(array $fields, ?AbstractModel $record): string
    {
        $what = self::whatOf($fields);

        if ($what === '') {
            return abs((float) self::asWritten($fields)) < 0.005 ? self::NOTHING_OPEN : self::notRead($fields);
        }

        if ((float) self::openOf($fields) < 0.005) {
            return self::NOTHING_OPEN;
        }

        if ($record instanceof AbstractClient) {
            return self::holdsCredits() ? self::BY_CHOICE : self::NO_CREDITS;
        }

        return $record !== null
            ? 'In the trash. Restore it there to have it back'
            : 'Imported before and since deleted';
    }

    // -- Making the records

    /**
     * One invoice, as the assistant's create action makes one, then
     * issued as dated with no email (InvoiceService::markSent()) and
     * held. The hold is set before it is marked as sent, so no
     * reminder is scheduled in between.
     */
    private function makeInvoice(AbstractClient $client, array $fields, array &$warnings): ?Invoice
    {
        $num   = trim((string) ($fields['num'] ?? ''));
        $issue = (string) ($fields['date'] ?? '') ?: current_time('Y-m-d');
        $said  = $num !== '' ? 'QuickBooks invoice ' . $num : 'QuickBooks invoice of ' . FormatUtils::date($issue);

        $invoice                  = new Invoice();
        $invoice->draft           = 1;
        $invoice->status          = Invoice::STATUS_UNSENT;
        $invoice->client_id       = (int) $client->id;
        $invoice->prepared_by     = get_current_user_id() ?: null;
        $invoice->title           = $said;
        $invoice->issue_date      = $issue;
        $invoice->due_date_preset = 'custom';
        $invoice->due_date        = (string) ($fields['due_date'] ?? '') ?: $issue;
        $invoice->tax_rate        = 0;
        $invoice->tax_rate_ref    = null;
        $invoice->chase_held      = 1;
        $invoice->public_token    = $invoice->generatePublicToken();

        if (!$invoice->save()) {
            return null;
        }

        $line                    = new InvoiceLineItem();
        $line->invoice_id        = (int) $invoice->id;
        $line->title             = 'Balance from ' . $said;
        $line->use_quantity_rate = 0;
        $line->amount            = self::openOf($fields);
        $line->taxable           = 0;
        $line->sort_order        = 0;
        $line->save();

        InvoiceService::recomputeTotals($invoice);
        $invoice = Invoice::find((int) $invoice->id) ?: $invoice;

        $sent = InvoiceService::markSent($invoice);
        if (empty($sent['success'])) {
            // Left as it is, unsent and held, for the person to finish.
            $warnings[] = 'Made, but not marked as sent: ' . ($sent['message'] ?? 'the invoice could not be issued');
        }

        ActivityLog::recordAdmin(
            $invoice,
            InvoiceActivityLog::ACTION_BROUGHT_IN,
            'Imported from QuickBooks. Reminders and late fees are held.',
            ['links' => InvoiceService::invoiceAndClientLinks($invoice, $client)]
        );

        return Invoice::find((int) $invoice->id) ?: $invoice;
    }

    /**
     * One credit note for what is still open, by the row's choice: a
     * payment as the client's money, a credit memo as a goodwill
     * credit unless the person vouched that the client paid it. It
     * arose the day QuickBooks says, has no source invoice, and is
     * announced to nobody.
     */
    private function makeCredit(AbstractClient $client, array $fields, array &$warnings): ?CreditNote
    {
        $what   = self::whatOf($fields);
        $num    = trim((string) ($fields['num'] ?? ''));
        $date   = (string) ($fields['date'] ?? '');
        $choice = (string) ($this->answer()['choice'] ?? '') ?: self::defaultChoice($what);
        $on     = $date !== '' ? ' of ' . FormatUtils::date($date) : '';

        $kind = match (true) {
            $what === self::PAYMENT           => CreditNote::SOURCE_PAYMENT,
            $choice === self::CHOICE_MONEY    => null,
            default                           => CreditNote::SOURCE_GOODWILL,
        };

        $said = $what === self::PAYMENT
            ? 'QuickBooks payment' . ($num !== '' ? ' ' . $num : '') . $on
            : 'QuickBooks credit memo' . ($num !== '' ? ' ' . $num : $on);

        $credit = CreditNoteService::issue(
            (int) $client->id,
            (float) self::openOf($fields),
            null,
            $said,
            notifyClient: false,
            sourceKind: $kind,
            notify: false,
            issuedOn: $date !== '' ? $date : null
        );

        if (!$credit instanceof CreditNote) {
            return null;
        }

        ActivityLog::recordAdmin(
            $credit,
            ActivityLog::ACTION_CREATED,
            'Imported from QuickBooks: ' . lcfirst(self::called($what)) . ($num !== '' ? ' ' . $num : '') . $on . '.'
                . ($credit->isGoodwill() ? ' ' . CreditNote::GOODWILL_LINE : '')
        );

        return $credit;
    }

    // -- Reading a row

    /** invoice, memo or payment; '' for a row of any other type. */
    private static function whatOf(array $fields): string
    {
        return self::TYPES[Cells::header((string) ($fields['type'] ?? ''))] ?? '';
    }

    private static function called(string $what): string
    {
        return $what === self::PAYMENT ? 'Payment' : 'Credit Memo';
    }

    /**
     * "Invoice 1040", "Journal Entry J-7", "Payment of Nov 25, 2025":
     * the row as the report names it. One the report gives no type is
     * said by its number, "Number 1040", else by its day.
     */
    private static function saidOf(array $fields): string
    {
        $type = trim((string) ($fields['type'] ?? ''));
        $num  = trim((string) ($fields['num'] ?? ''));
        $date = (string) ($fields['date'] ?? '');

        if ($type === '') {
            return $num !== '' ? 'Number ' . $num : 'A row' . ($date !== '' ? ' of ' . FormatUtils::date($date) : '');
        }

        return $type . ($num !== '' ? ' ' . $num : ($date !== '' ? ' of ' . FormatUtils::date($date) : ''));
    }

    /** Why a row that is neither an invoice nor a credit is left out. */
    private static function notRead(array $fields): string
    {
        $type = trim((string) ($fields['type'] ?? ''));

        return $type !== ''
            ? 'A ' . $type . ' is not imported'
            : 'The report gives it no transaction type, so it is not imported';
    }

    private static function defaultChoice(string $what): string
    {
        return $what === self::PAYMENT ? self::CHOICE_MONEY : self::CHOICE_GOODWILL;
    }

    /**
     * What is still open on the row as a positive amount: a credit's
     * is written negative on the report, an invoice's positive.
     */
    private static function openOf(array $fields): string
    {
        $open = (float) ($fields['open_balance'] ?? 0);
        $what = self::whatOf($fields);

        // An invoice the customer overpaid shows a negative balance and owes nothing.
        if ($what === self::INVOICE) {
            return number_format(max($open, 0), 2, '.', '');
        }

        return number_format(abs($open), 2, '.', '');
    }

    /**
     * What is open on a row the card does not read, with the sign the
     * report gives it: above zero is more owed by the customer.
     */
    private static function asWritten(array $fields): string
    {
        return number_format((float) (($fields['open_balance'] ?? '') !== '' ? $fields['open_balance'] : ($fields['amount'] ?? 0)), 2, '.', '');
    }

    private static function shown(string $amount): string
    {
        return FormatUtils::currency((float) $amount, Settings::string('default_currency', 'USD'));
    }

    /**
     * The client a row's customer is: the one the Customers card's
     * record holds under that name, else the one client of exactly
     * that name. Null for a customer Works does not have, or has only
     * in the trash, and for a name two clients go by where the record
     * names neither: the older of the two is a guess, and a wrong one
     * files a customer's invoices under somebody else.
     */
    private function clientOf(array $fields): ?AbstractClient
    {
        $name = trim((string) ($fields['name'] ?? ''));
        if ($name === '') {
            return null;
        }

        $link   = ImportLinks::find(self::source(), QuickBooksCustomers::LIST, $name);
        $client = $link !== null && !$link->isLeft() ? $link->target() : null;

        if ($client instanceof AbstractClient) {
            return $client->isDeleted() ? null : $client;
        }

        $named = self::namesakes($name);

        return count($named) === 1 ? $named[0] : null;
    }

    /**
     * The clients who go by exactly a customer's name, as it reads in
     * Works. An unfinished record beside a kept one is no second
     * client: the cleanup takes it within a day.
     *
     * @return AbstractClient[]
     */
    private static function namesakes(string $name): array
    {
        $all  = (new ResidentialClientRepository())->findByExactName(QuickBooksCustomers::worksName($name));
        $kept = array_values(array_filter($all, static fn(AbstractClient $client): bool => !$client->isDraft()));

        return $kept !== [] ? $kept : $all;
    }
}
