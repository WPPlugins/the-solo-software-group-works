<?php
// src/Reports/ClientSalesReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\ResidentialClientRepository;
use TSSG\Works\Reports\ReportChange;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;

/**
 * Invoiced by Client (the Books repo's modules/reports.md 10): who
 * the business invoiced over a period, the most first, with what
 * each has paid toward it and what is still owed. It reads
 * InvoiceRepository::salesByClient(), the invoices issued in the
 * window that still stand, so it answers on a site with no Books.
 *
 * The title says what the report counts. Books has a Sales by Client
 * of its own, income from the ledger, and the two sat under one name
 * on one page with different figures; this one counts invoices, so
 * it is named for them. The key and the class keep their names.
 *
 * Invoiced is before tax; Paid and Outstanding are as each invoice
 * shows them, tax included, which the note says. A row opens the
 * invoice list for that client.
 */
final class ClientSalesReport extends CrmReport
{
    public static function key(): string
    {
        return 'crm_client_sales';
    }

    public static function title(): string
    {
        return 'Invoiced by Client';
    }

    public static function icon(): string
    {
        return 'client';
    }

    public static function description(): string
    {
        return 'Who you invoiced over a period, what they have paid and what they still owe.';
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
        $zero   = self::zero($request);
        $totals = ['invoiced' => $zero, 'paid' => $zero, 'outstanding' => $zero];
        $count  = 0;
        $rows   = [];
        $series = [];
        $other  = $zero;
        $sales  = (new InvoiceRepository())->salesByClient($request->from, $request->to);

        foreach ($sales as $line) {
            foreach (array_keys($totals) as $key) {
                $totals[$key] = $totals[$key]->plus(self::money($line[$key], $request));
            }
            $count += $line['invoices'];
        }

        foreach ($sales as $line) {
            $invoiced = self::money($line['invoiced'], $request);
            $name     = $line['client'] !== '' ? $line['client'] : 'Client ' . $line['client_id'];

            $rows[] = new ReportRow('detail', [
                'client'      => $name,
                'invoices'    => $line['invoices'],
                'invoiced'    => $invoiced->toDecimal(),
                'paid'        => self::money($line['paid'], $request)->toDecimal(),
                'outstanding' => self::money($line['outstanding'], $request)->toDecimal(),
                'share'       => $totals['invoiced']->isZero() || $totals['invoiced']->isNegative() ? null : ReportChange::percent($invoiced, $totals['invoiced']),
            ], admin_url('admin.php?page=tssg-invoices-list&client_id=' . $line['client_id']));

            if ($invoiced->isZero()) {
                continue;
            }
            if (count($series) < self::CHART_NAMES) {
                $series[self::distinct($series, $name)] = $invoiced->toDecimal();
            } else {
                $other = $other->plus($invoiced);
            }
        }
        if (!$other->isZero()) {
            $series['Other'] = $other->toDecimal();
        }

        if ($rows !== []) {
            $rows[] = new ReportRow('total', [
                'client'      => 'Total',
                'invoices'    => $count,
                'invoiced'    => $totals['invoiced']->toDecimal(),
                'paid'        => $totals['paid']->toDecimal(),
                'outstanding' => $totals['outstanding']->toDecimal(),
            ]);
        }

        return new ReportResult(
            columns: [
                new ReportColumn('client', 'Client'),
                new ReportColumn('invoices', 'Invoices', 'count', 'right'),
                new ReportColumn('invoiced', 'Invoiced', 'money', 'right'),
                new ReportColumn('paid', 'Paid', 'money', 'right'),
                new ReportColumn('outstanding', 'Outstanding', 'money', 'right'),
                new ReportColumn('share', 'Share', 'percent', 'right'),
            ],
            rows: $rows,
            totals: ['invoiced' => $totals['invoiced']->toDecimal(), 'paid' => $totals['paid']->toDecimal(), 'outstanding' => $totals['outstanding']->toDecimal()],
            chart: $series === [] ? [] : ['Invoiced' => $series],
            notes: [
                'Invoices issued in the period that were sent and not cancelled or superseded. A deposit counts when its final invoice is issued, and a balance carried from an earlier invoice counts on that invoice.',
                'Invoiced is before tax. Paid and Outstanding are as each invoice shows them, tax included, so the three do not add up.',
                'Paid is what has been paid on these invoices, whenever it arrived. Money taken in the period on an earlier invoice is on Payments Received, which counts it by the day it came in.',
            ],
            figures: [
                ['label' => 'Invoiced', 'value' => $totals['invoiced']->toDecimal(), 'tone' => 'gold'],
                ['label' => 'Paid', 'value' => $totals['paid']->toDecimal(), 'tone' => 'teal'],
                ['label' => 'Outstanding', 'value' => $totals['outstanding']->toDecimal(), 'tone' => $totals['outstanding']->isZero() ? 'grey' : 'red'],
            ],
            chartOptions: ['type' => 'money', 'palette' => 'sequential', 'horizontal' => true],
        );
    }
}
