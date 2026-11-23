<?php
// src/Components/BillsDuePanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Repository\BillRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The Books dashboard's Bills due panel (modules/expenses.md 10,
 * NAVIGATION.md 8): the open and partial bills already overdue, the
 * longest first, then the ones due in the next fourteen days, each
 * group under its own total, with the sum of both at the foot and a
 * link that opens the Bills tab. The overdue come first because a
 * panel that looked only ahead showed a late bill nowhere: At a
 * glance, which counted them, stands down for whoever may open the
 * profit and loss. Drawn by partials.dashboard-bills-due through
 * AfApp::dashboardPanels(); below the core tier, where the Bills tab
 * does not open, it renders nothing. A short list on the feedback
 * widget's shelf: the first five bills of each group, the rest as a
 * count, and every count and total summed in the repository, not
 * read off the rows drawn.
 */
class BillsDuePanel extends Component
{
    public const DAYS  = 14;
    public const SHOWN = 5;

    public bool $canShow;
    /** @var list<array{reference: string, vendor: string, due: string, tone: string, balance: string, url: string}> */
    public array $overdueRows = [];
    /** @var list<array{reference: string, vendor: string, due: string, tone: string, balance: string, url: string}> */
    public array $rows = [];
    public int $overdueCount = 0;
    public int $count = 0;
    public int $overdueMore = 0;
    public int $more = 0;
    public string $overdueTotal = '';
    public string $upcomingTotal = '';
    public string $total = '';
    public string $summary = '';
    public string $billsUrl;
    public string $overdueUrl;
    public string $upcomingUrl;

    public function __construct()
    {
        $bills = admin_url('admin.php?page=tssg-expenses-list&tab=bills');

        $this->canShow     = Access::can(Access::CAP_CORE);
        $this->billsUrl    = $bills;
        $this->overdueUrl  = $bills . '&due=overdue';
        $this->upcomingUrl = $bills . '&due=next_14';

        if (!$this->canShow) {
            return;
        }

        $currency = AfSettings::currency();
        $today    = current_time('Y-m-d');
        $through  = gmdate('Y-m-d', (int) strtotime($today . ' +' . self::DAYS . ' days'));
        $repo     = new BillRepository();
        $figures  = $repo->dueFigures($today, $through);

        $this->overdueCount = $figures['overdue']['count'];
        $this->count        = $figures['upcoming']['count'];

        $overdue  = Money::fromDecimal($figures['overdue']['total'], $currency);
        $upcoming = Money::fromDecimal($figures['upcoming']['total'], $currency);

        $this->overdueTotal  = FormatUtils::currency($overdue->toDecimal(), $currency);
        $this->upcomingTotal = FormatUtils::currency($upcoming->toDecimal(), $currency);
        $this->total         = FormatUtils::currency($overdue->plus($upcoming)->toDecimal(), $currency);

        if ($this->overdueCount > 0) {
            foreach ($repo->findOverdue($today, self::SHOWN) as $bill) {
                $this->overdueRows[] = self::row($bill, $today, $currency);
            }
            $this->overdueMore = max(0, $this->overdueCount - count($this->overdueRows));
        }
        if ($this->count > 0) {
            foreach ($repo->findDueWithin(self::DAYS, self::SHOWN) as $bill) {
                $this->rows[] = self::row($bill, $today, $currency);
            }
            $this->more = max(0, $this->count - count($this->rows));
        }

        $this->summary = self::summary($this->overdueCount, $this->count);
    }

    /**
     * One bill as the panel draws it. A late bill says how late, a
     * bill due today says so, and any other its date; tone carries
     * the same three states to the row's class.
     *
     * @return array{reference: string, vendor: string, due: string, tone: string, balance: string, url: string}
     */
    private static function row(Bill $bill, string $today, string $currency): array
    {
        $due  = (string) ($bill->due_date ?? '');
        $late = $due !== '' && $due < $today
            ? (int) (new \DateTimeImmutable($due))->diff(new \DateTimeImmutable($today))->days
            : 0;

        return [
            'reference' => (string) $bill->reference,
            'vendor'    => $bill->vendorName(),
            'due'       => match (true) {
                $late > 0       => $late . ($late === 1 ? ' day late' : ' days late'),
                $due === $today => 'Due today',
                $due === ''     => '',
                default         => 'Due ' . FormatUtils::date($due),
            },
            'tone'      => $late > 0 ? 'late' : ($due === $today ? 'today' : ''),
            'balance'   => FormatUtils::currency($bill->balanceDue()->toDecimal(), $currency),
            'url'       => admin_url('admin.php?page=tssg-bill-edit&id=' . (int) $bill->id),
        ];
    }

    /** The line under the panel's name: how many are late and how many are coming. */
    private static function summary(int $overdue, int $upcoming): string
    {
        $late = $overdue === 1 ? 'One bill is overdue' : $overdue . ' bills are overdue';
        $next = $upcoming === 1 ? 'one is due in the next ' . self::DAYS . ' days' : $upcoming . ' are due in the next ' . self::DAYS . ' days';

        return match (true) {
            $overdue === 0 && $upcoming === 0 => 'Nothing is overdue and nothing is due in the next ' . self::DAYS . ' days.',
            $overdue === 0                    => ($upcoming === 1 ? 'One bill is' : $upcoming . ' bills are') . ' due in the next ' . self::DAYS . ' days. Nothing is overdue.',
            $upcoming === 0                   => $late . '. Nothing else is due in the next ' . self::DAYS . ' days.',
            default                           => $late . ', and ' . $next . '.',
        };
    }

    public function render(): string
    {
        return 'admin.components.bills-due-panel';
    }
}
