<?php
// src/Controllers/Admin/Setup/BooksSetupController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Setup;

defined('ABSPATH') || exit;

use TSSG\Works\Af\AfApp;
use TSSG\Works\Af\Banking\BankingService;
use TSSG\Works\Af\Components\OpeningGrid;
use TSSG\Works\Af\Controllers\Admin\Taxes\TaxesController;
use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Items\ItemAccounts;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\OpeningRows;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\JournalEntryRepository;
use TSSG\Works\Af\Repository\TaxAgencyRepository;
use TSSG\Works\Af\Repository\TaxRateRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Af\Setup\SetupService;
use TSSG\Works\Af\Tax\Percent;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\AppSwitch;
use TSSG\Works\Bootstrap\Edition;
use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Bootstrap\WizardSteps;
use TSSG\Works\Contracts\Items;
use TSSG\Works\Controllers\Admin\Abstract\AbstractController;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\ImportExport\Move\Move as MovePage;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;

/**
 * The Books setup wizard (modules/setup.md 4): first entry into
 * Books, named by AfApp::setupWizard(). A hidden page, a Works
 * Admin's, drawn on core's wizard shell (wizard-layout.blade.php,
 * wizard.js) with eight panels of Books' own: one render, one step
 * shown, the open step mirrored in ?step= so a reload returns to
 * it. Until Finish every page Books owns sends a Works Admin here
 * (core's SetupRedirect), and Not now in the masthead is core's
 * tssg_app_setup_decline.
 *
 * The steps save through Handlers\SetupHandler and the handlers
 * their modules already have. After Finish the same page opens in
 * review: every step complete on the rail, nothing left to skip.
 */
class BooksSetupController extends AbstractController
{
    public const SLUG = 'tssg-books-setup';

    /** How many of the Library's items the Income step lists; the rest are set on each item's page. */
    private const ITEMS_LISTED = 50;

    protected function capability(): string
    {
        return Access::CAP_ADMIN;
    }

    /** The chart is the first thing the wizard makes; the page's tier is its own (capability()). */
    protected function modelClass(): string
    {
        return Account::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.setup.books-setup';
    }

    protected function pageTitle(): string
    {
        return 'Set up Books';
    }

    protected function menuTitle(): string
    {
        return '';
    }

    protected function menuSlug(): string
    {
        return self::SLUG;
    }

    public function render(): void
    {
        // The page is registered under this capability and core
        // refuses the request before this runs; the check is restated
        // here, where the page is drawn.
        if (!current_user_can($this->capability())) {
            wp_die('You do not have permission to access this page.', 'Access denied', ['response' => 403]);
        }

        $live     = BooksSetup::isLive();
        $steps    = SetupService::STEPS;
        $service  = new SetupService();
        $progress = BooksSetup::progress();

        tssg_works_display_view($this->viewPath(), [
            'brandUrl'        => AssetConfig::brandMark(),
            'productName'     => Edition::name(),
            'wizardTitle'     => $live ? 'Books setup' : 'Set up Books',
            'wizardSubtitle'  => $live
                ? 'How Books was set up. The start date and the currency are fixed; the rest is changed on its own page.'
                : 'Two answers start your books. Everything after them can wait.',
            'wizardSkipLabel' => $live ? '' : 'Not now',
            'appSlug'         => AfApp::SLUG,
            'steps'           => $steps,
            'resumeStep'      => $this->resumeStep(array_keys($steps), $progress, $live),
            'isLive'          => $live,
        ] + $this->welcome($service, $progress) + $this->business($service) + $this->chart($service) + $this->accounts($service) + $this->taxes($service) + $this->opening($progress, $live) + $this->income() + self::doneData($service));
    }

    // -- The last step

