<?php
// src/Components/ReportWidget.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use Throwable;
use TSSG\Works\Reports\AbstractReport;
use TSSG\Works\Reports\ReportFormat;
use TSSG\Works\Reports\ReportRunner;
use TSSG\Works\Utils\Log;
use WP_Error;

/**
 * A report on the dashboard (REPORTS.md, Dashboard widgets): a panel
 * on the shelf the dashboard's widgets share, with the report's
 * headline figures as stat cards, each a link to the report with the
 * same arguments, the comparison period's figure beneath where the
 * report compares, and the report's chart at widget size where the
 * panel asks for it.
 *
 * Self-resolving, as CalendarDashboardWidget is: the dashboard drops
 * it in with one tag and passes it nothing. It runs its report
 * through ReportRunner, the same door as the page, so it reads the
 * same cached dataset and makes the same checks; for a person the
 * runner refuses it stands down and draws nothing, so a panel never
 * shows a figure its reader could not open. A report that fails
 * while it is built stands the panel down too, with a line in the
 * debug log, rather than taking the dashboard with it.
 *
 * A panel may say a figure in its own words: labels maps a report's
 * label to the panel's, so the profit and loss's Net Sales reads
 * Money in on the dashboard and stays Net Sales on the statement.
 *
 * Usage:
 *   <x-tssg.report-widget report="af_profit_loss" range="this_month" compare="previous" title="This month"
 *       :labels="['Net Sales' => 'Money in', 'Costs' => 'Money out', 'Net Profit' => 'Net']" />
 *   <x-tssg.report-widget report="af_ar_aging" title="Unpaid invoices" :chart="true" />
 */
class ReportWidget extends Component
{
    public bool $canShow = false;
    public string $title;
    public string $subheading = '';
    public string $url = '';
    public string $reportTitle = '';
    public string $chartForm = '';
    public string $currency = '';

    /** @var list<array<string, string>> */
    public array $stats = [];

    /** @var array<string, array<string, string>> */
    public array $series = [];

    /** @var array<string, mixed> */
    public array $chartOptions = [];

    /**
     * @param string                $report the report's key
     * @param array<string, string> $args   the report's own filters, by name
     * @param array<string, string> $labels a figure's label on the report => the panel's word for it
     */
    public function __construct(
        string $report,
        string $title = '',
        string $range = '',
        string $asOf = '',
        string|int $year = '',
        string $basis = '',
        string $compare = '',
        bool $chart = false,
        array $args = [],
        array $labels = []
    ) {
        $this->title = $title;

        $query = array_filter([
            'range'   => $range,
            'as_of'   => $asOf,
            'year'    => (string) $year,
            'basis'   => $basis,
            'compare' => $compare,
        ], static fn(string $value): bool => $value !== '') + $args;

        try {
            $run = ReportRunner::run($report, $query);
        } catch (Throwable $e) {
            Log::debug('[ReportWidget] ' . $report . ' stood down: ' . get_class($e) . ': ' . $e->getMessage());

            return;
        }

        if ($run instanceof WP_Error) {
            return;
        }

        $class   = $run->class;
        $request = $run->request;

        $this->canShow  = true;
        $this->title       = $title !== '' ? $title : $class::title();
        $this->reportTitle = $class::title();
        $this->url         = $run->url();
        $this->currency    = $request->currency;
        $this->stats       = array_map(
            static fn(array $stat): array => ['label' => (string) ($labels[$stat['label']] ?? $stat['label'])] + $stat,
            ReportFormat::stats($run, linkToReport: true)
        );

        $dated            = in_array($class::period(), [AbstractReport::PERIOD_AS_OF, AbstractReport::PERIOD_NONE], true);
        $this->subheading = ($dated ? 'As of ' : '') . $request->periodLabel();
        if ($request->compareTo !== null) {
            $this->subheading .= ', against ' . $request->compareLabel();
        }

        if ($chart && $run->result->chart !== []) {
            $this->chartForm    = (string) $class::chart();
            $this->series       = $run->result->chart;
            $this->chartOptions = $run->result->chartOptions;
        }
    }

    public function render(): string
    {
        return 'admin.components.report-widget';
    }
}
