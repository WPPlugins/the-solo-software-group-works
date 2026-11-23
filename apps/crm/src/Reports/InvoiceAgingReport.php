<?php
// src/Reports/InvoiceAgingReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\ResidentialClientRepository;
use TSSG\Works\Reports\AbstractReport;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Utils\Money;

/**
 * Unpaid Invoices by Age (the Books repo's modules/reports.md 10;
 * Invoice Aging until the review of 13 November 2026, and still that
 * in its key and class): what is owed today, a client a row, by how
 * far past its due date each invoice is. It reads InvoiceRepository::agingRows(), every issued
 * invoice with a balance left, and counts the days as
 * Invoice::isOverdue() and the invoice list's Due filter count them:
 * on the site's clock, an invoice with no due date not yet due.
 *
 * It is read as of today and takes no date: an invoice keeps its
 * balance as it stands, not as it stood. A client's row opens the
 * invoice list for that client, a figure the list for that client
 * and bucket, and a bucket's total the list for the bucket. With
 * Books, Accounts Receivable Aging is the same question asked of the
 * ledger, on any date.
 *
 * However many invoices are open, the report is one read and one row
 * a client. The screen draws the SCREEN_CLIENTS who owe the most and
 * sums the others in one row, so the rows still add up to the total;
 * the download carries every client.
 */
final class InvoiceAgingReport extends CrmReport
{
    /** How many clients the screen draws, the most owed first. */
    private const SCREEN_CLIENTS = 500;

    /** A bucket's heading, shorter than the Due filter's words for it. */
    private const HEADINGS = [
        Invoice::DUE_NOT_DUE => 'Not yet due',
        Invoice::DUE_1_30    => '1 to 30 days',
        Invoice::DUE_31_60   => '31 to 60',
        Invoice::DUE_61_90   => '61 to 90',
        Invoice::DUE_OVER_90 => 'Over 90 days',
    ];

    public static function key(): string
    {
        return 'crm_invoice_aging';
    }

    public static function title(): string
    {
        return 'Unpaid Invoices by Age';
    }

    public static function icon(): string
    {
        return 'report-aging';
    }

    public static function description(): string
    {
        return 'What each client owes today, by how far past due it is.';
    }

    public static function group(): string
    {
        return self::GROUP_SALES;
    }

    public static function capability(): string
    {
        return Access::CAP_CORE;
    }

    public static function period(): string
    {
        return AbstractReport::PERIOD_NONE;
    }

    public static function chart(): ?string
    {
        return 'bars';
    }

    public static function aiRows(): int
    {
        return 50;
    }