    /**
     * What the last step's body draws (partials.setup-done-body),
     * for the page and for SetupHandler, which redraws the body each
     * time the step is opened and answers it fresh: the answers, the
     * step Finish still needs, what will post, and after Finish the
     * first read's progress line and where to start. The Books
     * dashboard is not one of the places to start: the step's own
     * button leads there, and two controls for one place read as two
     * places.
     *
     * @return array<string, mixed>
     */
    public static function doneData(SetupService $service): array
    {
        $live    = BooksSetup::isLive();
        $periods = new PeriodService();
        $start   = $periods->booksStartDate();

        $willPost = [];
        if (!$live && $start !== null) {
            $willPost = $service->preview($start)->sentences();

            $kept = BooksSetup::progress()['opening'] ?? [];
            if (is_array($kept) && $kept !== []) {
                $willPost[] = 'The opening balances post as one entry, dated ' . FormatUtils::date((string) $periods->dayBeforeStart()) . '.';
            }
        }

        $links = [];
        if ($live) {
            $links[] = [
                'label' => 'Add an expense',
                'note'  => 'What the business spends goes in as expenses and bills.',
                'url'   => AbstractEditController::newRecordUrl('tssg-expense-edit'),
            ];
            if (SetupService::hasBanking()) {
                $links[] = [
                    'label' => 'Import a statement',
                    'note'  => 'Bank and card lines come in from a file and are matched to what Books holds.',
                    'url'   => admin_url('admin.php?page=tssg-bank-import'),
                ];
            }
            if (!empty($service->finished()['quickbooks']) && MovePage::cards(MovePage::QUICKBOOKS) !== []) {
                $links[] = [
                    'label' => 'Import the rest from QuickBooks',
                    'note'  => 'Vendors, customers, items, and the invoices and bills still unpaid, each from a file QuickBooks exports.',
                    'url'   => MovePage::url(self::SLUG),
                ];
            }
        }

        return [
            'isLive'        => $live,
            'doneRows'      => $service->summary(),
            'doneMissing'   => (string) ($live ? '' : $service->missingStep()),
            'doneWillPost'  => $willPost,
            'doneStartUrls' => $links,
            'doneReading'   => $live ? SetupService::backfillLine($service->backfill()) : '',
            'billingUrl'    => AppSwitch::settingsTabUrl('billing'),
            'booksUrl'      => self::booksUrl(),
        ];
    }

    /** The Books dashboard, with the switch into Books for a person who is in another app. */
    private static function booksUrl(): string
    {
        return AppSwitch::url(AfApp::SLUG);
    }

    // -- The steps' data

    /**
     * Welcome: when Books was set up and by whom, in review; the
     * QuickBooks switch as kept; whether the build carries Banking,
     * which one of the three lines names.
     *
     * @param  array<string, mixed> $progress
     * @return array<string, mixed>
     */
    private function welcome(SetupService $service, array $progress): array
    {
        return [
            'finished'   => $service->finished(),
            'quickbooks' => !empty($progress['quickbooks']),
            'hasBanking' => SetupService::hasBanking(),
        ];
    }

