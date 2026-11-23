<?php
// src/Reports/PaymentsReceivedReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Crm\Repository\ResidentialClientRepository;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Utils\Money;

/**
 * Payments Received (the Books repo's modules/reports.md 10): the
 * money clients paid over a period, a month a row: what came through
 * Stripe, what was recorded by hand, what was refunded, and the net.
 * It reads PaymentRepository::receivedByMonth(), the completed
 * payments and refunds by the month each was paid.
 *
 * Show by turns the same money a client a row
 * (PaymentRepository::receivedByClient()): how many payments each
 * made and the same four figures, the most received first, a row
 * opening that client's invoices. The two views of one period add up
 * to the same totals. By client the screen draws the SCREEN_CLIENTS
 * who paid the most and sums the others in one row; the download
 * carries every client.
 *
 * A payment's method is stripe or other and nothing finer, so the
 * split is those two and not check against cash. The report is named
 * for what it counts: Receipts is already the name of the documents
 * behind the Invoices page's pill, which is where a month's row
 * leads.
 */
final class PaymentsReceivedReport extends CrmReport
{
    /** How many months the chart draws; a longer window keeps its table. */
    private const CHART_MONTHS = 24;

    /** How many clients the screen draws by client, the most received first. */
    private const SCREEN_CLIENTS = 500;

    /** The Show by filter's other answer; a month a row needs none. */
    private const BY_CLIENT = 'client';

    /** The notes both views carry, after the one that says how each is counted. */
    private const SHARED_NOTES = [
        'A payment is counted whole, with the tax its invoice charged, and a deposit counts when it was paid, so these figures are money in and not sales.',
        'Recorded by hand is every payment entered on an invoice: a check, cash, a transfer. The CRM keeps no finer method.',
    ];

    public static function key(): string
    {
        return 'crm_payments_received';
    }

    public static function title(): string
    {
        return 'Payments Received';
    }

    public static function icon(): string
    {
        return 'report-flow';
    }

    public static function description(): string
    {
        return 'What clients paid, by month or by client, through Stripe and by hand, less refunds.';
    }

    public static function group(): string
    {
        return self::GROUP_SALES;
    }

    public static function capability(): string
    {
        return Access::CAP_CORE;
    }

    public static function chart(): ?string
    {
        return 'stacked';
    }

    public static function aiRows(): int
    {
        return 36;
    }

    public static function filters(): array
    {
        return [
            'by' => ['label' => 'Show by', 'placeholder' => 'Month', 'options' => [self::BY_CLIENT => 'Client']],
        ];
    }

    protected static function reads(): array
    {
        return [PaymentRepository::class, InvoiceRepository::class, ResidentialClientRepository::class];
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        return ($request->filters['by'] ?? '') === self::BY_CLIENT
            ? $this->byClient($request)
            : $this->byMonth($request);
    }

    // -- A month a row

    private function byMonth(ReportRequest $request): ReportResult
    {
        $zero    = self::zero($request);
        $byMonth = [];
        foreach ((new PaymentRepository())->receivedByMonth($request->from, $request->to) as $line) {
            $byMonth[$line['month']] = $line;
        }

        $receipts = admin_url('admin.php?page=tssg-invoice-receipts');
        $totals   = ['stripe' => $zero, 'other' => $zero, 'refunded' => $zero, 'net' => $zero];
        $rows     = [];
        $series   = ['Through Stripe' => [], 'Recorded by hand' => [], 'Refunded' => []];

        foreach (self::monthsOf($request->from, $request->to) as $month) {
            $stripe   = self::money($byMonth[$month]['stripe'] ?? '0', $request);
            $other    = self::money($byMonth[$month]['other'] ?? '0', $request);
            $refunded = self::money($byMonth[$month]['refunded'] ?? '0', $request);
            $net      = $stripe->plus($other)->minus($refunded);
            $label    = self::monthLabel($month);

            $rows[] = new ReportRow('detail', [
                'month'    => $label,
                'stripe'   => $stripe->toDecimal(),
                'other'    => $other->toDecimal(),
                'refunded' => $refunded->toDecimal(),
                'net'      => $net->toDecimal(),
            ], $receipts);

            $totals['stripe']   = $totals['stripe']->plus($stripe);
            $totals['other']    = $totals['other']->plus($other);
            $totals['refunded'] = $totals['refunded']->plus($refunded);
            $totals['net']      = $totals['net']->plus($net);

            // A refund is money out: it stacks below the line.
            $series['Through Stripe'][$label]   = $stripe->toDecimal();
            $series['Recorded by hand'][$label] = $other->toDecimal();
            $series['Refunded'][$label]         = $refunded->negate()->toDecimal();
        }

        $received = $totals['stripe']->plus($totals['other']);
        $rows[]   = new ReportRow('total', ['month' => 'Total'] + array_map(static fn($sum): string => $sum->toDecimal(), $totals));

        $months = count($rows) - 1;
        $drawn  = $months >= 2 && $months <= self::CHART_MONTHS && !($received->isZero() && $totals['refunded']->isZero());
        if ($totals['refunded']->isZero()) {
            unset($series['Refunded']);
        }

        return new ReportResult(
            columns: [
                new ReportColumn('month', 'Month'),
                new ReportColumn('stripe', 'Through Stripe', 'money', 'right'),
                new ReportColumn('other', 'Recorded by hand', 'money', 'right'),
                new ReportColumn('refunded', 'Refunded', 'money', 'right'),
                new ReportColumn('net', 'Net', 'money', 'right'),
            ],
            rows: $rows,
            totals: ['net' => $totals['net']->toDecimal()],
            chart: $drawn ? $series : [],
            notes: array_merge(
                ['Completed payments and refunds, each in the month it was paid. A payment still pending or one that failed is not counted.'],
                self::SHARED_NOTES
            ),
            figures: self::figures($received, $totals['refunded'], $totals['net']),
            chartOptions: ['type' => 'money', 'palette' => 'categorical'],
        );
    }

