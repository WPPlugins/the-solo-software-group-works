<?php
// src/Controllers/Admin/Taxes/TaxesController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Taxes;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\Form1099Thresholds;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\Period;
use TSSG\Works\Af\Model\TaxActivityLog;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Model\TaxRate;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Repository\PeriodRepository;
use TSSG\Works\Af\Repository\TaxAgencyRepository;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Repository\TaxRateRepository;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Af\Settings\TaxSettings;
use TSSG\Works\Af\Tax\Form1099;
use TSSG\Works\Af\Tax\Form1099Export;
use TSSG\Works\Af\Tax\Form1099Row;
use TSSG\Works\Af\Tax\PeriodBuilder;
use TSSG\Works\Af\Tax\PeriodFigures;
use TSSG\Works\Af\Tax\Percent;
use TSSG\Works\Af\Tax\TaxService;
use TSSG\Works\Af\Tax\Unassigned;
use TSSG\Works\Af\Reports\Form1099SummaryReport;
use TSSG\Works\Af\Reports\SalesTaxLiabilityReport;
use TSSG\Works\Af\Reports\ScheduleCReport;
use TSSG\Works\Af\Tax\YearEnd\Checklist;
use TSSG\Works\Af\Tax\YearEnd\ScheduleC;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Reports\ReportLinks;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\Pagination\PaginatedResult;
use TSSG\Works\Utils\Pagination\PaginationRequest;

/**
 * The Taxes page (modules/taxes.md 4): one tabbed list in the
 * Accounting page's mould, switching by reload with ?tab=. Sales tax
 * is the worklist of filing periods on the full list stack over
 * TaxPeriod, with core's stat strip above it (Due now, This period so
 * far, Not assigned), the state filter that opens on To do, and one
 * action per row: Mark filed on an agency's earliest period once it
 * has ended, Record payment on a filed one. The Not assigned panel
 * sits above the rows while any tax has no agency. The other tabs are
 * drawn whole and read no rows through the list stack: 1099s is the
 * year's list of contractors with what each was paid and what a form
 * still needs, with the export for a Works Admin; Year-end is the
 * checklist of what is still open, the year on the lines of Schedule C
 * and the close, which is the Periods tab's own; Rates is the rates
 * and the agencies in two groups, the chart's mould, with the Live /
 * Archived toggle. The worklists are pills, on every tab: Due in the
 * danger tone and Not assigned in the warning tone, each shown only
 * above zero.
 *
 * The page opens at the features tier. What a Works Admin alone may do
 * (Set up sales tax, a rate, an agency) is drawn for an admin and
 * refused by its handler for anyone else (AfApp::handlerCaps()).
 */
class TaxesController extends AbstractListController
{
    public const SLUG = 'tssg-taxes';

    public const TAB_SALES_TAX = 'sales-tax';
    public const TAB_1099S     = '1099s';
    public const TAB_YEAR_END  = 'year-end';
    public const TAB_RATES     = 'rates';

    /** The 1099s tab's second view: vendors paid over the threshold without the flag. */
    public const VIEW_UNMARKED = 'unmarked';

    /** The fragments the Add New options carry, which open the modals on the Rates tab (taxes.js). */
    public const ADD_RATE   = 'tssg-rate-add';
    public const ADD_AGENCY = 'tssg-agency-add';

    /** The periods' row template, which ListHandler renders for paging and filters (AfApp::rowTemplates()). */
    public const PERIOD_ROWS = 'admin.modules.taxes.tax-period-rows';

    protected bool $hasDrafts = false;
    protected bool $hasTrash  = false;