    /**
     * Business: the filing answer and whether it still moves; the
     * three proposed dates, each drawn whether or not it is offered
     * for the fiscal month, so the script can show the ones the
     * service answers; the date chosen, the first proposal until one
     * is; the basis, which follows the filing answer until a person
     * picks one; and what the chosen date would read from the CRM.
     *
     * @return array<string, mixed>
     */
    private function business(SetupService $service): array
    {
        $periods     = new PeriodService();
        $fiscalMonth = $periods->fiscalYearStartMonth();
        $choices     = $service->startChoices($fiscalMonth);
        $offered     = array_column($choices, null, 'key');
        $stored      = $periods->booksStartDate();
        $startDate   = $stored ?? ($choices[0]['date'] ?? substr(current_time('Y-m-d'), 0, 7) . '-01');
        $asksFiling  = SetupService::asksFiling();
        $filing      = $service->filing() ?? ($asksFiling ? ChartService::PRESET_SCHEDULE_C : ChartService::PRESET_GENERAL);
        $basis       = Settings::string(AfSettings::REPORT_BASIS, '');
        $thisYear    = (int) current_time('Y');

        $startRows = [];
        foreach (['year' => 'The start of this year', 'month' => 'The start of this month', 'first' => 'The month of your first invoice in Works'] as $key => $label) {
            $row         = $offered[$key] ?? null;
            $startRows[] = [
                'key'       => $key,
                'date'      => $row['date'] ?? '',
                'label'     => $row['label'] ?? $label,
                'dateLabel' => $row['dateLabel'] ?? '',
                'offered'   => $row !== null,
            ];
        }

        // Another month reaches back to the year before the first
        // invoice, or five years where there is none.
        $earliest = (int) substr((string) ($offered['first']['date'] ?? ''), 0, 4);
        $fromYear = min($earliest > 0 ? $earliest - 1 : $thisYear - 5, (int) substr($startDate, 0, 4));

        return [
            'asksFiling'       => $asksFiling,
            'filing'           => $filing,
            'filingFixed'      => (new ChartService())->isReady(),
            'filingLabels'     => SetupService::FILING_LABELS,
            'filingNotes'      => [
                ChartService::PRESET_SCHEDULE_C => 'A chart whose accounts follow the lines of Schedule C. The fiscal year is the calendar year.',
                ChartService::PRESET_GENERAL    => 'A general small business chart, with nothing tied to a tax form.',
            ],
            'startRows'        => $startRows,
            'startDate'        => $startDate,
            'startLabel'       => $stored === null ? '' : FormatUtils::date($stored),
            'startIsOther'     => !in_array($startDate, array_column($choices, 'date'), true),
            'otherMonth'       => (int) substr($startDate, 5, 2),
            'otherYear'        => (int) substr($startDate, 0, 4),
            'monthOptions'     => self::monthOptions(),
            'yearOptions'      => range($thisYear, $fromYear),
            'fiscalMonth'      => $fiscalMonth,
            'basis'            => $basis !== '' ? $basis : ($filing === ChartService::PRESET_SCHEDULE_C ? AfSettings::BASIS_CASH : AfSettings::BASIS_ACCRUAL),
            'basisTouched'     => $basis !== '',
            'currency'         => AfSettings::currency(),
            'billingUrl'       => AppSwitch::settingsTabUrl('billing'),
            'settingsUrl'      => Settings::sectionUrl('af_accounting'),
            'accountingUrl'    => admin_url('admin.php?page=tssg-accounting'),
            'previewSentences' => $service->preview($startDate)->sentences(),
        ];
    }

    /**
     * Chart: before the chart exists, the starting chart the filing
     * answer picks, type by type, with the Schedule C line beside
     * each account that has one, and the accounts Books posts to on
     * its own; once it exists, the chart as made, each type with the
     * label of its Add button, and the quick-add modal's maps.
     *
     * @return array<string, mixed>
     */
    private function chart(SetupService $service): array
    {
        $chart  = new ChartService();
        $ready  = $chart->isReady();
        $filing = $service->filing() ?? (SetupService::asksFiling() ? ChartService::PRESET_SCHEDULE_C : ChartService::PRESET_GENERAL);

        $data = [
            'chartReady'     => $ready,
            'chartLabel'     => ChartService::PRESET_LABELS[$filing] ?? '',
            'chartCount'     => 0,
            'presetLines'    => [],
            'presetGroups'   => [],
            'systemRows'     => [],
            'chartGroups'    => [],
            'optionalSteps'  => SetupService::optionalSteps(),
            'subtypesJson'   => wp_json_encode(Account::subtypeLabels()),
            'typeLabelsJson' => wp_json_encode(Account::TYPE_LABELS),
            'typeNounsJson'  => wp_json_encode(Account::TYPE_NOUNS),
        ];

        if ($ready) {
            $groups = [];
            foreach (Account::TYPE_LABELS as $type => $label) {
                $groups[$type] = ['type' => $type, 'label' => $label, 'accounts' => []];
            }
            foreach ((new AccountRepository())->chartOrder() as $row) {
                $account = $row['account'];
                if ($account->isArchived()) {
                    continue;
                }

                $groups[(string) $account->type]['accounts'][] = [
                    'name'   => (string) $account->name,
                    'note'   => $account->isSystem() ? 'Books posts here on its own' : $account->subtypeLabel(),
                    'system' => $account->isSystem(),
                    'child'  => $row['depth'] > 0,
                ];
                $data['chartCount']++;
            }
            $data['chartGroups'] = array_values($groups);

            return $data;
        }

        $groups = [];
        foreach (ChartService::presetRows($filing) as $row) {
            $groups[$row['type']]['label']      = Account::typeLabelFor($row['type']);
            $groups[$row['type']]['accounts'][] = [
                'name'  => $row['name'],
                'line'  => $row['tax_line'] === null ? '' : 'Schedule C line ' . $row['tax_line'],
                'child' => $row['parent'] !== null,
            ];
        }
        $data['presetGroups'] = array_values($groups);

        // What the starting chart holds, a sentence a type: the count,
        // and the names where they are few or the first three of many.
        foreach ($groups as $type => $group) {
            $names = array_column($group['accounts'], 'name');
            $count = count($names);
            $noun  = Account::TYPE_NOUNS[$type] . ($count === 1 ? ' account' : ' accounts');

            $data['presetLines'][] = $count . ' ' . $noun
                . ($count <= 3 ? ': ' . self::listOf($names) : ', such as ' . self::listOf(array_slice($names, 0, 3)))
                . '.';
        }
        $data['presetLines'][] = count(SystemAccounts::all()) . ' accounts Books posts to on its own, such as Sales and Accounts Receivable.';

        foreach (SystemAccounts::all() as $row) {
            $data['systemRows'][] = ['name' => $row['name'], 'note' => Account::typeLabelFor($row['type'])];
        }

        return $data;
    }

