<?php
// src/Components/TaxesDuePanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Controllers\Admin\Taxes\TaxesController;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Repository\TaxAgencyRepository;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Tax\PeriodFigures;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The Books dashboard's Taxes due panel (modules/taxes.md 10,
 * NAVIGATION.md 8): the sales tax returns past due or due this month
 * and not yet paid, read as two things a person has to do about them.
 * The returns that owe money are the rows, the longest overdue first,
 * each with its agency, the period it covers, the day it is due and
 * what it owes. The returns with nothing to pay are one line, since a
 * zero return is still to file (modules/taxes.md 8) and the Sales tax
 * tab files them in one step: listed among the rows, in the order
 * they fell due, a year of them pushed the one return that owed money
 * off the panel, each reading Overdue in red over $0.00.
 *
 * Red means late with money owing and nothing else. The line under
 * the panel's name says what a return is and why the dates differ,
 * since an agency files by the month, the quarter or the year.
 *
 * Drawn by partials.dashboard-taxes-due through
 * AfApp::dashboardPanels(). It stands down below the features tier,
 * where the Taxes page does not open, and while no agency exists,
 * since nothing is due before sales tax is set up. A short list on
 * the dashboard's shelf: the first six returns that owe, and the
 * rest as a count.
 */
class TaxesDuePanel extends Component
{
    public const SHOWN = 6;

    public bool $canShow = false;
    /** @var list<array{agency: string, period: string, due: string, late: bool, netDue: string, url: string}> */
    public array $rows = [];
    public int $owing = 0;
    public int $late = 0;
    public int $more = 0;
    public int $nothing = 0;
    public string $nothingLine = '';
    public string $summary = '';
    public string $total = '';
    public string $taxesUrl;

    public function __construct()
    {
        $this->taxesUrl = TaxesController::tabUrl(TaxesController::TAB_SALES_TAX);

        if (!Access::can(Access::CAP_FEATURES) || !(new ChartService())->isReady()) {
            return;
        }

        $agencies = new TaxAgencyRepository();
        if ($agencies->countLive() + $agencies->countArchived() === 0) {
            return;
        }

        $this->canShow = true;

        $currency = AfSettings::currency();
        $today    = current_time('Y-m-d');
        $monthEnd = gmdate('Y-m-t', (int) strtotime($today));
        $total    = Money::ofMinor(0, $currency);
        $oldest   = null;

        foreach ((new TaxPeriodRepository())->findUnpaidDueBy($monthEnd) as $period) {
            $due = $period->isFiled() ? $period->claimed() : PeriodFigures::shown($period)->due();

            if ($due->isZero() || $due->isNegative()) {
                $this->nothing++;
                $oldest ??= $period;
                continue;
            }

            $total = $total->plus($due);
            $late  = $period->isOverdue($today);
            $this->owing++;
            if ($late) {
                $this->late++;
            }
            if (count($this->rows) >= self::SHOWN) {
                continue;
            }

            $this->rows[] = [
                'agency' => $period->agencyName(),
                'period' => $period->label(),
                'due'    => self::dueWords($period, $today),
                'late'   => $late,
                'netDue' => FormatUtils::currency($due->toDecimal(), $currency),
                'url'    => $period->adminEditUrl(),
            ];
        }

        $this->more        = max(0, $this->owing - count($this->rows));
        $this->total       = FormatUtils::currency($total->toDecimal(), $currency);
        $this->summary     = self::summary($this->owing, $this->late);
        $this->nothingLine = $oldest instanceof TaxPeriod ? self::nothingWords($this->nothing, $oldest) : '';
    }

    /** The day a return is due, and how late it is once that day has passed: "Due Oct 20, 24 days late". */
    private static function dueWords(TaxPeriod $period, string $today): string
    {
        $due  = (string) $period->due_on;
        $date = 'Due ' . FormatUtils::date($due, substr($due, 0, 4) === substr($today, 0, 4) ? 'M j' : 'M j, Y');
        $days = $period->daysOverdue($today);

        return $days === 0 ? $date : $date . ', ' . $days . ($days === 1 ? ' day late' : ' days late');
    }

    /** The line under the panel's name: what is owed, in a sentence, before what a return is. */
    private static function summary(int $owing, int $late): string
    {
        $what = 'A return is one agency\'s sales tax for one filing period, and each agency sets its own due dates.';

        return match (true) {
            $owing === 0 => 'No return owes money this month. ' . $what,
            $owing === 1 => ($late === 1 ? 'One return owes money and is overdue. ' : 'One return owes money this month. ') . $what,
            $late === 0  => $owing . ' returns owe money this month. ' . $what,
            default      => $owing . ' returns owe money, ' . $late . ' of them overdue. ' . $what,
        };
    }

    /** The one line the returns with nothing to pay are folded into, naming the oldest so the reader knows how far back they go. */
    private static function nothingWords(int $count, TaxPeriod $oldest): string
    {
        $since = $oldest->label() . ', ' . $oldest->agencyName();

        return $count === 1
            ? 'One return has nothing to pay and is still to file: ' . $since . '.'
            : $count . ' returns have nothing to pay and are still to file, the oldest ' . $since . '.';
    }

    public function render(): string
    {
        return 'admin.components.taxes-due-panel';
    }
}
