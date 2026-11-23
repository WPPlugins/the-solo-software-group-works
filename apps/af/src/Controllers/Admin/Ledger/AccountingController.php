<?php
// src/Controllers/Admin/Ledger/AccountingController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Af\AI\Review\MonthEndNotes;
use TSSG\Works\Af\Components\OpeningGrid;
use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\JournalService;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Ledger\MonthEnd\Checklist as MonthEndChecklist;
use TSSG\Works\Af\Ledger\MonthEnd\MonthEnd;
use TSSG\Works\Af\Ledger\OpeningRows;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Model\Period;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Reports\GeneralLedgerReport;
use TSSG\Works\Af\Reports\JournalReport;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\JournalEntryRepository;
use TSSG\Works\Af\Repository\PeriodRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Tasks\ReconcileBillingPostings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Reports\ReportLinks;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Pagination\PaginatedResult;

/**
 * The Accounting page (modules/ledger.md 4): one tabbed list in the
 * Campaigns mould, switching by reload with ?tab=. The Chart tab has
 * two shapes. The overview groups the chart by type in LEDGER.md 1.1
 * order, each group read on its own (AccountRepository::firstOfType()
 * and countByType(), since a paginated read caps at a hundred rows
 * and drops the oldest, the system accounts): twelve accounts or
 * fewer show whole, a bigger group shows ten and a View all link. The
 * link opens the type's own page, this tab with ?type=, on the full
 * list stack over Account, which ListHandler pages at the features
 * tier (AfApp::readCaps()) while the chart's writes stay a Works
 * Admin's. The Journal tab is the full list stack over JournalEntry,
 * newest first; the Periods tab is the workflow of ledger.md 4. The
 * Unposted pill counts posting rows claimed and not completed older
 * than the walk's interval (ledger.md 15, question 8) and opens the
 * Journal tab on the sources behind them.
 */
class AccountingController extends AbstractListController
{
    protected bool $hasDrafts = false;
    protected bool $hasTrash  = false;

    /** A group this size or smaller shows whole; a bigger one shows GROUP_SHOWN and View all. */
    private const GROUP_WHOLE = 12;
    private const GROUP_SHOWN = 10;

    /** The chart's row template, which ListHandler renders for paging and search (AfApp::rowTemplates()). */
    public const ACCOUNT_ROWS = 'admin.modules.ledger.accounting-account-rows';