    // -- A client a row

    private function byClient(ReportRequest $request): ReportResult
    {
        $zero    = self::zero($request);
        $clients = [];

        foreach ((new PaymentRepository())->receivedByClient($request->from, $request->to) as $line) {
            $stripe   = self::money($line['stripe'], $request);
            $other    = self::money($line['other'], $request);
            $refunded = self::money($line['refunded'], $request);

            $clients[] = [
                'id'       => $line['client_id'],
                'name'     => $line['client'] !== '' ? $line['client'] : ($line['client_id'] > 0 ? 'Client ' . $line['client_id'] : 'No client'),
                'payments' => $line['payments'],
                'stripe'   => $stripe,
                'other'    => $other,
                'refunded' => $refunded,
                'net'      => $stripe->plus($other)->minus($refunded),
            ];
        }

        // The most received first; a name settles a tie.
        usort($clients, static function (array $a, array $b): int {
            $byNet = $b['net']->minor() <=> $a['net']->minor();

            return $byNet !== 0 ? $byNet : strnatcasecmp($a['name'], $b['name']);
        });

        $shown  = $request->full ? count($clients) : min(count($clients), self::SCREEN_CLIENTS);
        $sums   = ['stripe' => $zero, 'other' => $zero, 'refunded' => $zero, 'net' => $zero];
        $totals = $sums;
        $rest   = $sums;
        $count  = 0;
        $more   = 0;
        $rows   = [];

        foreach ($clients as $index => $client) {
            $count += $client['payments'];
            foreach (array_keys($sums) as $key) {
                $totals[$key] = $totals[$key]->plus($client[$key]);
            }

            if ($index >= $shown) {
                $more += $client['payments'];
                foreach (array_keys($sums) as $key) {
                    $rest[$key] = $rest[$key]->plus($client[$key]);
                }
                continue;
            }

            $rows[] = new ReportRow(
                'detail',
                ['client' => $client['name'], 'payments' => $client['payments']] + self::decimals($client, array_keys($sums)),
                $client['id'] > 0 ? admin_url('admin.php?page=tssg-invoices-list&client_id=' . $client['id']) : ''
            );
        }

        $others = count($clients) - $shown;
        if ($others > 0) {
            $rows[] = new ReportRow('detail', ['client' => number_format_i18n($others) . ' more clients', 'payments' => $more] + self::decimals($rest, array_keys($sums)));
        }
        if ($rows !== []) {
            $rows[] = new ReportRow('total', ['client' => 'Total', 'payments' => $count] + self::decimals($totals, array_keys($sums)));
        }

        return new ReportResult(
            columns: [
                new ReportColumn('client', 'Client'),
                new ReportColumn('payments', 'Payments', 'count', 'right'),
                new ReportColumn('stripe', 'Through Stripe', 'money', 'right'),
                new ReportColumn('other', 'Recorded by hand', 'money', 'right'),
                new ReportColumn('refunded', 'Refunded', 'money', 'right'),
                new ReportColumn('net', 'Net', 'money', 'right'),
            ],
            rows: $rows,
            totals: ['net' => $totals['net']->toDecimal()],
            notes: array_merge(
                ['Completed payments and refunds in the period, by the client of the invoice each was paid on, the most received first. A payment still pending or one that failed is not counted. A row opens that client\'s invoices.'],
                self::SHARED_NOTES,
                $others > 0 ? ['Showing the ' . number_format_i18n($shown) . ' clients who paid the most, of ' . number_format_i18n(count($clients)) . '. The others are one row, and the download carries every client.'] : []
            ),
            figures: self::figures($totals['stripe']->plus($totals['other']), $totals['refunded'], $totals['net']),
        );
    }

    // -- What both views share

    /** @return list<array{label: string, value: string, tone: string}> */
    private static function figures(Money $received, Money $refunded, Money $net): array
    {
        return [
            ['label' => 'Received', 'value' => $received->toDecimal(), 'tone' => 'gold'],
            ['label' => 'Refunded', 'value' => $refunded->toDecimal(), 'tone' => $refunded->isZero() ? 'grey' : 'red'],
            ['label' => 'Net', 'value' => $net->toDecimal(), 'tone' => 'teal'],
        ];
    }

    /**
     * @param  array<string, mixed> $line
     * @param  list<string>         $keys the Money figures to print
     * @return array<string, string>
     */
    private static function decimals(array $line, array $keys): array
    {
        $cells = [];
        foreach ($keys as $key) {
            $cells[$key] = $line[$key]->toDecimal();
        }

        return $cells;
    }
}
