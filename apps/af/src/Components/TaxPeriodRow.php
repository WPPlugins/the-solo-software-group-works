<?php
// src/Components/TaxPeriodRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Tax\PeriodFigures;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Utils\FormatUtils;

/**
 * One row of the Sales tax tab (modules/taxes.md 4): the agency, the
 * period ("October 2026", "Q4 2026"), the due date in words ("Due Nov
 * 20", "Overdue, 9 days"), the four figures, the state and the row's
 * one action. Mark filed shows on an agency's earliest period not yet
 * filed once it has ended, since periods are filed in order; an ended
 * one behind it says which to mark first, so a row with no button
 * says why; Record payment on a filed one; nothing on the rest. The
 * agency is the link
 * to the period page, so the row is not clickable around its action
 * (the bank account row's mould). The figures are PeriodFigures', read
 * once for the request, and the row says whether nothing is due, which
 * is what the bulk bar's Mark filed takes.
 */
class TaxPeriodRow extends Component
{
    public TaxPeriod $period;

    /** @var list<string> the column keys, in the table's order */
    public array $keys;

    public string $url;
    public string $agency;
    public string $label;
    public string $due;
    public bool $overdue;
    public string $collected;
    public string $adjustments;
    public string $carried;
    public string $netDue;
    public bool $nothingDue;
    public string $state;
    public string $stateLabel;

    /** 'file', 'pay' or '': the one action the row offers. */
    public string $action = '';

    /** The earlier period an ended one waits behind ("January 2026"), where the row has no action for that reason. */
    public string $waitsFor = '';

    /** @var array<int, TaxPeriod|null> agency id => its earliest period not yet filed, read once per agency */
    private static array $earliest = [];

    /**
     * @param list<array<string, mixed>|string> $columns the table's column configs, or their keys
     * @param string $today the site's day
     */
    public function __construct(TaxPeriod $period, array $columns = [], string $today = '')
    {
        $today    = $today !== '' ? $today : current_time('Y-m-d');
        $figures  = PeriodFigures::shown($period);
        $currency = $period->currency();
        $money    = static fn($amount): string => FormatUtils::currency($amount->toDecimal(), $currency);
        $due      = $period->isFiled() ? $period->claimed() : $figures->due();

        $this->period      = $period;
        $this->keys        = self::keysOf($columns);
        $this->url         = $period->adminEditUrl();
        $this->agency      = $period->agencyName();
        $this->label       = $period->label();
        $this->due         = $period->dueLabel($today);
        $this->overdue     = $period->isOverdue($today);
        $this->collected   = $money($figures->collected);
        $this->adjustments = $money($figures->adjustments);
        $this->carried     = $money($figures->carried);
        $this->netDue      = $money($figures->netDue());
        $this->nothingDue  = $due->isZero();
        $this->state       = $period->state($today);
        $this->stateLabel  = $period->stateLabel($today);

        if (!Access::can(Access::CAP_FEATURES)) {
            return;
        }

        if ($period->isFiled()) {
            $this->action = $period->isPaid() ? '' : 'pay';
            return;
        }

        if (!$period->hasEnded($today)) {
            return;
        }

        $earliest = self::earliestOpen($period);
        if ($earliest instanceof TaxPeriod && (int) $earliest->id === (int) $period->id) {
            $this->action = 'file';
        } elseif ($earliest instanceof TaxPeriod) {
            $this->waitsFor = $earliest->label();
        }
    }

    private static function earliestOpen(TaxPeriod $period): ?TaxPeriod
    {
        $agencyId = (int) $period->agency_id;

        if (!array_key_exists($agencyId, self::$earliest)) {
            self::$earliest[$agencyId] = (new TaxPeriodRepository())->earliestOpen($agencyId);
        }

        return self::$earliest[$agencyId];
    }

    /** @return list<string> */
    private static function keysOf(array $columns): array
    {
        $keys = [];
        foreach ($columns as $column) {
            $key = is_array($column) ? (string) ($column['key'] ?? '') : (string) $column;
            if ($key !== '') {
                $keys[] = $key;
            }
        }

        return $keys === [] ? ['agency', 'period_start', 'due_on', 'collected', 'adjustments', 'carried', 'net_due', 'state', 'actions'] : $keys;
    }

    public function render(): string
    {
        return 'admin.components.tax-period-row';
    }
}