    /** The page opens at the features tier whatever the active tab's model reads at. */
    protected function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.ledger.accounting-page';
    }

    protected function pageTitle(): string
    {
        return 'Accounting';
    }

    protected function menuTitle(): string
    {
        return 'Accounting';
    }

    protected function menuSlug(): string
    {
        return 'tssg-accounting';
    }

    protected function tabs(): array
    {
        return [
            'accounts' => [
                'label'             => 'Chart of accounts',
                'modelClass'        => Account::class,
                'editSlugPrefix'    => 'tssg-account-edit',
                'rowTemplate'       => self::ACCOUNT_ROWS,
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => 'No accounts yet. Finish Books setup to create your starting chart.',
                'searchPlaceholder' => 'Search accounts...',
                'defaultSort'       => ['field' => 'name', 'dir' => 'ASC'],
                'filters' => [
                    'search'          => 'search',
                    'has_archived_at' => 'archived',
                    'type'            => 'type',
                ],
                'columns' => self::searchColumns(),
            ],

            'journal' => [
                'label'             => 'Journal',
                'modelClass'        => JournalEntry::class,
                'editSlugPrefix'    => 'tssg-journal-view',
                'rowTemplate'       => null,
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => 'No journal entries yet. The first sale the CRM records posts one.',
                'searchPlaceholder' => 'Search by reference or memo...',
                'defaultSort'       => ['field' => 'id', 'dir' => 'DESC'],
                'filters' => [
                    'search'           => 'search',
                    'entry_date_range' => 'date_range',
                    'kind'             => 'kind',
                    'account_id'       => 'account',
                    'source_type'      => 'source',
                    'unposted'         => 'unposted',
                ],
                // On a phone the card reads the reference with the total
                // beside it, then the date, the type and the memo.
                'columns' => [
                    ['key' => 'reference',  'label' => 'Reference'],
                    ['key' => 'entry_date', 'label' => 'Date',   'callback' => 'dateDisplay', 'card' => 'start'],
                    [
                        'key'          => 'kind',
                        'label'        => 'Type',
                        'callback'     => 'kindLabel',
                        'render'       => 'badge',
                        'badge_prefix' => 'kind',
                        'card'         => 'end',
                    ],
                    ['key' => 'memo',       'label' => 'Memo', 'card' => 'wide'],
                    ['key' => 'source',     'label' => 'Source', 'callback' => 'sourceReference', 'sortable' => false, 'card' => 'hide'],
                    ['key' => 'total',      'label' => 'Total',  'callback' => 'formattedTotal', 'align' => 'right', 'sortable' => false, 'card' => 'aside'],
                ],
            ],

            'periods' => [
                'label'             => 'Periods',
                'modelClass'        => Period::class,
                'editSlugPrefix'    => 'tssg-accounting',
                'rowTemplate'       => null,
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => '',
                'searchPlaceholder' => '',
                'filters'           => ['fiscal_year' => 'fy'],
                'columns'           => [],
            ],
        ];
    }

    // -- Pills and Add New

    /** Account for a Works Admin, whose page it is; Journal entry for everyone who opens Accounting. */
    protected function getAddNewOptions(): array
    {
        $options = [];

        if (Access::can(Access::CAP_ADMIN)) {
            $options[] = ['label' => 'Account', 'slug' => 'tssg-account-edit'];
        }

        $options[] = ['label' => 'Journal entry', 'slug' => 'tssg-journal-edit'];

        return $options;
    }

    protected function activityLogClass(): ?string
    {
        return LedgerActivityLog::class;
    }

    protected function activityPill(): ?array
    {
        return ['label' => 'Activity', 'slug' => 'tssg-accounting-activity'];
    }

    /**
     * Posting issues first, in danger tone and only while anything
     * waits: posting rows started and not completed for longer than
     * the task's interval, which is what an interrupted posting looks
     * like; the pill opens the Journal tab on the documents behind
     * them. Then Unapplied deposits, in warning tone and only while
     * any deposit no live invoice uses is held, opening the Customer
     * Deposits account at its list; work to do, not a failure, so it
     * is never counted in Posting issues. Then the Activity pill.
     */
    protected function getLogPills(array $viewCounts): array
    {
        $count = (new PostingRepository())->countUnposted(ReconcileBillingPostings::INTERVAL_SECONDS);
        $pills = [];

        if ($count > 0) {
            $pills[] = [
                'label'      => 'Posting issues',
                'slug'       => 'tssg-accounting',
                'count'      => $count,
                'extraQuery' => 'tab=journal&unposted=1',
                'tone'       => 'danger',
            ];
        }

        $unapplied = count((new LedgerQuery())->unappliedDeposits());
        if ($unapplied > 0) {
            $deposits = (new ChartService())->systemAccount(SystemAccounts::CUSTOMER_DEPOSITS);
            $pills[]  = [
                'label'      => 'Unapplied deposits',
                'slug'       => 'tssg-account-edit',
                'count'      => $unapplied,
                'extraQuery' => 'id=' . (int) $deposits->id . '#tssg-account-unapplied-deposits',
                'tone'       => 'warning',
            ];
        }

        return array_merge($pills, parent::getLogPills($viewCounts));
    }

    // -- Tab data

    protected function afterDataLoaded(PaginatedResult $result, array $viewData): array
    {
        return match ($this->activeTabKey()) {
            'accounts' => $this->chartData($result),
            'journal'  => $this->journalData($result),
            'periods'  => $this->periodsData($result),
            default    => [],
        };
    }

    /**
     * The Chart tab's data in one of two shapes (modules/ledger.md 4).
     * With ?type= the tab is the type's own page and the paginated
     * result is its list; otherwise the overview reads each type's
     * count and first rows itself, so a chart of any size shows every
     * account somewhere. Nothing on the chart is deleted, so the
     * list's delete flags are off whatever tier the person holds; each
     * group's heading opens the type's page, an admin gets an Add
     * account button at each group's upper right, which opens the
     * quick-add modal, and the modal's More options carries the
     * signed Add New URL.
     *
     * @return array<string, mixed>
     */
    private function chartData(PaginatedResult $result): array
    {
        $repo     = new AccountRepository();
        $archived = $result->filters->has('has_archived_at');
        $type     = (string) $result->filters->getValue('type', '');
        $canAdd   = Access::can(Access::CAP_ADMIN);
        $counts   = $repo->countByType($archived);

        $common = [
            'showArchived'   => $archived,
            'liveCount'      => $repo->countAll(false),
            'archivedCount'  => $repo->countAll(true),
            'showCode'       => $repo->anyCoded(),
            'canAdd'         => $canAdd,
            'searching'      => $result->filters->has('search'),
            'chartUrl'       => $this->chartUrl($archived),
            'subtypesJson'   => wp_json_encode(Account::subtypeLabels()),
            'typeLabelsJson' => wp_json_encode(Account::TYPE_LABELS),
            'typeNounsJson'  => wp_json_encode(Account::TYPE_NOUNS),
            'canDelete'      => false,
            'canHardDelete'  => false,
        ];

        if (isset(Account::SUBTYPES[$type])) {
            return [
                'chartMode'     => 'type',
                'chartType'     => $type,
                'chartGroups'   => [],
                'typeLabel'     => ucfirst(Account::typeNounFor($type)),
                'typeHint'      => Account::typeHintFor($type),
                'typeCount'     => $counts[$type] ?? 0,
                'liveCount'     => $repo->countByType(false)[$type] ?? 0,
                'archivedCount' => $repo->countByType(true)[$type] ?? 0,
                'listColumns'   => self::groupColumns($type),
                'addLabel'      => 'Add ' . Account::typeNounFor($type) . ' account',
                'addUrl'        => $canAdd ? AbstractEditController::newRecordUrl('tssg-account-edit', ['type' => $type]) : '',
            ] + $common;
        }

        $groups = [];
        foreach (array_keys(Account::SUBTYPES) as $groupType) {
            $count = $counts[$groupType] ?? 0;
            if ($count === 0) {
                continue;
            }
            $whole   = $count <= self::GROUP_WHOLE;
            $typeUrl = $this->chartUrl($archived, $groupType);

            $groups[] = [
                'type'       => $groupType,
                'label'      => Account::typeLabelFor($groupType),
                'hint'       => Account::typeHintFor($groupType),
                'noun'       => Account::typeNounFor($groupType),
                'count'      => $count,
                'rows'       => $repo->firstOfType($groupType, $archived, $whole ? null : self::GROUP_SHOWN),
                'columns'    => self::groupColumns($groupType),
                'typeUrl'    => $typeUrl,
                'viewAllUrl' => $whole ? '' : $typeUrl,
                'addLabel'   => 'Add ' . Account::typeNounFor($groupType) . ' account',
                'addUrl'     => $canAdd ? AbstractEditController::newRecordUrl('tssg-account-edit', ['type' => $groupType]) : '',
            ];
        }

        return [
            'chartMode'   => 'overview',
            'chartType'   => '',
            'chartGroups' => $groups,
            'listColumns' => self::searchColumns(),
            'addLabel'    => '',
            'addUrl'      => '',
        ] + $common;
    }

    /** The Chart tab's URL on the live or archived view, for the whole chart or one type's page. */
    private function chartUrl(bool $archived, ?string $type = null): string
    {
        $args = ['page' => 'tssg-accounting', 'tab' => 'accounts'];
        if ($type !== null) {
            $args['type'] = $type;
        }
        if ($archived) {
            $args['archived'] = '1';
        }

        return add_query_arg($args, admin_url('admin.php'));
    }

    /**
     * The columns of a group's table and of the type's page: no Type
     * (the heading says it), Code drawn only once any account has one
     * (x-tssg.account-row), and the figure labelled for the type:
     * Balance as of today for a balance sheet type, This year for a
     * profit and loss one (modules/ledger.md 4).
     *
     * @return list<array<string, mixed>>
     */
    public static function groupColumns(string $type): array
    {
        $profitAndLoss = in_array($type, Account::PROFIT_AND_LOSS_TYPES, true);

        return [
            ['key' => 'name',    'label' => 'Name'],
            ['key' => 'code',    'label' => 'Code'],
            ['key' => 'subtype', 'label' => 'Subtype', 'sortable' => false],
            ['key' => 'balance', 'label' => $profitAndLoss ? 'This year' : 'Balance', 'align' => 'right', 'sortable' => false],
        ];
    }

    /**
     * The columns of the one search over every account: the Type
     * column returns, since the rows come from every group.
     *
     * @return list<array<string, mixed>>
     */
    private static function searchColumns(): array
    {
        return [
            ['key' => 'name',    'label' => 'Name'],
            ['key' => 'type',    'label' => 'Type'],
            ['key' => 'subtype', 'label' => 'Subtype', 'sortable' => false],
            ['key' => 'code',    'label' => 'Code'],
            ['key' => 'balance', 'label' => 'Balance', 'align' => 'right', 'sortable' => false],
        ];
    }

    /**
     * The journal page's totals and sources in one query each, seeded
     * onto the models so the column callbacks make no query per row
     * (the Campaigns seed mould); with unposted=1 the interrupted
     * posting rows the Posting issues pill counted draw above the
     * table.
     *
     * @return array<string, mixed>
     */
    private function journalData(PaginatedResult $result): array
    {
        $ids = [];
        foreach ($result->items as $entry) {
            if ($entry instanceof JournalEntry && $entry->id) {
                $ids[] = (int) $entry->id;
            }
        }

        if ($ids !== []) {
            $repo = new JournalEntryRepository();
            JournalEntry::seedTotals($repo->totalsForEntries($ids));
            JournalEntry::seedSources($repo->sourcesForEntries($ids), $ids);
        }

        $showUnposted = (string) $result->filters->getValue('unposted', '') === '1';
        $unpostedRows = [];

        if ($showUnposted) {
            foreach ((new PostingRepository())->findUnposted(ReconcileBillingPostings::INTERVAL_SECONDS) as $row) {
                $unpostedRows[] = [
                    'label'     => $row->reference ?: (Posting::sourceLabelFor((string) $row->source_type) . ' ' . (int) $row->source_id),
                    'type'      => Posting::sourceLabelFor((string) $row->source_type),
                    'startedAt' => FormatUtils::date($row->postedAtLocal(), 'M j, Y g:i A'),
                ];
            }
        }

        return [
            'showUnposted'  => $showUnposted,
            'unpostedRows'  => $unpostedRows,
            'unpostedHours' => (int) round(ReconcileBillingPostings::INTERVAL_SECONDS / 3600),
            'canRunWalk'    => Access::can(Access::CAP_FEATURES),
            'canDelete'     => false,
            'canHardDelete' => false,
            'reportLinks'   => ReportLinks::for([
                ['Journal', JournalReport::class],
                ['General Ledger', GeneralLedgerReport::class],
            ]),
        ];
    }

    /**
     * The Periods tab as the ordered workflow of ledger.md 4: the
     * fiscal year and the Books start date as the settings hold them,
     * the lock date and the first open day, the months of the fiscal
     * year shown (the current one, or ?fy= through the tab's own
     * filter map) with their state and totals, the year-end close and
     * what it would move, and the opening balances grid prefilled from
     * the standing opening entry.
     *
     * @return array<string, mixed>
     */
    private function periodsData(PaginatedResult $result): array
    {
        $periods = new PeriodService();
        $query   = new LedgerQuery();
        $repo    = new PeriodRepository();
        $lock    = $periods->lockDate();
        $today   = current_time('Y-m-d');
        $start   = Settings::string(SettingKeys::AF_BOOKS_START_DATE, '');
        $current = $periods->fiscalYearOf($today);

        $years = $repo->fiscalYears();
        if (!in_array($current, $years, true)) {
            $years[] = $current;
        }
        rsort($years);

        $fy = (int) $result->filters->getValue('fiscal_year', 0);
        if (!in_array($fy, $years, true)) {
            $fy = $current;
        }

        [$from, $to] = $periods->fiscalYearBounds($fy);
        $closing     = $periods->closingEntry($fy);
        $yearLocked  = $lock !== null && $to <= $lock;
        // Closed, the year's own profit and loss lines net to zero, so
        // the figure shown is what the closing entry moved to Retained
        // Earnings; open, it is the live net the close would move.
        $net = $closing instanceof JournalEntry
            ? $periods->closingMoved($closing)
            : $query->profitAndLoss($from, $to);
        $month       = sprintf('%04d-%02d-01', (int) gmdate('Y'), $periods->fiscalYearStartMonth());

        $openingRows = $this->openingRows();

        return [
            'fiscalYearStartLabel' => FormatUtils::date($month, 'F'),
            'booksStartLabel'      => $start === '' ? 'Not set' : FormatUtils::date($start),
            'booksStartSet'        => $start !== '',
            'settingsUrl'          => admin_url('admin.php?page=tssg-settings&tab=af_accounting'),
            'lockDate'             => $lock ?? '',
            'lockDateMin'          => !JournalService::isDate($start) ? '' : (new \DateTimeImmutable($start))->modify('-1 day')->format('Y-m-d'),
            'lockDateMax'          => $today,
            'lockDateLabel'        => $lock === null ? 'None' : FormatUtils::date($lock),
            'closedYears'          => $periods->closedYears(),
            'firstOpenDayLabel'    => FormatUtils::date($periods->firstOpenDay()),
            'fiscalYear'           => $fy,
            'fiscalYears'          => $years,
            'yearFromLabel'        => FormatUtils::date($from),
            'yearToLabel'          => FormatUtils::date($to),
            'yearEnd'              => $to,
            'months'               => $this->months($from, $to, $lock, $today, $closing instanceof JournalEntry, $query),
            'closing'              => $closing instanceof JournalEntry ? [
                'reference' => (string) $closing->reference,
                'date'      => FormatUtils::date((string) $closing->entry_date),
                'url'       => admin_url('admin.php?page=tssg-journal-view&id=' . (int) $closing->id),
            ] : null,
            'yearLocked'           => $yearLocked,
            'netLabel'             => $query->format($net->isNegative() ? $net->negate() : $net),
            'netIsProfit'          => !$net->isNegative(),
            'netIsZero'            => $net->isZero(),
            'canMoveLock'          => Access::can(Access::CAP_ADMIN),
            'canClose'             => Access::can(Access::CAP_FEATURES) && !$closing instanceof JournalEntry && !$yearLocked && !$net->isZero() && $periods->hasEnded($fy),
            'yearEnded'            => $periods->hasEnded($fy),
            'canReopen'            => Access::can(Access::CAP_ADMIN) && $closing instanceof JournalEntry && !$yearLocked,
            'canPostOpening'       => Access::can(Access::CAP_FEATURES) && $start !== '',
            'openingRows'          => $openingRows,
            'openingHasArchived'   => in_array(true, array_column($openingRows, 'archived'), true),
            'openingStanding'      => $this->openingStanding(),
            'monthEnd'             => $this->monthEndData($start, $today),
            'canLockMonth'         => Access::can(Access::CAP_ADMIN),
            // The notes press is paid and stripped from the free build
            // with its partial, which the section reaches by @includeIf.
            'monthNotes'           => class_exists(MonthEndNotes::class) ? MonthEndNotes::panel() : null,
            'canDelete'            => false,
            'canHardDelete'        => false,
        ];
    }

    /**
     * The month-end section (modules/month-end.md 4): the month just
     * ended with its checklist while it is open; once it is locked, or
     * before the books' first month has ended, the one line that says
     * when the next checklist opens.
     *
     * @return array<string, mixed>
     */
    private function monthEndData(string $start, string $today): array
    {
        $month = MonthEnd::justEnded($today);

        if (!$month instanceof MonthEnd) {
            $first = JournalService::isDate($start) ? substr($start, 0, 7) . '-01' : $today;
            $opens = (new \DateTimeImmutable($first))->modify('+1 month')->format('Y-m-d');

            return [
                'state' => 'none',
                'line'  => 'The first month-end checklist opens on ' . FormatUtils::date($opens, 'F j') . ', once ' . FormatUtils::date($first, 'F') . ', the books\' first month, has ended.',
            ];
        }

        if ($month->locked) {
            return [
                'state' => 'locked',
                'line'  => $month->label . ' is locked. ' . $month->nextLabel() . '\'s checklist opens on ' . $month->nextOpensLabel() . '.',
            ];
        }

        $items = MonthEndChecklist::for($month);
        $open  = array_values(array_column(array_filter($items, static fn(array $item): bool => !$item['done']), 'label'));

        return [
            'state'         => 'open',
            'month'         => $month->month,
            'label'         => $month->label,
            'toLabel'       => $month->toLabel(),
            'alsoLocks'     => $month->alsoLocks,
            'alsoLocksMany' => str_contains($month->alsoLocks, ' and ') || str_contains($month->alsoLocks, ' to '),
            'items'         => $items,
            'open'          => $open,
            'summary'       => match (count($open)) {
                0       => 'Everything for ' . $month->label . ' is done.',
                1       => 'One of ' . count($items) . ' is still open.',
                default => count($open) . ' of ' . count($items) . ' are still open.',
            },
        ];
    }

    /**
     * The twelve months of a fiscal year, each with its state and the
     * entries and debits posted in it. Every month of a closed year is
     * closed; a month ending on or before the lock date is locked (a
     * period row is materialised only once something posts into it,
     * so the lock date decides, not the row); a month that has not
     * begun is ahead; the rest are open.
     *
     * @return list<array{label: string, state: string, entries: int, debits: string}>
     */
    private function months(string $from, string $to, ?string $lock, string $today, bool $yearClosed, LedgerQuery $query): array
    {
        $totals = $query->monthTotals($from, $to);
        $months = [];
        $cursor = new \DateTimeImmutable($from);

        for ($i = 0; $i < 12; $i++) {
            $monthStart = $cursor->format('Y-m-01');
            $monthEnd   = $cursor->modify('last day of this month')->format('Y-m-d');
            $sums       = $totals[$cursor->format('Y-m')] ?? null;

            if ($yearClosed) {
                $state = 'closed';
            } elseif ($lock !== null && $monthEnd <= $lock) {
                $state = 'locked';
            } elseif ($monthStart > $today && $sums === null) {
                $state = 'ahead';
            } else {
                $state = 'open';
            }

            $months[] = [
                'label'   => $cursor->format('F Y'),
                'state'   => $state,
                'entries' => $sums['entries'] ?? 0,
                'debits'  => $sums === null ? '' : $query->format($sums['debits']),
            ];

            $cursor = $cursor->modify('first day of next month');
        }

        return $months;
    }

    /**
     * The opening balances grid's rows (x-tssg.opening-grid): every
     * live balance sheet account but Opening Balance Equity, which
     * takes the other side, each prefilled from the standing opening
     * entry with its whole figure and, on a bank, cash or card
     * account, the checks and deposits it was posted with as not
     * cleared; after them each archived account the standing entry
     * names, read-only, whose figure posting again carries forward
     * (PeriodService::postOpeningBalances()).
     *
     * @return list<array<string, mixed>>
     */
    private function openingRows(): array
    {
        $standing = (new JournalEntryRepository())->findStandingOpening();

        [$balances, $uncleared] = $standing instanceof JournalEntry
            ? OpeningRows::fromEntry($standing, (string) $standing->currency)
            : [[], []];

        return OpeningGrid::rowsFor($balances, $uncleared);
    }

    /** @return array{reference: string, date: string, url: string}|null the opening entry that stands */
    private function openingStanding(): ?array
    {
        $standing = (new JournalEntryRepository())->findStandingOpening();

        return $standing instanceof JournalEntry ? [
            'reference' => (string) $standing->reference,
            'date'      => FormatUtils::date((string) $standing->entry_date),
            'url'       => admin_url('admin.php?page=tssg-journal-view&id=' . (int) $standing->id),
        ] : null;
    }
}