    protected function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.taxes.taxes-page';
    }

    protected function pageTitle(): string
    {
        return 'Taxes';
    }

    protected function menuTitle(): string
    {
        return 'Taxes';
    }

    protected function menuSlug(): string
    {
        return self::SLUG;
    }

    /** A tab's address, for the pills, the panels and the handlers' way back. */
    public static function tabUrl(string $tab, array $args = []): string
    {
        return add_query_arg(['page' => self::SLUG, 'tab' => $tab] + $args, admin_url('admin.php'));
    }

    // -- The tabs

    protected function tabs(): array
    {
        return [
            self::TAB_SALES_TAX => [
                'label'             => 'Sales tax',
                'modelClass'        => TaxPeriod::class,
                'editSlugPrefix'    => 'tssg-tax-period-edit',
                'rowTemplate'       => self::PERIOD_ROWS,
                'showDrafts'        => false,
                'showTrash'         => false,
                'searchPlaceholder' => 'Search by agency or confirmation number...',
                // What is not paid by its due date, then what is paid,
                // the newest first (TaxPeriodRepository::findPaginated()).
                'defaultSort'       => ['field' => 'due_on', 'dir' => 'ASC'],
                'filters' => [
                    'search'     => 'search',
                    'state'      => 'state',
                    'agency_id'  => 'agency',
                    'year'       => 'year',
                    'unassigned' => 'unassigned',
                ],
                // A figure read per row never sorts.
                'columns' => [
                    ['key' => 'agency',       'label' => 'Agency',          'sortable' => false],
                    ['key' => 'period_start', 'label' => 'Period'],
                    ['key' => 'due_on',       'label' => 'Due'],
                    ['key' => 'collected',    'label' => 'Collected',       'align' => 'right', 'sortable' => false],
                    ['key' => 'adjustments',  'label' => 'Adjustments',     'align' => 'right', 'sortable' => false],
                    ['key' => 'carried',      'label' => 'Carried forward', 'align' => 'right', 'sortable' => false],
                    ['key' => 'net_due',      'label' => 'Net due',         'align' => 'right', 'sortable' => false],
                    ['key' => 'state',        'label' => 'State',           'sortable' => false],
                    ['key' => 'actions',      'label' => '',                'sortable' => false],
                ],
            ],

            // Drawn whole (form1099Data()): the tax year and the view
            // ride the request; the rows are Form1099's.
            self::TAB_1099S => [
                'label'             => '1099s',
                'modelClass'        => Vendor::class,
                'editSlugPrefix'    => 'tssg-vendor-edit',
                'rowTemplate'       => null,
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => '',
                'searchPlaceholder' => '',
                'filters'           => ['tax_year' => 'year', 'view' => 'view'],
                'columns'           => [],
            ],

            // Drawn whole (yearEndData()): the fiscal year rides the
            // request as the Periods tab's does.
            self::TAB_YEAR_END => [
                'label'             => 'Year-end',
                'modelClass'        => Period::class,
                'editSlugPrefix'    => self::SLUG,
                'rowTemplate'       => null,
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => '',
                'searchPlaceholder' => '',
                'filters'           => ['fiscal_year' => 'fy'],
                'columns'           => [],
            ],

            // Drawn whole (ratesData()): the list stack reads the
            // archived view from the request and nothing else.
            self::TAB_RATES => [
                'label'             => 'Rates',
                'modelClass'        => TaxRate::class,
                'editSlugPrefix'    => 'tssg-tax-rate-edit',
                'rowTemplate'       => null,
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => '',
                'searchPlaceholder' => '',
                'filters'           => ['has_archived_at' => 'archived'],
                'columns'           => [],
            ],
        ];
    }

    /**
     * Each tab's count is its own: the periods not yet paid, the live
     * vendors marked 1099 contractor, the fiscal years that have ended
     * and are not closed, the live rates.
     */
    protected function getTabCounts(): array
    {
        $contractors = new FilterCollection();
        $contractors->addRaw('is_1099', '1', '=');

        return [
            self::TAB_SALES_TAX => (new TaxPeriodRepository())->countFiltered(new FilterCollection()),
            self::TAB_1099S     => (new VendorRepository())->countFiltered($contractors),
            self::TAB_YEAR_END  => $this->yearsToClose(),
            self::TAB_RATES     => (new TaxRateRepository())->countLive(),
        ];
    }

    /**
     * The fiscal years with something posted in them that have ended
     * and still stand open: what the Year-end tab is there to close.
     * The checklist itself is read only on its own tab, since it adds
     * the year up.
     */
    private function yearsToClose(): int
    {
        $periods = new PeriodService();
        $current = $periods->fiscalYearOf(current_time('Y-m-d'));
        $count   = 0;

        foreach ((new PeriodRepository())->fiscalYears() as $year) {
            if ((int) $year < $current && !$periods->closingEntry((int) $year) instanceof JournalEntry) {
                $count++;
            }
        }

        return $count;
    }

    // -- Add New

    /**
     * Rate and Agency, for a Works Admin alone: each is a link to the
     * Rates tab carrying its fragment, which opens the modal there
     * (the Banking transfer's mould).
     */
    protected function getAddNewOptions(): array
    {
        if (!Access::can(Access::CAP_ADMIN)) {
            return [];
        }

        return [
            ['label' => 'Rate', 'slug' => self::SLUG, 'url' => self::tabUrl(self::TAB_RATES) . '#' . self::ADD_RATE],
            ['label' => 'Agency', 'slug' => self::SLUG, 'url' => self::tabUrl(self::TAB_RATES) . '#' . self::ADD_AGENCY],
        ];
    }

    protected function activityLogClass(): ?string
    {
        return TaxActivityLog::class;
    }

    protected function activityPill(): ?array
    {
        return ['label' => 'Activity', 'slug' => TaxActivityListController::SLUG];
    }

    // -- Pills

    /**
     * Due first, in the danger tone and only while a period is past
     * its due date without a payment; then Not assigned, in the
     * warning tone and only while any invoice's tax has no agency;
     * then the Activity pill, the parent's.
     */
    protected function getLogPills(array $viewCounts): array
    {
        $pills = [];

        $due = (new TaxPeriodRepository())->countOverdue(current_time('Y-m-d'));
        if ($due > 0) {
            $pills[] = [
                'label'      => 'Due',
                'slug'       => self::SLUG,
                'count'      => $due,
                'extraQuery' => 'tab=' . self::TAB_SALES_TAX . '&state=' . TaxPeriodRepository::STATE_DUE,
                'tone'       => 'danger',
            ];
        }

        $unassigned = (new TaxService())->unassignedCount();
        if ($unassigned > 0) {
            $pills[] = [
                'label'      => 'Not assigned',
                'slug'       => self::SLUG,
                'count'      => $unassigned,
                'extraQuery' => 'tab=' . self::TAB_SALES_TAX . '&unassigned=1',
                'tone'       => 'warning',
            ];
        }

        return array_merge($pills, parent::getLogPills($viewCounts));
    }

    // -- Tab data

    /**
     * The periods are built on the way in, through today, so an agency
     * made a moment ago or a month that began overnight has its row
     * before the list reads (the daily task does the same).
     */
    protected function getPaginatedData(): PaginatedResult
    {
        if ($this->activeTabKey() !== self::TAB_SALES_TAX) {
            return $this->requestOnly();
        }

        if ((new ChartService())->isReady()) {
            (new PeriodBuilder())->ensureAll();
        }

        return parent::getPaginatedData();
    }

    /**
     * A tab drawn whole reads what the request asked for (its year,
     * its view) and no rows: the result carries the filters and
     * nothing else, so the list stack queries no table for it.
     */
    private function requestOnly(): PaginatedResult
    {
        $request = PaginationRequest::fromGlobals($this->validatedFilterMap(), $this->defaultSort());

        return new PaginatedResult(
            items:       [],
            total:       0,
            perPage:     $request->perPage,
            currentPage: 1,
            filters:     $request->filters,
            viewMode:    $request->viewMode
        );
    }

    protected function afterDataLoaded(PaginatedResult $result, array $viewData): array
    {
        $common = [
            'canAdmin'      => Access::can(Access::CAP_ADMIN),
            'canDelete'     => false,
            'canHardDelete' => false,
        ];

        return $common + match ($this->activeTabKey()) {
            self::TAB_1099S    => $this->form1099Data($result),
            self::TAB_YEAR_END => $this->yearEndData($result),
            self::TAB_RATES    => $this->ratesData($result),
            default            => $this->salesTaxData($result),
        };
    }

    /**
     * The Sales tax tab: whether tax is on and set up (the two empty
     * states), the strip, the Not assigned panel while it is asked for
     * or anything is unassigned, the bulk bar's one button and what
     * the setup modal starts with.
     *
     * @return array<string, mixed>
     */
    private function salesTaxData(PaginatedResult $result): array
    {
        $agencies   = new TaxAgencyRepository();
        $isSetUp    = $agencies->countLive() + $agencies->countArchived() > 0;
        $taxEnabled = Settings::bool(SettingKeys::TAX_ENABLED, true);
        $ready      = (new ChartService())->isReady();
        $unassigned = $isSetUp && $ready ? (new TaxService())->unassigned() : null;
        $standing   = !$isSetUp && $ready ? (new TaxService())->looseTax() : null;
        $asked      = (string) $result->filters->getValue('unassigned', '') === '1';
        $percent    = Percent::normalise(Settings::string(SettingKeys::TAX_RATE, '0')) ?? '0.0000';
        $panel      = $isSetUp && $unassigned instanceof Unassigned && ($asked || !$unassigned->isEmpty()) ? $this->unassignedPanel($unassigned) : null;

        [$stats, $nothingDue] = $isSetUp && $ready ? $this->stats($unassigned) : [[], []];

        return [
            'taxEnabled'   => $taxEnabled,
            // Settings > Billing as a link that switches to the CRM, for
            // a Works Admin who may enter it; '' leaves the words.
            'billingUrl'   => TaxSettings::billingTabUrl(),
            'isSetUp'      => $isSetUp,
            'chartReady'   => $ready,
            'stats'        => $stats,
            'unassigned'   => $panel,
            // Before setup: the tax invoices already charged, which
            // setting up gives an agency (TaxService::setUp() assigns).
            'looseTax'     => $standing !== null && !$standing->isZero() ? (new LedgerQuery())->format($standing) : '',
            // The ended periods with nothing due, offered as one step
            // once there are several and nothing waits to be assigned
            // into them: a rate dated back to the Books start brings
            // every period since, most of them empty.
            'nothingDue'   => count($nothingDue) > 1 && !($panel['canAssign'] ?? false) ? $nothingDue : [],
            'canFile'      => Access::can(Access::CAP_FEATURES),
            'fileButtons'  => [
                ['class' => 'bulk-btn-tax-file', 'icon' => 'dashicons-yes', 'label' => 'Mark filed', 'modes' => 'default'],
            ],
            'today'        => current_time('Y-m-d'),
            // The setup modal opens on the Billing tab's percentage.
            'setupPercent' => Percent::isZero($percent) ? '' : Percent::plain($percent),
            'setupName'    => Percent::isZero($percent) ? 'Sales tax' : 'Sales tax ' . Percent::label($percent),
            // The year the list is filtered to, or this one.
            'reportLinks'  => $isSetUp ? ReportLinks::for([
                ['Sales Tax Liability', SalesTaxLiabilityReport::class, ['year' => (int) $result->filters->getValue('year', 0) ?: (int) substr(current_time('Y-m-d'), 0, 4)]],
            ]) : [],
            'cadences'     => TaxAgency::CADENCE_LABELS,
        ];
    }

    /**
     * The strip (modules/taxes.md 4): Due now, the net due of every
     * period that has ended and is not paid; This period so far, the
     * periods today falls in; Not assigned, while any. Beside it, the
     * ids of the ended periods not yet filed that have nothing due,
     * read in the same pass.
     *
     * @return array{0: list<array<string, string>>, 1: list<int>}
     */
    private function stats(?Unassigned $unassigned): array
    {
        $ledger  = new LedgerQuery();
        $periods = new TaxPeriodRepository();
        $today   = current_time('Y-m-d');
        $zero    = Money::ofMinor(0, $ledger->currency());

        $ended      = $periods->findEndedUnpaid($today);
        $dueNow     = $zero;
        $overdue    = 0;
        $nothingDue = [];
        foreach ($ended as $period) {
            $due    = $period->isFiled() ? $period->claimed() : PeriodFigures::shown($period)->due();
            $dueNow = $dueNow->plus($due);
            if ($period->isOverdue($today)) {
                $overdue++;
            }
            if (!$period->isFiled() && $due->isZero()) {
                $nothingDue[] = (int) $period->id;
            }
        }

        $current = $periods->findCurrent($today);
        $soFar   = $zero;
        foreach ($current as $period) {
            $soFar = $soFar->plus(PeriodFigures::shown($period)->due());
        }

        $stats = [
            [
                'label' => 'Due now',
                'value' => $ledger->format($dueNow),
                'sub'   => $ended === [] ? 'Nothing to file' : self::count(count($ended), 'period') . ($overdue > 0 ? ', ' . $overdue . ' overdue' : ''),
                'tone'  => $overdue > 0 ? 'red' : ($dueNow->isZero() ? 'grey' : 'gold'),
                'href'  => self::tabUrl(self::TAB_SALES_TAX),
            ],
            [
                'label' => 'This period so far',
                'value' => $ledger->format($soFar),
                'sub'   => count($current) === 1 ? $current[0]->label() : self::count(count($current), 'agency', 'agencies'),
                'tone'  => 'teal',
            ],
        ];

        if ($unassigned instanceof Unassigned && !$unassigned->amount->isZero()) {
            $stats[] = [
                'label' => 'Not assigned',
                'value' => $ledger->format($unassigned->amount),
                'sub'   => $unassigned->count() > 0 ? self::count($unassigned->count(), 'invoice') : 'On Sales Tax Payable',
                'tone'  => 'gold',
                'href'  => self::tabUrl(self::TAB_SALES_TAX, ['unassigned' => '1']),
            ];
        }

        return [$stats, $nothingDue];
    }

    /**
     * The Not assigned panel as its partial draws it: the sentence,
     * each invoice with its date, percentage, tax and why, or once a
     * rate explains it the agency its tax will go to; whether Assign
     * has anything to move, and what Assign asks before it does (how
     * many invoices, how much tax, to whom); the shares Assign leaves
     * and any other balance on Sales Tax Payable itself.
     *
     * @return array<string, mixed>
     */
    private function unassignedPanel(Unassigned $unassigned): array
    {
        $ledger   = new LedgerQuery();
        $invoices = [];
        $ready    = 0;
        $moving   = Money::ofMinor(0, $ledger->currency());
        $agencies = [];

        foreach ($unassigned->invoices as $row) {
            if ($row['ready']) {
                $ready++;
                $moving   = $moving->plus($row['tax']);
                $agencies = array_values(array_unique(array_merge($agencies, $row['to'])));
            }

            $invoices[] = [
                'reference' => $row['reference'],
                'url'       => admin_url('admin.php?page=tssg-invoice-edit&id=' . (int) $row['id']),
                'date'      => FormatUtils::date($row['date']),
                'percent'   => $row['percent'],
                'tax'       => $ledger->format($row['tax']),
                'reason'    => $row['ready'] ? 'Ready: goes to ' . TaxService::sentenceList($row['to']) : $row['reason'],
                'ready'     => $row['ready'],
            ];
        }

        $shares = [];
        foreach ($unassigned->shares as $share) {
            $shares[] = [
                'label'  => $share['label'],
                'amount' => $ledger->format($share['amount']),
                'url'    => admin_url('admin.php?page=tssg-journal-view&id=' . (int) $share['entry_id']),
            ];
        }

        $count = $unassigned->count();

        return [
            'sentence'   => $count > 0
                ? $ledger->format($unassigned->invoiceTotal()) . ' of sales tax on ' . self::count($count, 'invoice') . " isn't assigned to an agency."
                : 'Every invoice is assigned to an agency.',
            'invoices'   => $invoices,
            'canAssign'  => $ready > 0 && Access::can(Access::CAP_FEATURES),
            'assignAsk'  => 'Post ' . self::count($ready, 'invoice') . ' again, so ' . $ledger->format($moving)
                . ' of sales tax moves from Sales Tax Payable to ' . TaxService::sentenceList($agencies)
                . '? Each invoice\'s entry is reversed and posted again on the invoice\'s own date. The invoices and what clients owe stay as they are. No button undoes it: tax assigned by mistake is moved back with a journal entry.',
            'waiting'    => $count - $ready,
            'shares'     => $shares,
            'other'      => $unassigned->other->isZero() ? '' : $ledger->format($unassigned->other),
            'accountUrl' => $unassigned->accountId > 0 ? admin_url('admin.php?page=tssg-account-edit&id=' . $unassigned->accountId) : '',
        ];
    }

    // -- The 1099s tab

    /**
     * The 1099s tab (modules/taxes.md 4): the tax year, last calendar
     * year until the end of February and the current one after; the
     * year's contractors with what each was paid, what was paid by
     * card and what a form still needs, or the second view, vendors
     * paid at or over the threshold without the flag; the threshold
     * in words, saying so when the shipped data does not hold the
     * year; and, for a Works Admin, the export's signed address. No
     * row carries a tax id, only its last four.
     *
     * @return array<string, mixed>
     */
    private function form1099Data(PaginatedResult $result): array
    {
        $today   = current_time('Y-m-d');
        $current = (int) substr($today, 0, 4);
        $default = Form1099::defaultYear($today);
        $year    = (int) $result->filters->getValue('tax_year', $default);
        $first   = min($default, (int) substr((new PeriodService())->booksStartDate() ?? $today, 0, 4));
        if ($year < $first || $year > $current) {
            $year = $default;
        }

        $form      = new Form1099();
        $ledger    = new LedgerQuery();
        $unmarked  = (string) $result->filters->getValue('view', '') === self::VIEW_UNMARKED;
        $threshold = Money::fromDecimal($form->threshold($year), $ledger->currency());
        $shipped   = Form1099Thresholds::forYear($year);
        $own       = isset(Form1099::overrides()[$year]);
        $marked    = $form->forYear($year);
        $over      = $form->unmarkedOver($year);

        $rows = [];
        foreach ($unmarked ? $over : $marked as $row) {
            $rows[] = $this->form1099Row($row, $ledger);
        }

        $toFile = count(array_filter($marked, static fn(Form1099Row $row): bool => $row->over));

        return [
            'taxYear'       => $year,
            'taxYears'      => range($current, $first),
            'showUnmarked'  => $unmarked,
            'markedCount'   => count($marked),
            'unmarkedCount' => count($over),
            'markedUrl'     => self::tabUrl(self::TAB_1099S, ['year' => $year]),
            'unmarkedUrl'   => self::tabUrl(self::TAB_1099S, ['year' => $year, 'view' => self::VIEW_UNMARKED]),
            'formRows'      => $rows,
            'toFile'        => $toFile,
            'thresholdNote' => 'A 1099-NEC is due for a contractor paid ' . $ledger->format($threshold) . ' or more in ' . $year . '.'
                . ($own ? ' That is your own figure, set in Settings.' : (!$shipped['shipped'] ? ' Books has no figure for ' . $year . ' yet, so it uses the latest one. Check it, and set your own in Settings if it differs.' : ''))
                . ' What was paid by card is left out: the card company reports that on a 1099-K.',
            'underLabel'    => 'Under ' . $ledger->format($threshold),
            'canExport'     => Form1099Export::allowed(),
            'exportUrl'     => $toFile > 0 ? Form1099Export::url($year) : '',
            'exportAllUrl'  => $marked !== [] ? Form1099Export::url($year, true) : '',
            'reportLinks'   => ReportLinks::for([['1099 Summary', Form1099SummaryReport::class, ['year' => $year]]]),
        ];
    }

    /**
     * A contractor's line as the tab draws it: the name and the
     * vendor's page, the tax id as its kind and last four, what is
     * missing, the two sums and whether a form is due.
     *
     * @return array<string, mixed>
     */
    private function form1099Row(Form1099Row $row, LedgerQuery $ledger): array
    {
        $vendor = $row->vendor;
        $last4  = trim((string) ($vendor->tax_id_last4 ?? ''));

        return [
            'name'           => $vendor->displayTitle(),
            'url'            => $vendor->adminEditUrl(),
            'taxId'          => $last4 === '' ? '' : trim($vendor->taxIdKindLabel() . ' ending ' . $last4),
            'missingTaxId'   => $row->isMissing(Form1099Row::MISSING_TAX_ID),
            'missingAddress' => $row->isMissing(Form1099Row::MISSING_ADDRESS),
            'archived'       => $row->archived,
            'paid'           => $ledger->format($row->paid),
            'byCard'         => $row->byCard->isZero() ? '' : $ledger->format($row->byCard),
            'over'           => $row->over,
        ];
    }

    // -- The Year-end tab

    /**
     * The Year-end tab (modules/taxes.md 4): the fiscal year, the
     * current one or ?fy=; the checklist, each item counted in code
     * with the screen that settles it; the year on the lines of
     * Schedule C with last year beside it; and the close, with the
     * same figures and rules as the Periods tab's (the closing entry
     * that stands, the net it moved or would move, the lock date), so
     * the two screens can never disagree. The close's modal says how
     * many checklist items are still open.
     *
     * @return array<string, mixed>
     */
    private function yearEndData(PaginatedResult $result): array
    {
        $periods = new PeriodService();
        $ledger  = new LedgerQuery();
        $current = $periods->fiscalYearOf(current_time('Y-m-d'));

        $years = (new PeriodRepository())->fiscalYears();
        if (!in_array($current, $years, true)) {
            $years[] = $current;
        }
        rsort($years);

        $fy = (int) $result->filters->getValue('fiscal_year', 0);
        if (!in_array($fy, $years, true)) {
            $fy = $current;
        }

        [$from, $to] = $periods->fiscalYearBounds($fy);
        $lock        = $periods->lockDate();
        $closing     = $periods->closingEntry($fy);
        $yearLocked  = $lock !== null && $to <= $lock;
        $net         = $closing instanceof JournalEntry ? $periods->closingMoved($closing) : $ledger->profitAndLoss($from, $to);
        $items       = (new ChartService())->isReady() ? Checklist::for($fy) : [];
        $open        = count(array_filter($items, static fn(array $item): bool => !$item['done']));

        return [
            'fiscalYear'    => $fy,
            'fiscalYears'   => $years,
            'yearFromLabel' => FormatUtils::date($from),
            'yearToLabel'   => FormatUtils::date($to),
            'checklist'     => $items,
            'openItems'     => $open,
            'scheduleC'     => (new ChartService())->isReady() ? $this->scheduleC($fy, $ledger) : null,
            'closing'       => $closing instanceof JournalEntry ? [
                'reference' => (string) $closing->reference,
                'date'      => FormatUtils::date((string) $closing->entry_date),
                'url'       => admin_url('admin.php?page=tssg-journal-view&id=' . (int) $closing->id),
            ] : null,
            'yearLocked'    => $yearLocked,
            'lockDateLabel' => $lock === null ? 'None' : FormatUtils::date($lock),
            'netLabel'      => $ledger->format($net->isNegative() ? $net->negate() : $net),
            'netIsProfit'   => !$net->isNegative(),
            'netIsZero'     => $net->isZero(),
            'canClose'      => Access::can(Access::CAP_FEATURES) && !$closing instanceof JournalEntry && !$yearLocked && !$net->isZero() && $periods->hasEnded($fy),
            'yearEnded'     => $periods->hasEnded($fy),
            'canReopen'     => Access::can(Access::CAP_ADMIN) && $closing instanceof JournalEntry && !$yearLocked,
            'periodsUrl'    => admin_url('admin.php?page=tssg-accounting&tab=periods&fy=' . $fy),
        ];
    }

    /**
     * Schedule C as the tab draws it: each line with the year's
     * figure as invoiced and as paid, last year's beside them and
     * the accounts behind it, the accounts with a figure and no
     * line, the net profit, and, for a chart with no tax line, the
     * totals by group in the lines' place. A line that takes away
     * from the profit reads as a plain figure under its own label,
     * as the form prints it.
     *
     * @return array<string, mixed>
     */
    private function scheduleC(int $fiscalYear, LedgerQuery $ledger): array
    {
        $both    = ScheduleC::sideBySide($fiscalYear);
        $figures = $both['accrual'];
        $cash    = $both['cash'];

        // The cash view's own income line is no account, so it has no page.
        $account = static fn(array $account): array => [
            'name'   => $account['name'],
            'url'    => $account['id'] > 0 ? admin_url('admin.php?page=tssg-account-edit&id=' . $account['id']) : '',
            'amount' => $ledger->format($account['accrual']),
            'cash'   => $ledger->format($account['cash']),
        ];

        $lines = [];
        foreach ($both['lines'] as $line) {
            $lines[] = [
                'line'     => $line['line'],
                'label'    => $line['label'],
                'amount'   => $ledger->format($line['accrual']),
                'cash'     => $ledger->format($line['cash']),
                'last'     => $ledger->format($line['last']),
                'accounts' => array_map($account, $line['accounts']),
            ];
        }

        $groups = [];
        foreach ($figures->groups as $type => $group) {
            $groups[] = [
                'label'  => $group['label'],
                'amount' => $ledger->format($group['amount']),
                'cash'   => isset($cash->groups[$type]) ? $ledger->format($cash->groups[$type]['amount']) : '',
                'last'   => $ledger->format($group['last']),
            ];
        }

        return [
            'hasLines'  => $figures->hasLines || $cash->hasLines,
            'lines'     => $lines,
            'unmapped'  => array_map($account, $both['unmapped']),
            'groups'    => $groups,
            // One row for two years, so the label covers both and a loss reads below zero.
            'netProfit' => $ledger->format($figures->netProfit),
            'cashNet'   => $ledger->format($cash->netProfit),
            'lastNet'   => $ledger->format($figures->lastNetProfit),
            'lastYear'  => $fiscalYear - 1,
            'reportUrl' => ReportLinks::url(ScheduleCReport::class, ['year' => $fiscalYear]),
        ];
    }

    // -- The Rates tab

    /**
     * The Rates tab (modules/taxes.md 4): the rates and the agencies
     * of the live or the archived view, each group read whole (a
     * business has a handful of either), the counts the toggle shows,
     * the note under the Rates heading on what a new invoice starts
     * at, and what the two modals open with.
     *
     * @return array<string, mixed>
     */
    private function ratesData(PaginatedResult $result): array
    {
        $archived = $result->filters->has('has_archived_at');
        $rates    = new TaxRateRepository();
        $agencies = new TaxAgencyRepository();
        $start    = (new PeriodService())->booksStartDate();

        $agencyOptions = [];
        foreach ($agencies->findLive() as $agency) {
            $agencyOptions[(int) $agency->id] = $agency->displayTitle();
        }

        return [
            'showArchived'  => $archived,
            'liveCount'     => $rates->countLive() + $agencies->countLive(),
            'archivedCount' => $rates->countArchived() + $agencies->countArchived(),
            'rateRows'      => $archived ? $rates->findArchived() : $rates->findLive(),
            'agencyRows'    => $archived ? $agencies->findArchived() : $agencies->findLive(),
            'startNote'     => $this->startNote($rates),
            'agencyOptions' => $agencyOptions,
            'cadences'      => TaxAgency::CADENCE_LABELS,
            // A new rate applies from the Books start date, or from today without one.
            'fromDefault'   => $start ?? current_time('Y-m-d'),
            'today'         => current_time('Y-m-d'),
        ];
    }

    /** "New invoices start at Charleston 9%.", or what they start at while no rate is the default. */
    private function startNote(TaxRateRepository $rates): string
    {
        if (!Settings::bool(SettingKeys::TAX_ENABLED, true)) {
            return 'Sales tax is off in Settings > Billing, so new invoices charge none.';
        }

        $default = $rates->findDefault();
        if ($default instanceof TaxRate) {
            return 'New invoices start at ' . $default->labelWithPercent() . '.';
        }

        $percent = Percent::normalise(Settings::string(SettingKeys::TAX_RATE, '0')) ?? '0.0000';

        return Percent::isZero($percent)
            ? 'No rate yet, so new invoices charge no tax.'
            : 'No rate yet: new invoices start at the Billing tab\'s ' . Percent::label($percent) . '.';
    }

    /** '1 period', '3 periods'. */
    private static function count(int $n, string $noun, ?string $plural = null): string
    {
        return $n . ' ' . ($n === 1 ? $noun : ($plural ?? $noun . 's'));
    }
}