    /**
     * Accounts: the paying accounts made so far, the kinds the step
     * offers, and Pay out to, drawn only where Stripe is connected,
     * the build carries Banking and a bank account exists to choose.
     *
     * @return array<string, mixed>
     */
    private function accounts(SetupService $service): array
    {
        $paying = (new ChartService())->isReady() ? $service->payingAccounts() : [];
        $payout = [];
        foreach ($paying as $account) {
            if (!$account['card']) {
                $payout[(string) $account['account_id']] = $account['name'];
            }
        }

        return [
            'payingAccounts' => $paying,
            'accountKinds'   => SetupService::ACCOUNT_KINDS,
            'payoutShown'    => $payout !== []
                && class_exists(BankingService::class)
                && Settings::string(SettingKeys::STRIPE_SECRET_KEY, '') !== '',
            'payoutOptions'  => ['' => 'Undeposited Funds (not chosen)'] + $payout,
            'payoutValue'    => Settings::string(AfSettings::STRIPE_PAYOUT_ACCOUNT_ID, ''),
        ];
    }

    /**
     * Sales tax: whether tax is on for the business; what was set
     * up, where a rate or an agency exists (SetupService::taxLines());
     * else the modal's own defaults, the rate named after the Billing
     * percentage.
     *
     * @return array<string, mixed>
     */
    private function taxes(SetupService $service): array
    {
        $rates    = new TaxRateRepository();
        $agencies = new TaxAgencyRepository();
        $percent  = Percent::normalise(Settings::string(SettingKeys::TAX_RATE, '0')) ?? '0.0000';

        return [
            'taxEnabled'  => Settings::bool(SettingKeys::TAX_ENABLED, false),
            'taxSetUp'    => $rates->countEver() > 0 || $agencies->countLive() + $agencies->countArchived() > 0,
            'taxLines'    => $service->taxLines(),
            'taxCadences' => TaxAgency::CADENCE_LABELS,
            'taxRateName' => Percent::isZero($percent) ? 'Sales tax' : 'Sales tax ' . Percent::label($percent),
            'taxPercent'  => Percent::isZero($percent) ? '' : Percent::plain($percent),
            'taxesUrl'    => admin_url('admin.php?page=' . TaxesController::SLUG),
        ];
    }

    /**
     * Balances: the day before the Books start date; the grid's rows
     * for the accounts the step asks about, opened on what was kept;
     * whether More balances opens, which it does once a figure is
     * kept outside the paying accounts; and in review the opening
     * entry that stands, with the Periods tab's address.
     *
     * @param  array<string, mixed> $progress
     * @return array<string, mixed>
     */
    private function opening(array $progress, bool $live): array
    {
        $periods = new PeriodService();
        $day     = $periods->dayBeforeStart();
        $rows    = [];

        if (!$live && $day !== null && (new ChartService())->isReady()) {
            try {
                [$balances, $uncleared] = OpeningRows::read($progress['opening'] ?? [], AfSettings::currency());
            } catch (LedgerException $e) {
                [$balances, $uncleared] = [[], []];
            }

            $rows = OpeningGrid::rowsFor($balances, $uncleared, SetupService::NOT_ASKED, false);
        }

        $more = false;
        foreach ($rows as $row) {
            $more = $more || (!$row['paying'] && $row['value'] !== '') || $row['items'] !== [];
        }

        $standing = $live ? (new JournalEntryRepository())->findStandingOpening() : null;

        return [
            'startSet'         => $day !== null,
            'openingDay'       => $day === null ? '' : FormatUtils::date($day),
            'openingRows'      => $rows,
            'openingHasPaying' => in_array(true, array_column($rows, 'paying'), true),
            'openingHasMore'   => $more,
            'openingStanding'  => $standing instanceof JournalEntry ? [
                'reference' => (string) $standing->reference,
                'url'       => admin_url('admin.php?page=tssg-journal-view&id=' . (int) $standing->id),
            ] : null,
            'periodsUrl'       => admin_url('admin.php?page=tssg-accounting&tab=periods'),
        ];
    }