    protected static function reads(): array
    {
        return [InvoiceRepository::class, ResidentialClientRepository::class];
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $zero    = self::zero($request);
        $today   = $request->to;
        $empty   = array_fill_keys(array_keys(self::HEADINGS), $zero);
        $clients = [];

        foreach ((new InvoiceRepository())->agingRows() as $invoice) {
            $id                         = $invoice['client_id'];
            $clients[$id]             ??= ['name' => $invoice['client'] !== '' ? $invoice['client'] : 'Client ' . $id, 'buckets' => $empty, 'invoices' => 0];
            $bucket                     = self::bucketOf($invoice['due_date'], $today);
            $clients[$id]['buckets'][$bucket] = $clients[$id]['buckets'][$bucket]->plus(self::money($invoice['balance'], $request));
            $clients[$id]['invoices']++;
        }

        // The most owed first; a name settles a tie.
        uasort($clients, static function (array $a, array $b): int {
            $byTotal = self::sum($b['buckets'])->minor() <=> self::sum($a['buckets'])->minor();

            return $byTotal !== 0 ? $byTotal : strnatcasecmp($a['name'], $b['name']);
        });

        $shown    = $request->full ? count($clients) : min(count($clients), self::SCREEN_CLIENTS);
        $rows     = [];
        $totals   = $empty;
        $rest     = $empty;
        $invoices = 0;
        $drawn    = 0;
        foreach ($clients as $id => $client) {
            $invoices += $client['invoices'];
            foreach ($client['buckets'] as $bucket => $owed) {
                $totals[$bucket] = $totals[$bucket]->plus($owed);
            }

            if ($drawn >= $shown) {
                foreach ($client['buckets'] as $bucket => $owed) {
                    $rest[$bucket] = $rest[$bucket]->plus($owed);
                }
                continue;
            }

            $list  = admin_url('admin.php?page=tssg-invoices-list&client_id=' . $id);
            $cells = ['client' => $client['name'], 'total' => self::sum($client['buckets'])->toDecimal()];
            $row   = new ReportRow('detail', $cells, $list);

            foreach ($client['buckets'] as $bucket => $owed) {
                if (!$owed->isZero()) {
                    $row->cells[$bucket] = $owed->toDecimal();
                    $row->links[$bucket] = $list . '&due_range=' . $bucket;
                }
            }
            $rows[] = $row;
            $drawn++;
        }

        $others = count($clients) - $drawn;
        if ($others > 0) {
            $row = new ReportRow('detail', ['client' => number_format_i18n($others) . ' more clients', 'total' => self::sum($rest)->toDecimal()]);
            foreach ($rest as $bucket => $owed) {
                if (!$owed->isZero()) {
                    $row->cells[$bucket] = $owed->toDecimal();
                }
            }
            $rows[] = $row;
        }

        $owed    = self::sum($totals);
        $pastDue = $owed->minus($totals[Invoice::DUE_NOT_DUE]);
        $series  = [];
        $opens   = [];

        if ($rows !== []) {
            $total = new ReportRow('total', ['client' => 'Total', 'total' => $owed->toDecimal()]);
            foreach ($totals as $bucket => $sum) {
                $total->cells[$bucket] = $sum->toDecimal();
                if (!$sum->isZero()) {
                    $total->links[$bucket]            = admin_url('admin.php?page=tssg-invoices-list&due_range=' . $bucket);
                    $opens[self::HEADINGS[$bucket]]   = $total->links[$bucket];
                }
            }
            $rows[] = $total;
        }
        foreach (self::HEADINGS as $bucket => $heading) {
            $series[$heading] = $totals[$bucket]->toDecimal();
        }

        $columns = [new ReportColumn('client', 'Client')];
        foreach (self::HEADINGS as $bucket => $heading) {
            $columns[] = new ReportColumn($bucket, $heading, 'money', 'right');
        }
        $columns[] = new ReportColumn('total', 'Total', 'money', 'right');

        return new ReportResult(
            columns: $columns,
            rows: $rows,
            totals: ['total' => $owed->toDecimal()],
            chart: $owed->isZero() ? [] : ['Owed' => $series],
            notes: array_merge(
                ['As of today: ' . number_format_i18n($invoices) . ($invoices === 1 ? ' invoice' : ' invoices') . ' sent and not yet paid in full. Days are counted past the due date, and an invoice with no due date is not yet due.'],
                $others > 0 ? ['Showing the ' . number_format_i18n($drawn) . ' clients who owe the most, of ' . number_format_i18n(count($clients)) . '. The others are one row, and the download carries every client.'] : []
            ),
            figures: [
                ['label' => 'Total owed', 'value' => $owed->toDecimal(), 'tone' => 'gold'],
                ['label' => 'Past due', 'value' => $pastDue->toDecimal(), 'tone' => $pastDue->isZero() ? 'grey' : 'red'],
                ['label' => self::HEADINGS[Invoice::DUE_OVER_90], 'value' => $totals[Invoice::DUE_OVER_90]->toDecimal(), 'tone' => $totals[Invoice::DUE_OVER_90]->isZero() ? 'grey' : 'red'],
            ],
            chartOptions: ['horizontal' => true, 'palette' => 'ordinal', 'type' => 'money', 'links' => $opens],
        );
    }

    /** The bucket an invoice sits in on a day, as the invoice list's Due filter sorts it. */
    public static function bucketOf(?string $dueDate, string $today): string
    {
        if ($dueDate === null || $dueDate === '' || $dueDate >= $today) {
            return Invoice::DUE_NOT_DUE;
        }

        $days = (int) (new \DateTimeImmutable($dueDate))->diff(new \DateTimeImmutable($today))->days;

        return match (true) {
            $days <= 30 => Invoice::DUE_1_30,
            $days <= 60 => Invoice::DUE_31_60,
            $days <= 90 => Invoice::DUE_61_90,
            default     => Invoice::DUE_OVER_90,
        };
    }

    /** @param array<string, Money> $buckets */
    private static function sum(array $buckets): Money
    {
        $sum = null;
        foreach ($buckets as $money) {
            $sum = $sum === null ? $money : $sum->plus($money);
        }

        return $sum;
    }
}
