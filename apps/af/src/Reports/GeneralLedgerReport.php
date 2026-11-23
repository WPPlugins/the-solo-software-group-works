<?php
// src/Reports/GeneralLedgerReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * Every journal line in a window for one account or all (REPORTS.md
 * 3.5, modules/reports.md 10): under each account the balance the
 * window opens on, then each line with its entry, its date, the
 * document that posted it, the debit, the credit and the balance
 * after it, on the side the account grows on. Narrowed by account,
 * client, job, vendor and the kind of entry. An entry opens its own
 * page and a document its own.
 *
 * This is the book, so it has one basis and lists the year-end
 * closes like any other entry; the statements are what leave them
 * out. On screen it draws the first SCREEN_LINES lines and says how
 * many there are. A download carries every line, flat: no account
 * headings, the account on each row.
 */
final class GeneralLedgerReport extends BooksReport
{
    public static function key(): string
    {
        return 'af_general_ledger';
    }

    public static function title(): string
    {
        return 'General Ledger';
    }

    public static function icon(): string
    {
        return 'book';
    }

    public static function description(): string
    {
        return 'Every line posted to each account, with a running balance.';
    }

    public static function group(): string
    {
        return self::GROUP_ACCOUNTING;
    }

    public static function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    public static function filters(): array
    {
        return [
            'account' => ['label' => 'Account', 'placeholder' => 'All accounts', 'options' => [self::class, 'accountOptions']],
            'client'  => ['label' => 'Client', 'placeholder' => 'All clients', 'options' => [self::class, 'clientOptions']],
            'job'     => ['label' => 'Job', 'placeholder' => 'All jobs', 'options' => [self::class, 'jobOptions']],
            'vendor'  => ['label' => 'Vendor', 'placeholder' => 'All vendors', 'options' => [self::class, 'vendorOptions']],
            'kind'    => ['label' => 'Entry type', 'placeholder' => 'All types', 'options' => JournalEntry::KIND_LABELS],
        ];
    }

    // -- The filters' options

    /** @return array<string, string> account id => label, in the chart's order */
    public static function accountOptions(): array
    {
        $options = [];
        foreach ((new AccountRepository())->chartOrder() as $row) {
            $options[(string) $row['account']->id] = self::accountLabel($row['account']);
        }

        return $options;
    }

    /** @return array<string, string> */
    public static function clientOptions(): array
    {
        $names = ReportNames::clients(self::used()['clients']);
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return array_combine(array_map('strval', array_keys($names)), array_values($names));
    }

    /** @return array<string, string> */
    public static function jobOptions(): array
    {
        $names = ReportNames::jobs(self::used()['jobs']);
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return array_combine(array_map('strval', array_keys($names)), array_values($names));
    }

    /** @return array<string, string> */
    public static function vendorOptions(): array
    {
        $names = ReportNames::vendors(self::used()['vendors']);
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return array_combine(array_map('strval', array_keys($names)), array_values($names));
    }

    /** The clients, jobs and vendors the journal names, read once: the toolbar and the request both ask every filter. */
    private static function used(): array
    {
        static $used = null;

        return $used ??= (new LedgerQuery())->dimensionsUsed();
    }

    // -- The dataset