    /**
     * Income: the default income account as the Accounting tab draws
     * it, with its create row; and the Library's items, the first
     * fifty, each with the income account its row names and the
     * accounts an item may post to (ItemAccounts::takesSales()).
     *
     * @return array<string, mixed>
     */
    private function income(): array
    {
        $data = [
            'incomeDefault'      => Settings::string(SettingKeys::AF_DEFAULT_INCOME_ACCOUNT_ID, ''),
            'incomeOptions'      => [],
            'incomeAddNew'       => (string) wp_json_encode([['label' => 'New income account', 'event' => 'account']]),
            'incomeItems'        => [],
            'incomeItemOptions'  => [],
            'incomeDefaultLabel' => 'Sales, the default',
            'incomeItemsTotal'   => 0,
            'incomeItemsMore'    => 0,
        ];

        $chart = new ChartService();
        if (!$chart->isReady()) {
            return $data;
        }

        $data['incomeOptions'] = AfSettings::incomeAccountOptions();

        $default                    = $chart->defaultIncomeAccount();
        $data['incomeDefaultLabel'] = $default->displayTitle() . ', the default';

        foreach ((new AccountRepository())->findLive() as $account) {
            if (ItemAccounts::takesSales($account) && (int) $account->id !== (int) $default->id) {
                $data['incomeItemOptions'][(string) $account->id] = $account->displayTitle();
            }
        }

        $items    = Apps::provider(Items::class);
        $all      = $items instanceof Items ? $items->all() : [];
        $accounts = new ItemAccounts();

        foreach (array_slice($all, 0, self::ITEMS_LISTED) as $item) {
            $mapped = $accounts->mappedAccountFor($item->id);

            $data['incomeItems'][] = [
                'id'    => $item->id,
                'name'  => $item->name,
                'value' => $mapped instanceof Account && isset($data['incomeItemOptions'][(string) $mapped->id]) ? (string) $mapped->id : '',
            ];
        }

        $data['incomeItemsTotal'] = count($all);
        $data['incomeItemsMore']  = max(0, count($all) - self::ITEMS_LISTED);

        return $data;
    }

    /** "A", "A and B", "A, B and C". */
    private static function listOf(array $names): string
    {
        if (count($names) < 2) {
            return (string) ($names[0] ?? '');
        }

        $last = array_pop($names);

        return implode(', ', $names) . ' and ' . $last;
    }

    /** @return array<int, string> month number => name */
    private static function monthOptions(): array
    {
        $options = [];
        for ($month = 1; $month <= 12; $month++) {
            $options[$month] = FormatUtils::date(sprintf('2026-%02d-01', $month), 'F');
        }

        return $options;
    }

    /**
     * The step the page opens on: the one ?step= names, which
     * wizard.js keeps there so a reload returns to it
     * (WizardSteps::requested()); else the step after the last one
     * completed; the first on a first visit and in review.
     *
     * @param list<string>         $keys
     * @param array<string, mixed> $progress
     */
    private function resumeStep(array $keys, array $progress, bool $live): string
    {
        $requested = WizardSteps::requested($keys);

        if ($requested !== '') {
            return $requested;
        }

        $index = $live ? false : array_search((string) ($progress['step'] ?? ''), $keys, true);

        return $index === false ? $keys[0] : $keys[min($index + 1, count($keys) - 1)];
    }
}
