<?php
// src/Components/ReportToolbar.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Reports\AbstractReport;
use TSSG\Works\Reports\ReportRanges;
use TSSG\Works\Reports\ReportRun;

/**
 * The one GET form above a report (REPORTS.md, Parameters).
 *
 * Nothing on a report autosaves. Every control is a field of this
 * form, and a change reloads the page with its arguments in the
 * address, the way ?tab= and ?view= work on every list, so a report
 * is a bookmark and a link in a message. report-params.js submits
 * the form on a change and shows the date fields for Custom; its
 * Show button submits it without script.
 *
 * What it draws follows the report: the period by its period() (a
 * select of ranges with two dates for Custom, a select of dates with
 * one, a select of years, or nothing); Accrual and Cash where
 * bases() lists both; Compare with where comparison() holds; and its
 * filters() inside the list's filter panel, with its phone sheet.
 * The selects are x-tssg.show-select drawn as fields. The basis is
 * the segmented toggle's markup over a hidden input, because
 * x-tssg.segmented-toggle is an autosave field bound to a model and
 * a basis is an argument. A report with none of these draws no
 * toolbar at all.
 *
 * Usage:
 *   <x-tssg.report-toolbar :run="$run" />
 */
class ReportToolbar extends Component
{
    /** What each basis means, under the toggle; a basis not named here has no hint. */
    private const BASIS_HINTS = [
        'accrual' => 'Accrual: income counts when it is invoiced.',
        'cash'    => 'Cash: income counts when it is paid.',
    ];

    public string $reportKey;
    public string $period;
    public string $periodName  = 'range';
    public string $periodLabel = 'Period';
    public array $periodOptions = [];
    public string $periodSelected = '';
    public bool $isCustom;
    public string $from;
    public string $to;
    public array $bases = [];
    public string $basis;
    public array $basisHints = [];
    public array $compareOptions = [];
    public string $compare;
    public array $filters = [];

    public function __construct(ReportRun $run)
    {
        $class   = $run->class;
        $request = $run->request;
        $fiscal  = $class::fiscalYearStartMonth();

        $this->reportKey = $class::key();
        $this->period    = $class::period();
        $this->isCustom  = $request->range === ReportRanges::CUSTOM;
        $this->from      = $request->from;
        $this->to        = $request->to;
        $this->basis     = $request->basis;
        $this->compare   = $request->compare;

        if ($this->period === AbstractReport::PERIOD_YEAR) {
            $this->periodName     = 'year';
            $this->periodLabel    = 'Year';
            $this->periodOptions  = ReportRanges::options($this->period, $fiscal);
            $this->periodSelected = (string) $request->year;

            // A link may carry a year older than the select offers.
            if (!isset($this->periodOptions[$this->periodSelected])) {
                $this->periodOptions[$this->periodSelected] = $this->periodSelected;
            }
        } elseif ($this->period !== AbstractReport::PERIOD_NONE) {
            $this->periodLabel    = $this->period === AbstractReport::PERIOD_AS_OF ? 'As of' : 'Period';
            $this->periodOptions  = ReportRanges::options($this->period, $fiscal);
            $this->periodSelected = $request->range;
        }

        if (count($class::bases()) > 1) {
            foreach ($class::bases() as $basis) {
                $this->bases[$basis] = ucfirst($basis);
                if (isset(self::BASIS_HINTS[$basis])) {
                    $this->basisHints[$basis] = self::BASIS_HINTS[$basis];
                }
            }
        }

        if ($class::comparison()) {
            $this->compareOptions = [
                ''                              => 'None',
                ReportRanges::COMPARE_PREVIOUS  => 'Previous period',
                ReportRanges::COMPARE_LAST_YEAR => 'Same period last year',
            ];
        }

        foreach ($class::filters() as $name => $filter) {
            $options = $filter['options'] ?? [];
            if (is_callable($options)) {
                $options = $options();
            }

            $this->filters[] = [
                'name'        => (string) $name,
                'label'       => (string) ($filter['label'] ?? ucfirst(str_replace('_', ' ', (string) $name))),
                'options'     => is_array($options) ? $options : [],
                'selected'    => (string) ($request->filters[$name] ?? ''),
                'placeholder' => (string) ($filter['placeholder'] ?? 'All'),
            ];
        }
    }

    /** Whether the report has anything to choose. */
    public function hasControls(): bool
    {
        return $this->periodOptions !== [] || $this->bases !== [] || $this->compareOptions !== [] || $this->filters !== [];
    }

    public function action(): string
    {
        return admin_url('admin.php');
    }

    public function isRange(): bool
    {
        return $this->period === AbstractReport::PERIOD_RANGE;
    }

    public function isAsOf(): bool
    {
        return $this->period === AbstractReport::PERIOD_AS_OF;
    }

    public function isBasis(string $basis): bool
    {
        return $basis === $this->basis;
    }

    public function render(): string
    {
        return 'admin.components.report-toolbar';
    }
}