    public function dataset(ReportRequest $request): ReportResult
    {
        $ledger   = new LedgerQuery();
        $accounts = [];
        foreach ($this->accounts() as $row) {
            $accounts[(int) $row['account']->id] = $row['account'];
        }

        $where = array_filter([
            'account' => (int) ($request->filters['account'] ?? 0),
            'client'  => (int) ($request->filters['client'] ?? 0),
            'job'     => (int) ($request->filters['job'] ?? 0),
            'vendor'  => (int) ($request->filters['vendor'] ?? 0),
            'kind'    => (string) ($request->filters['kind'] ?? ''),
        ]);

        $read    = $ledger->lines($request->from, $request->to, array_keys($accounts), $where, $request->full ? null : self::SCREEN_LINES);
        $zero    = self::zero($request);
        $rows    = [];
        $debits  = $zero;
        $credits = $zero;

        // Group the lines under their accounts, in the order they came.
        $byAccount = [];
        foreach ($read['lines'] as $line) {
            $byAccount[$line['account_id']][] = $line;
        }

        // An account with an opening balance and no line in the window
        // still belongs to a ledger read whole; a narrowed or cut one
        // lists only the accounts it has lines for.
        $listed = array_keys($byAccount);
        if ($read['count'] === count($read['lines'])) {
            $listed = array_values(array_filter(array_keys($accounts), static fn(int $id): bool => isset($byAccount[$id]) || isset($read['opening'][$id])));
        }

        foreach ($listed as $accountId) {
            $account = $accounts[$accountId] ?? null;
            if (!$account instanceof Account) {
                continue;
            }

            $label   = self::accountLabel($account);
            $sign    = $account->hasDebitBalance() ? 1 : -1;
            $running = $read['opening'][$accountId] ?? $zero;
            $inDebit = $zero;
            $inCred  = $zero;
            $opening = $sign === 1 ? $running : $running->negate();

            if (!$request->full) {
                $rows[] = new ReportRow('header', ['entry' => $label]);
            }
            $rows[] = new ReportRow('detail', $this->cells($request, $label, [
                'entry'   => 'Opening balance',
                'date'    => $request->from,
                'balance' => $opening->toDecimal(),
            ]), '', 1);

            foreach ($byAccount[$accountId] ?? [] as $line) {
                $running = $running->plus($line['debit'])->minus($line['credit']);
                $inDebit = $inDebit->plus($line['debit']);
                $inCred  = $inCred->plus($line['credit']);

                $row = new ReportRow('detail', $this->cells($request, $label, [
                    'entry'       => $line['reference'],
                    'date'        => $line['date'],
                    'description' => self::describe($line),
                    'source'      => $line['source_reference'] !== '' ? $line['source_reference'] : Posting::sourceLabelFor($line['source_type'] !== '' ? $line['source_type'] : 'manual'),
                    'debit'       => $line['debit']->isZero() ? null : $line['debit']->toDecimal(),
                    'credit'      => $line['credit']->isZero() ? null : $line['credit']->toDecimal(),
                    'balance'     => ($sign === 1 ? $running : $running->negate())->toDecimal(),
                ]), admin_url('admin.php?page=tssg-journal-view&id=' . $line['entry_id']), 1);

                $document = Posting::documentUrl($line['source_type'], $line['source_id'], $line['source_reference']);
                if ($document !== '') {
                    $row->links['source'] = $document;
                }
                $rows[] = $row;
            }

            $rows[] = new ReportRow('subtotal', $this->cells($request, $label, [
                'entry'   => 'Total, ' . $label,
                'debit'   => $inDebit->toDecimal(),
                'credit'  => $inCred->toDecimal(),
                'balance' => ($sign === 1 ? $running : $running->negate())->toDecimal(),
            ]));

            $debits  = $debits->plus($inDebit);
            $credits = $credits->plus($inCred);
        }

        $notes = ['Year-end closing entries are listed here like any other entry; the statements leave them out.'];
        if ($read['count'] > count($read['lines'])) {
            $notes[] = 'Showing the first ' . number_format_i18n(count($read['lines'])) . ' of ' . number_format_i18n($read['count'])
                . ' lines. Download the CSV for every line, or narrow the dates or the filters.';
        }

        $columns = [
            new ReportColumn('entry', 'Entry'),
            new ReportColumn('date', 'Date', 'date'),
            new ReportColumn('description', 'Description'),
            new ReportColumn('source', 'Source'),
            new ReportColumn('debit', 'Debit', 'money', 'right'),
            new ReportColumn('credit', 'Credit', 'money', 'right'),
            new ReportColumn('balance', 'Balance', 'money', 'right'),
        ];
        if ($request->full) {
            array_unshift($columns, new ReportColumn('account', 'Account'));
        }

        return new ReportResult(
            columns: $columns,
            rows: $rows,
            totals: ['debit' => $debits->toDecimal(), 'credit' => $credits->toDecimal()],
            notes: $notes,
            figures: [
                ['label' => 'Lines', 'value' => (string) $read['count'], 'type' => 'count'],
                ['label' => 'Debits', 'value' => $debits->toDecimal()],
                ['label' => 'Credits', 'value' => $credits->toDecimal()],
            ],
        );
    }

    /**
     * A row's cells: on screen as given, in a download with the
     * account in front, since a flat file has no heading to say it.
     *
     * @param  array<string, ?string> $cells
     * @return array<string, ?string>
     */
    private function cells(ReportRequest $request, string $account, array $cells): array
    {
        return $request->full ? ['account' => $account] + $cells : $cells;
    }

    /** The line's own words, else its entry's memo; the day it was meant for where the lock date moved it. */
    private static function describe(array $line): string
    {
        $text = trim((string) $line['description']) !== '' ? (string) $line['description'] : (string) $line['memo'];

        if ($line['original_date'] !== null && $line['original_date'] !== $line['date']) {
            $text .= ' (dated ' . FormatUtils::date((string) $line['original_date']) . ', moved past the lock date)';
        }

        return $text;
    }
}
