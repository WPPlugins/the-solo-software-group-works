<?php
// src/Setup/SetupService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Setup;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names an account or a step and is thrown to code, answered by
// the dispatch envelope; none is written into HTML.

use TSSG\Works\Af\AfApp;
use TSSG\Works\Af\Banking\BankingService;
use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\JournalService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Ledger\OpeningRows;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\BankAccount;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Move\ItemAccountReplay;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\JournalEntryRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Repository\TaxAgencyRepository;
use TSSG\Works\Af\Repository\TaxRateComponentRepository;
use TSSG\Works\Af\Repository\TaxRateRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Tasks\ReconcileBillingPostings;
use TSSG\Works\Af\Tasks\ReconcileDocumentPostings;
use TSSG\Works\Af\Tax\PeriodBuilder;
use TSSG\Works\Af\Tax\TaxService;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\BillingSource;
use TSSG\Works\Database\Transaction;
use TSSG\Works\Repository\ActivityLogRepository;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Tasks\SchedulerRunner;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;

/**
 * What the setup wizard does, step by step (modules/setup.md 5),
 * behind Handlers\SetupHandler and nothing else. Two answers finish
 * Books: how the business files, which picks the starting chart,
 * and the Books start date. The chart is made at its own step, so
 * the steps after it work on real accounts through the services
 * the modules already have; nothing posts until finish(), so any
 * answer can be changed before it with nothing to undo.
 *
 * The wizard's own state is one JSON value, af_setup_progress:
 * the last step completed, the QuickBooks switch, the filing answer
 * until the chart exists, and the balances typed on the Balances
 * step, which post once, inside finish(). finish() deletes it.
 *
 * finish() is the one place Books goes live. It posts the kept
 * balances and sets af_setup_completed in one transaction, so a
 * second call finds Books live and writes nothing, and a failure
 * leaves Books closed with every answer kept.
 */
final class SetupService
{
    /** The lock Finish runs under (finish()). */
    private const FINISH_LOCK = 'af_setup_finish';

    /** The wizard's steps in order, key => the rail's label (modules/setup.md 4). */
    public const STEPS = [
        'welcome'  => 'Welcome',
        'business' => 'Business',
        'chart'    => 'Chart',
        'accounts' => 'Accounts',
        'taxes'    => 'Sales tax',
        'opening'  => 'Balances',
        'income'   => 'Income',
        'done'     => 'Finish',
    ];

    /** The filing answers in a person's words; each key is the starting chart it picks. */
    public const FILING_LABELS = [
        ChartService::PRESET_SCHEDULE_C => 'Sole proprietor or single-member LLC (Schedule C)',
        ChartService::PRESET_GENERAL    => 'Partnership, corporation, or anything else',
    ];

    /** The kinds the Accounts step offers: the Banking page's, less Other. */
    public const ACCOUNT_KINDS = [
        BankAccount::KIND_CHECKING => 'Checking',
        BankAccount::KIND_SAVINGS  => 'Savings',
        BankAccount::KIND_CARD     => 'Card',
        BankAccount::KIND_CASH     => 'Cash',
    ];

    /** The accounts the Balances step never asks about: each arrives as its own documents, and equity takes the other side. */
    public const NOT_ASKED = [
        SystemAccounts::AR,
        SystemAccounts::AP,
        SystemAccounts::CUSTOMER_CREDITS,
        SystemAccounts::OPENING_EQUITY,
    ];

    /** The chart subtypes of an account a business pays from or is paid into. */
    public const PAYING_SUBTYPES = ['bank', 'credit_card'];

    public const STATE_DONE    = 'done';
    public const STATE_SKIPPED = 'skipped';
    public const STATE_MISSING = 'missing';

    /** The most accounts one press of the Accounts step adds. */
    private const ACCOUNT_ROWS = 20;

    /** The license feature the Banking module answers to (AfApp::features()). */
    private const BANKING_FEATURE = 'af_banking';

    private ChartService $chart;
    private PeriodService $periods;
    private AccountRepository $accounts;

    public function __construct()
    {
        $this->chart    = new ChartService();
        $this->periods  = new PeriodService();
        $this->accounts = new AccountRepository();
    }

    // -- The wizard's state

    /**
     * The step completed and the QuickBooks switch, into the
     * progress. Nothing is kept once Books is live: the page then
     * opens in review, which has no place to resume.
     *
     * @return array<string, mixed> the progress as it now stands
     */
    public function saveProgress(string $step, ?bool $quickbooks): array
    {
        if (BooksSetup::isLive()) {
            return [];
        }

        $changes = [];
        if (isset(self::STEPS[$step])) {
            $changes['step'] = $step;
        }
        if ($quickbooks !== null) {
            $changes['quickbooks'] = $quickbooks;
        }

        return $changes === [] ? BooksSetup::progress() : $this->keep($changes);
    }

    /**
     * The steps after Chart, which are all optional, each with the
     * place the same thing is done once Books is set up. The Chart
     * step lists them, each of them says its line under its title,
     * and the last step's rows say the same place for an answer that
     * was skipped.
     *
     * A bank or card account is added later on the Banking page only
     * where a person can open it (hasBanking()); elsewhere it is an
     * account on the chart.
     *
     * @return array<string, array{label: string, later: string}>
     */
    public static function optionalSteps(): array
    {
        return [
            'accounts' => [
                'label' => 'Bank and card accounts',
                'later' => self::hasBanking() ? 'on the Banking page' : 'on the Accounting page',
            ],
            'taxes'    => ['label' => 'Sales tax', 'later' => 'on the Taxes page'],
            'opening'  => ['label' => 'Opening balances', 'later' => 'on the Periods tab of the Accounting page'],
            'income'   => ['label' => 'Income accounts', 'later' => 'under Settings, Accounting'],
        ];
    }

    /**
     * Whether the wizard may send a person to Banking: the build
     * carries the module and the license opens it. What the wizard
     * makes is another question: the Accounts step gives an account
     * its Banking row wherever the build carries the class, so the
     * row is there the day the page opens.
     */
    public static function hasBanking(): bool
    {
        return Access::available(self::BANKING_FEATURE);
    }

    /** Whether the filing question is asked: only a United States business files a Schedule C. */
    public static function asksFiling(): bool
    {
        return strtoupper(Settings::defaultCountry()) === 'US';
    }

    /**
     * The filing answer, which is the starting chart's key: the
     * chart that was applied once one exists, the answer the
     * Business step kept until then, null before either.
     */
    public function filing(): ?string
    {
        if ($this->chart->isReady()) {
            return $this->chart->appliedPreset();
        }

        $kept = (string) (BooksSetup::progress()['filing'] ?? '');

        return isset(self::FILING_LABELS[$kept]) ? $kept : null;
    }

    /**
     * When Books was set up, by whom, and whether the Welcome step's
     * Coming from QuickBooks was on, from the one place it is kept,
     * the setup_finished row on Accounts Receivable. Null before
     * Finish, and on a site AfUpgradeSteps::stampSetup() marked,
     * which was set up before there was a wizard.
     *
     * @return array{on: string, by: string, quickbooks: bool}|null
     */
    public function finished(): ?array
    {
        if (!$this->chart->isReady()) {
            return null;
        }

        $receivable = $this->chart->systemAccount(SystemAccounts::AR);
        foreach ((new ActivityLogRepository([Account::class], LedgerActivityLog::class))->findForModel(Account::class, (int) $receivable->id) as $row) {
            if ((string) $row->action === LedgerActivityLog::ACTION_SETUP_FINISHED) {
                return [
                    'on'         => FormatUtils::date((string) $row->created_at),
                    'by'         => $row->actorName(),
                    'quickbooks' => !empty($row->meta()['quickbooks']),
                ];
            }
        }

        return null;
    }

    /** The step still owed before Finish can run, or null: the Business step's answers, then the chart. */
    public function missingStep(): ?string
    {
        if ($this->periods->booksStartDate() === null) {
            return 'business';
        }

        return $this->chart->isReady() ? null : 'chart';
    }

    // -- Business

    /**
     * The dates the Business step offers for a fiscal year starting
     * in $fiscalMonth, each once, with its label: the first day of
     * the current fiscal year, the first day of this month, and the
     * month of the first invoice in Works. Another month is the
     * step's own field.
     *
     * @return list<array{key: string, date: string, label: string, dateLabel: string}>
     */
    public function startChoices(int $fiscalMonth): array
    {
        $fiscalMonth = $fiscalMonth >= 1 && $fiscalMonth <= 12 ? $fiscalMonth : 1;
        $today       = current_time('Y-m-d');
        $year        = (int) substr($today, 0, 4);
        $thisMonth   = substr($today, 0, 7) . '-01';
        $fiscalYear  = sprintf('%04d-%02d-01', (int) substr($today, 5, 2) >= $fiscalMonth ? $year : $year - 1, $fiscalMonth);

        $offered = [
            ['year', $fiscalYear, $fiscalMonth === 1 ? 'The start of this year' : 'The start of this fiscal year'],
            ['month', $thisMonth, 'The start of this month'],
        ];

        $earliest = $this->preview($thisMonth)->earliest;
        if ($earliest !== null && JournalService::isDate($earliest)) {
            $offered[] = ['first', substr($earliest, 0, 7) . '-01', 'The month of your first invoice in Works'];
        }

        $choices = [];
        foreach ($offered as [$key, $date, $label]) {
            if ($date > $thisMonth || in_array($date, array_column($choices, 'date'), true)) {
                continue;
            }

            $choices[] = ['key' => $key, 'date' => $date, 'label' => $label, 'dateLabel' => FormatUtils::date($date)];
        }

        return $choices;
    }

    /** What a ledger starting on $start would read from the CRM, through BillingSource::countsFrom(). */
    public function preview(string $start): StartPreview
    {
        $source = Apps::provider(BillingSource::class);
        if (!$source instanceof BillingSource) {
            return new StartPreview($start);
        }

        return StartPreview::fromCounts($start, $source->countsFrom($start));
    }

    /**
     * The Business step: writes the fiscal month, the start date and
     * the basis, keeps the filing answer until the chart exists, and
     * re-dates what the old start date dated (redate()). Refuses a
     * date that is not the first of a month or falls in a month not
     * yet begun, a filing answer other than the chart's once the
     * chart exists, and everything once Books is live.
     */
    public function saveBusiness(string $filing, string $start, int $fiscalMonth, string $basis, int $actorId): void
    {
        $this->refuseLive('The Books start date and how the business files were fixed when Books was set up.');

        if (!isset(self::FILING_LABELS[$filing])) {
            throw new LedgerException('Choose how the business files its taxes.');
        }
        if ($fiscalMonth < 1 || $fiscalMonth > 12) {
            throw new LedgerException('Choose the month the fiscal year starts in.');
        }
        if ($filing === ChartService::PRESET_SCHEDULE_C && $fiscalMonth !== 1) {
            throw new LedgerException('A Schedule C business files on the calendar year, so its fiscal year starts in January.');
        }
        if (!in_array($basis, [AfSettings::BASIS_ACCRUAL, AfSettings::BASIS_CASH], true)) {
            throw new LedgerException('Choose whether reports open on Cash or Accrual.');
        }
        if (!JournalService::isDate($start) || substr($start, 8, 2) !== '01') {
            throw new LedgerException('The books start on the first day of a month.');
        }
        if ($start > current_time('Y-m-d')) {
            throw new LedgerException("The books can't start in a month that has not begun.");
        }

        $made = $this->chart->isReady() ? $this->chart->appliedPreset() : null;
        if ($made !== null && $made !== $filing) {
            throw new LedgerException('The chart of accounts is made, so how the business files stays as it was answered. Accounts are added on the Chart step.');
        }

        $old = $this->periods->booksStartDate();

        Transaction::run(function () use ($filing, $start, $fiscalMonth, $basis, $old, $actorId): void {
            Settings::set(SettingKeys::AF_FISCAL_YEAR_START, (string) $fiscalMonth);
            Settings::set(SettingKeys::AF_BOOKS_START_DATE, $start);
            Settings::set(AfSettings::REPORT_BASIS, $basis);
            $this->keep(['filing' => $filing]);

            if ($old !== null && $old !== $start) {
                $this->redate($old, $start, $actorId);
            }
        });

        Log::debug('[af] setup: business saved, fiscal month ' . $fiscalMonth . ', basis ' . $basis);
    }

    /**
     * What the old start date dated takes the new one
     * (modules/setup.md 5, The start date, before Finish): a tax
     * rate part whose From is the old date and which no journal line
     * names, corrected in place, and every agency's filing periods,
     * built again from the new date, none of them having a filing
     * yet. The kept balances carry no date, and nothing else exists
     * that a date could have touched, which is what the hold is for.
     */
    private function redate(string $old, string $new, int $actorId): void
    {
        $taxes = new TaxService();
        $moved = 0;

        foreach ((new TaxRateComponentRepository())->findAllParts() as $part) {
            if ((string) $part->effective_from !== $old || $part->isUsed()) {
                continue;
            }

            $taxes->savePart($part, ['effective_from' => $new], $actorId);
            $moved++;
        }

        $builder = new PeriodBuilder();
        foreach ((new TaxAgencyRepository())->findLive() as $agency) {
            $builder->rebuildOpen($agency);
        }

        Log::debug('[af] setup: the start date moved; ' . $moved . ' tax rate parts re-dated');
    }

    // -- Chart

    /**
     * The starting chart, once: ChartService::applyPreset() for the
     * filing answer, with what was unticked and renamed. Refused
     * while a chart exists, since with names changed the preset is
     * not safe to run twice. Answers how many accounts it made.
     *
     * @param list<string>          $leaveOut preset account names not to make
     * @param array<string, string> $names    preset account name => the name to make it under
     */
    public function createChart(array $leaveOut, array $names, int $actorId): int
    {
        $this->refuseLive('The chart of accounts is kept under Accounting once Books is set up.');

        if ($this->chart->isReady()) {
            throw new LedgerException('The chart of accounts is already made. Add accounts to it on this step.');
        }

        $filing = $this->filing();
        if ($filing === null) {
            throw new LedgerException('Answer the Business step first: it picks the starting chart.');
        }

        $leaveOut = array_values(array_filter(array_map('strval', $leaveOut), static fn(string $name): bool => $name !== ''));
        $renamed  = [];
        foreach ($names as $preset => $name) {
            if (is_string($preset) && is_scalar($name)) {
                $renamed[$preset] = (string) $name;
            }
        }

        $this->chart->applyPreset($filing, $actorId, $leaveOut, $renamed);

        $made = $this->accounts->countAll(false);
        Log::debug('[af] setup: chart created, ' . $made . ' accounts');

        return $made;
    }

    // -- Accounts

    /**
     * One paying account a row, {nickname, kind}: a Banking row
     * through BankingService::createNamed() where the build carries
     * Banking, which makes or takes its ledger account, and a chart
     * account under a free name where it does not. A row with no
     * nickname is an empty row and is passed over; the rows are
     * checked before any is written and written together.
     *
     * A nickname the chart already holds for another account is
     * refused, in the chart's own sentence (nameTaken()): a person is
     * here to give another, where Banking's own page, which asks for
     * more than a name, lets the ledger account take the next free
     * one.
     *
     * @param  list<array{nickname?: mixed, kind?: mixed}> $rows
     * @return list<array{account_id: int, name: string, kind: string, kindLabel: string, card: bool}> the accounts as made
     */
    public function addAccounts(array $rows, int $actorId): array
    {
        $this->requireChart();

        $wanted = [];
        $named  = [];
        foreach ($rows as $row) {
            $nickname = is_array($row) ? trim((string) ($row['nickname'] ?? '')) : '';
            $kind     = is_array($row) ? (string) ($row['kind'] ?? '') : '';

            if ($nickname === '') {
                continue;
            }
            if (mb_strlen($nickname) > 100) {
                throw new LedgerException('A nickname runs to 100 characters.');
            }
            if (!isset(self::ACCOUNT_KINDS[$kind])) {
                throw new LedgerException('Choose whether ' . $nickname . ' is checking, savings, a card or cash.');
            }

            $taken = $this->nameTaken($nickname, $kind);
            if ($taken !== null) {
                throw new LedgerException($taken);
            }
            if (isset($named[mb_strtolower($nickname)])) {
                throw new LedgerException('Two of these accounts are called ' . $nickname . '. Give each its own name.');
            }

            $named[mb_strtolower($nickname)] = true;
            $wanted[]                        = [$nickname, $kind];
        }

        if ($wanted === []) {
            throw new LedgerException('Give the account a nickname.');
        }
        if (count($wanted) > self::ACCOUNT_ROWS) {
            throw new LedgerException('Add up to ' . self::ACCOUNT_ROWS . ' accounts at a time.');
        }

        $made = Transaction::run(function () use ($wanted, $actorId): array {
            $made = [];

            foreach ($wanted as [$nickname, $kind]) {
                $ledger = $this->payingAccount($nickname, $kind, $actorId);
                $made[] = [
                    'account_id' => (int) $ledger->id,
                    'name'       => (string) $ledger->name,
                    'kind'       => $kind,
                    'kindLabel'  => self::ACCOUNT_KINDS[$kind],
                    'card'       => $kind === BankAccount::KIND_CARD,
                ];
            }

            return $made;
        });

        Log::debug('[af] setup: ' . count($made) . ' paying accounts added');

        return $made;
    }

    /**
     * The ledger account behind one named paying account, made the
     * way the build allows: a Banking row with its account where the
     * build carries Banking, a chart account under a free name where
     * it does not. The Accounts step makes each of its rows through
     * here, and so does the move's Chart of accounts card for a bank
     * or a card account QuickBooks had (Move\QuickBooksAccounts).
     */
    public function payingAccount(string $nickname, string $kind, int $actorId): Account
    {
        if (class_exists(BankingService::class)) {
            $ledger = (new BankingService())->createNamed($nickname, $kind, $actorId)->ledgerAccount();
            if (!$ledger instanceof Account) {
                throw new LedgerException('The account could not be linked to its ledger account.');
            }

            return $ledger;
        }

        [$type, $subtype] = $kind === BankAccount::KIND_CARD
            ? [Account::TYPE_LIABILITY, 'credit_card']
            : [Account::TYPE_ASSET, 'bank'];

        return $this->chart->createAccount($this->chart->freeName($nickname), $type, $subtype, null, $actorId);
    }

    /**
     * The sentence for a nickname the chart already holds for another
     * account, or null. A bank or card account nobody pays from yet is
     * the row's own to take (BankingService::chartAccountNamed()), so
     * a chart brought in from QuickBooks is not doubled. Under any
     * other live account of the name this one would be made as
     * Checking 2 (BankingService::createNamed()), a name nobody
     * typed, and a second press of Add account would make a second
     * account of the first.
     */
    private function nameTaken(string $nickname, string $kind): ?string
    {
        $holder = $this->accounts->findLiveByName($nickname);
        if (!$holder instanceof Account) {
            return null;
        }

        if (class_exists(BankingService::class)) {
            $row           = new BankAccount();
            $row->nickname = $nickname;
            $row->kind     = $kind;

            if ((new BankingService())->chartAccountNamed($row) instanceof Account) {
                return null;
            }
        }

        return Account::nameTakenMessage($holder);
    }

    /**
     * An account the Accounts step made by mistake, taken back before
     * Finish: its Banking row and its ledger account archived through
     * their own services, the balance kept for it dropped and Pay out
     * to cleared where it named the account. Nothing has posted yet,
     * so the chart's refusal of an account that carries a figure
     * never meets one, and the name is free to be given again. After
     * Finish an account is renamed or archived on its own page.
     * Answers the name it went by.
     */
    public function removeAccount(int $accountId, int $actorId): string
    {
        $this->refuseLive('Books is set up. Rename or archive an account ' . self::optionalSteps()['accounts']['later'] . '.');
        $this->requireChart();

        $account = $this->accounts->find($accountId);
        if (!$account instanceof Account || $account->isArchived() || !in_array((string) $account->subtype, self::PAYING_SUBTYPES, true)) {
            throw new LedgerException('That account is not one of the accounts on this step.');
        }

        $bank = class_exists(BankingService::class) ? BankAccount::findByLedgerAccount($accountId) : null;
        if ($bank instanceof BankAccount && $bank->isProcessor()) {
            throw new LedgerException($account->name . ' is the account your payment processor settles into. Books keeps it.');
        }

        $opening = (array) (BooksSetup::progress()['opening'] ?? []);
        $kept    = array_values(array_filter(
            $opening,
            static fn($row): bool => is_array($row) && (int) ($row['account_id'] ?? 0) !== $accountId
        ));

        Transaction::run(function () use ($account, $bank, $opening, $kept, $accountId, $actorId): void {
            if ($bank instanceof BankAccount) {
                (new BankingService())->archive($bank, $actorId);
            }

            $this->chart->archive($account, $actorId);

            if (count($kept) !== count($opening)) {
                $this->keep(['opening' => $kept]);
            }
            if (Settings::int(AfSettings::STRIPE_PAYOUT_ACCOUNT_ID, 0) === $accountId) {
                Settings::delete(AfSettings::STRIPE_PAYOUT_ACCOUNT_ID);
            }
        });

        Log::debug('[af] setup: paying account ' . $accountId . ' removed');

        return (string) $account->name;
    }

    /**
     * The live accounts the business pays from and is paid into: the
     * chart's bank and card accounts, each with the kind its Banking
     * row gives it where there is one, and whether the step may take
     * it back (removeAccount()). An account the chart holds with no
     * Banking row says no more of itself than bank or card, so it
     * reads Bank account or Card. What the Accounts step lists above
     * its empty row and the Balances step asks about first.
     *
     * @return list<array{account_id: int, name: string, kindLabel: string, card: bool, removable: bool}>
     */
    public function payingAccounts(): array
    {
        $rows = [];
        $live = BooksSetup::isLive();

        foreach ($this->accounts->findLive() as $account) {
            if (!in_array((string) $account->subtype, self::PAYING_SUBTYPES, true)) {
                continue;
            }

            $card = (string) $account->subtype === 'credit_card';
            $bank = BankAccount::findByLedgerAccount((int) $account->id);

            $rows[] = [
                'account_id' => (int) $account->id,
                'name'       => (string) $account->name,
                'kindLabel'  => $bank instanceof BankAccount && $bank->kindLabel() !== '' ? $bank->kindLabel() : ($card ? 'Card' : 'Bank account'),
                'card'       => $card,
                'removable'  => !$live && !($bank instanceof BankAccount && $bank->isProcessor()),
            ];
        }

        return $rows;
    }

    // -- Balances

    /**
     * The Balances step's rows, read as the Periods tab's are
     * (OpeningRows) and checked against what Finish would refuse, so
     * nothing kept here can stop it: a live balance sheet account,
     * none of the four the step never asks about, an uncleared item
     * only on a bank, cash or card account. Kept in the progress, a
     * positive figure with its side; an empty list clears them, which
     * is "I'm just starting out".
     *
     * @return list<array{account_id: int, side: string, amount: string, uncleared: list<array{note: string, direction: string, amount: string}>}> the rows as kept
     */
    public function saveOpening(mixed $opening): array
    {
        $this->refuseLive('Opening balances are revised on the Periods tab under Accounting once Books is set up.');
        $this->requireChart();

        $currency               = AfSettings::currency();
        [$balances, $uncleared] = OpeningRows::read($opening, $currency);

        $ids   = array_values(array_unique(array_merge(array_keys($balances), array_keys($uncleared))));
        $found = [];
        foreach ($ids === [] ? [] : $this->accounts->findByIds($ids) as $account) {
            $found[(int) $account->id] = $account;
        }

        $rows = [];
        foreach ($ids as $id) {
            $account = $found[$id] ?? null;

            if (!$account instanceof Account || $account->isArchived()) {
                throw new LedgerException('An opening balance names an account that is not on the chart.');
            }
            if ($account->isProfitAndLoss()) {
                throw new LedgerException('Opening balances are for balance sheet accounts only.');
            }
            if (in_array((string) $account->system_key, self::NOT_ASKED, true)) {
                throw new LedgerException($account->name . ' takes no opening balance here. It comes in with the invoices, bills and credit notes themselves.');
            }

            $items = $uncleared[$id] ?? [];
            if ($items !== [] && !in_array((string) $account->subtype, PeriodService::UNCLEARED_SUBTYPES, true)) {
                throw new LedgerException('Only a bank, cash or card account takes checks and deposits that had not cleared.');
            }

            $balance = $balances[$id] ?? Money::ofMinor(0, $currency);
            $kept    = [];
            foreach ($items as $item) {
                $amount = $item['amount'];
                $kept[] = [
                    'note'      => (string) $item['note'],
                    'direction' => $amount->isNegative() ? OpeningRows::OUT : OpeningRows::IN,
                    'amount'    => ($amount->isNegative() ? $amount->negate() : $amount)->toDecimal(),
                ];
            }

            $rows[] = [
                'account_id' => $id,
                'side'       => $balance->isNegative() ? 'credit' : 'debit',
                'amount'     => ($balance->isNegative() ? $balance->negate() : $balance)->toDecimal(),
                'uncleared'  => $kept,
            ];
        }

        $this->keep(['opening' => $rows]);
        Log::debug('[af] setup: ' . count($rows) . ' opening balances kept');

        return $rows;
    }

    /**
     * What Opening Balance Equity takes for the kept balances, as
     * the amount on its normal side: the figure the Balances step's
     * running line and the last step show. Zero while none is kept.
     */
    public function openingEquity(): Money
    {
        $currency = AfSettings::currency();
        $net      = Money::ofMinor(0, $currency);

        try {
            [$balances] = OpeningRows::read(BooksSetup::progress()['opening'] ?? [], $currency);
        } catch (LedgerException $e) {
            return $net;
        }

        foreach ($balances as $balance) {
            $net = $net->plus($balance);
        }

        return $net;
    }

    // -- The last step

    /**
     * One row for each answer: its key, its label, its state (done,
     * skipped, or missing for an answer Finish needs), the words
     * shown, the step that changes it ('' where no step does) and
     * whether the words are in bold, which the start date and the
     * currency are, since Finish fixes both. An answer that is
     * several things, the paying accounts, lists them in items, one
     * to a line, with nothing in value.
     *
     * @return list<array{key: string, label: string, state: string, value: string, items: list<string>, step: string, strong: bool}>
     */
    public function summary(): array
    {
        $ready  = $this->chart->isReady();
        $start  = $this->periods->booksStartDate();
        $filing = $this->filing();
        $rows   = [];

        if (self::asksFiling()) {
            $rows[] = self::row('filing', 'How the business files', $filing === null ? self::STATE_MISSING : self::STATE_DONE, $filing === null ? 'Not answered yet' : self::FILING_LABELS[$filing], 'business');
        }

        $rows[] = self::row('start', 'Books start date', $start === null ? self::STATE_MISSING : self::STATE_DONE, $start === null ? 'Not chosen yet' : FormatUtils::date($start), 'business', true);
        $rows[] = self::row('currency', 'Currency', self::STATE_DONE, AfSettings::currency(), '', true);
        $rows[] = self::row('basis', 'Reports open on', self::STATE_DONE, AfSettings::reportBasis() === AfSettings::BASIS_CASH ? 'Cash' : 'Accrual', 'business');

        $count  = $ready ? $this->accounts->countAll(false) : 0;
        $rows[] = self::row('chart', 'Chart of accounts', $ready ? self::STATE_DONE : self::STATE_MISSING, $ready ? $count . ' accounts' : 'Not made yet', 'chart');

        $later  = self::optionalSteps();
        $paying = array_column($this->payingAccounts(), 'name');
        $rows[] = match (count($paying)) {
            0       => self::row('accounts', 'Bank and card accounts', self::STATE_SKIPPED, 'None yet. Add them later ' . $later['accounts']['later'] . '.', 'accounts'),
            1       => self::row('accounts', 'Bank and card accounts', self::STATE_DONE, $paying[0], 'accounts'),
            default => ['items' => $paying] + self::row('accounts', 'Bank and card accounts', self::STATE_DONE, '', 'accounts'),
        };

        $rows[] = $this->taxRow();
        $rows[] = $this->openingRow();

        $income = $ready ? (string) $this->chart->defaultIncomeAccount()->name : 'Sales';
        $rows[] = self::row('income', 'Default income account', self::STATE_DONE, $income, 'income');

        return $rows;
    }

    /**
     * Sales tax as the last step says it: the one rate, or how many
     * rates and agencies there are with the rate new invoices start
     * at, so the row counts what the Sales tax step lists.
     *
     * @return array{key: string, label: string, state: string, value: string, items: list<string>, step: string, strong: bool}
     */
    private function taxRow(): array
    {
        if (!Settings::bool(SettingKeys::TAX_ENABLED, false)) {
            return self::row('taxes', 'Sales tax', self::STATE_SKIPPED, 'Sales tax is off for this business.', 'taxes');
        }

        $rates = (new TaxRateRepository())->findLive();
        if ($rates === []) {
            return self::row('taxes', 'Sales tax', self::STATE_SKIPPED, 'Not set up. Set it up later ' . self::optionalSteps()['taxes']['later'] . '; until then the tax you charge waits as Not assigned.', 'taxes');
        }

        $agencies = (new TaxAgencyRepository())->countLive();
        if (count($rates) === 1 && $agencies <= 1) {
            return self::row('taxes', 'Sales tax', self::STATE_DONE, $rates[0]->labelWithPercent(), 'taxes');
        }

        $words = count($rates) . (count($rates) === 1 ? ' rate' : ' rates')
            . ($agencies === 0 ? '' : ' and ' . $agencies . ($agencies === 1 ? ' agency' : ' agencies')) . '.';

        $default = (new TaxRateRepository())->findDefault();
        if ($default !== null) {
            $words .= ' New invoices start at ' . $default->labelWithPercent() . '.';
        }

        return self::row('taxes', 'Sales tax', self::STATE_DONE, $words, 'taxes');
    }

    /**
     * What was set up for sales tax, a sentence a line, for the Sales
     * tax step: each live rate, the default first and said so, then
     * each live agency with how often it is filed with and when a
     * return is due.
     *
     * @return list<string>
     */
    public function taxLines(): array
    {
        $lines = [];

        foreach ((new TaxRateRepository())->findLive() as $rate) {
            $lines[] = $rate->labelWithPercent() . ($rate->isDefault() ? ', the rate new invoices start at.' : '.');
        }
        foreach ((new TaxAgencyRepository())->findLive() as $agency) {
            $lines[] = 'Filed with ' . $agency->displayTitle() . ' ' . mb_strtolower($agency->cadenceLabel()) . ', ' . self::dueWords($agency) . '.';
        }

        return $lines;
    }

    /**
     * When an agency's return is due, as PeriodBuilder::dueOn() dates
     * it: the due day in the month after the period ends, the month's
     * last day when it is shorter. A year ends in December, so a
     * yearly return names its day in January; a quarter is followed
     * by January, April, July or October, none shorter than thirty
     * days; and only a day past the 28th can fall off a month.
     */
    private static function dueWords(TaxAgency $agency): string
    {
        $day   = $agency->dueDay();
        $after = match ((string) $agency->cadence) {
            TaxAgency::CADENCE_ANNUALLY => '',
            TaxAgency::CADENCE_MONTHLY  => 'the following month',
            default                     => 'the month after each quarter ends',
        };

        if ($after === '') {
            return 'due on January ' . $day;
        }
        if ($day >= 31) {
            return 'due on the last day of ' . $after;
        }

        return 'due on day ' . $day . ' of ' . $after
            . ($day > 28 && (string) $agency->cadence === TaxAgency::CADENCE_MONTHLY ? ', or its last day when it is shorter' : '');
    }

    /** @return array{key: string, label: string, state: string, value: string, items: list<string>, step: string, strong: bool} */
    private function openingRow(): array
    {
        if (BooksSetup::isLive()) {
            $standing = (new JournalEntryRepository())->findStandingOpening();

            return $standing instanceof JournalEntry
                ? self::row('opening', 'Opening balances', self::STATE_DONE, 'Posted as ' . $standing->reference, 'opening')
                : self::row('opening', 'Opening balances', self::STATE_SKIPPED, 'None posted', 'opening');
        }

        $kept = BooksSetup::progress()['opening'] ?? [];
        $kept = is_array($kept) ? count($kept) : 0;
        if ($kept === 0) {
            return self::row('opening', 'Opening balances', self::STATE_SKIPPED, 'None. Add them later ' . self::optionalSteps()['opening']['later'] . '.', 'opening');
        }

        $equity = $this->openingEquity();
        $words  = $kept . ($kept === 1 ? ' balance' : ' balances') . ', posted when you finish. Opening balance equity: '
            . (new LedgerQuery())->format($equity);

        return self::row('opening', 'Opening balances', self::STATE_DONE, $words, 'opening');
    }

    /** @return array{key: string, label: string, state: string, value: string, items: list<string>, step: string, strong: bool} */
    private static function row(string $key, string $label, string $state, string $value, string $step, bool $strong = false): array
    {
        return ['key' => $key, 'label' => $label, 'state' => $state, 'value' => $value, 'items' => [], 'step' => $step, 'strong' => $strong];
    }

    // -- Finish

    /**
     * Finish (modules/setup.md 5): refuses without a start date or a
     * chart, each with the step that sets it (missingStep()); answers
     * the standing result when Books is already live, having written
     * nothing. In one transaction it posts the kept balances when
     * there are any, sets af_setup_completed, deletes the progress
     * and core's declined flag for Books, and logs the finish against
     * Accounts Receivable, where the starting chart is logged. After
     * the commit the items a move from another product brought in
     * take their income accounts (Move\ItemAccountReplay), and it
     * asks the scheduler for both walks at once, as Post now does,
     * so the CRM's history starts posting as the request ends.
     */
    public function finish(int $actorId): FinishResult
    {
        // One Finish at a time. Two at once, a second press after a
        // timeout or two admins, each read Books not live and the kept
        // balances, and each posted the openings and logged a finish
        // (security pass 5, a second door to P5-11). The second now
        // waits, reads the setting's own row and answers the standing
        // result.
        if (!Lock::acquire(self::FINISH_LOCK, 120, 30)) {
            throw new LedgerException('Books setup is being finished in another window. Wait a moment, then reload this page.');
        }

        try {
            return $this->finishHeld($actorId);
        } finally {
            Lock::release(self::FINISH_LOCK);
        }
    }

    /** finish(), under its lock; live is read from the setting's row, not the request's kept copy. */
    private function finishHeld(int $actorId): FinishResult
    {
        if (filter_var(Settings::string(SettingKeys::AF_SETUP_COMPLETED, ''), FILTER_VALIDATE_BOOLEAN)) {
            return new FinishResult(false, null, $this->backfill());
        }

        $start = $this->periods->booksStartDate();
        if ($start === null) {
            throw new LedgerException('Choose when the books start on the Business step first.');
        }
        if (!$this->chart->isReady()) {
            throw new LedgerException('Create the chart of accounts on the Chart step first.');
        }

        $currency = AfSettings::currency();
        $progress = BooksSetup::progress();
        $kept     = $progress['opening'] ?? [];

        // The progress goes at Finish; whether the books came from
        // QuickBooks is kept with the finish itself, for the last
        // step's way on to the rest of the move.
        $fromQuickBooks = !empty($progress['quickbooks']);

        $entry = Transaction::run(function () use ($kept, $start, $currency, $actorId, $fromQuickBooks): ?JournalEntry {
            $entry                  = null;
            [$balances, $uncleared] = OpeningRows::read(is_array($kept) ? $kept : [], $currency);

            if ($balances !== [] || $uncleared !== []) {
                $entry = $this->periods->postOpeningBalances($balances, $actorId, $uncleared);
            }

            Settings::set(SettingKeys::AF_SETUP_COMPLETED, '1');
            Settings::delete(AfSettings::SETUP_PROGRESS);
            Settings::delete(SettingKeys::APP_SETUP_DECLINED_PREFIX . AfApp::SLUG);

            LedgerActivityLog::recordFor(
                $this->chart->systemAccount(SystemAccounts::AR),
                LedgerActivityLog::ACTION_SETUP_FINISHED,
                'Books setup finished. The books start ' . FormatUtils::date($start) . '.',
                ['start_date' => $start, 'chart' => (string) $this->chart->appliedPreset(), 'currency' => $currency, 'quickbooks' => $fromQuickBooks],
                $actorId
            );

            return $entry;
        });

        // The items a move brought in take the income accounts their
        // file named, where the chart's mappings know them by now.
        (new ItemAccountReplay())->run();

        SchedulerRunner::requestImmediateTick(ReconcileBillingPostings::class);
        SchedulerRunner::requestImmediateTick(ReconcileDocumentPostings::class);
        Log::debug('[af] setup: finished' . ($entry instanceof JournalEntry ? ', opening entry ' . $entry->id : ', no opening entry'));

        return new FinishResult(true, $entry instanceof JournalEntry ? (string) $entry->reference : null, $this->backfill());
    }

    /**
     * The first read of the CRM (modules/setup.md 5): how many
     * invoices, payments and credit notes hold a standing entry,
     * about how many the read will post in all, and whether it has
     * finished, which ReconcileBillingPostings says once. The total
     * is never less than what has posted, since a document may
     * arrive while the walk runs.
     *
     * @return array{posted: int, total: int, done: bool}
     */
    public function backfill(): array
    {
        $start  = $this->periods->booksStartDate();
        $posted = (new PostingRepository())->countPostedSources([
            Posting::SOURCE_INVOICE,
            Posting::SOURCE_PAYMENT,
            Posting::SOURCE_CREDIT_NOTE,
        ]);
        $total  = $start === null ? 0 : $this->preview($start)->toPost();

        return [
            'posted' => $posted,
            'total'  => max($total, $posted),
            'done'   => Settings::bool(AfSettings::BACKFILL_DONE, false),
        ];
    }

    /**
     * The first read's figures for a screen that watches it, which
     * keeps the read moving too: while it runs, each call asks the
     * scheduler for the billing walk on this request's shutdown, as
     * Finish does, so the history keeps posting for as long as
     * somebody watches the line and the line moves. The walk's own
     * lock keeps two from running at once.
     *
     * @return array{posted: int, total: int, done: bool}
     */
    public function watchBackfill(): array
    {
        $backfill = $this->backfill();

        if (BooksSetup::isLive() && !$backfill['done']) {
            SchedulerRunner::requestImmediateTick(ReconcileBillingPostings::class);
        }

        return $backfill;
    }

    /**
     * "Books is reading your history: 37 of about 412 posted. Reports
     * fill in as it goes."; '' once the read has finished, and where
     * the CRM held nothing to read.
     *
     * @param array{posted: int, total: int, done: bool} $backfill
     */
    public static function backfillLine(array $backfill): string
    {
        if ($backfill['done'] || $backfill['total'] === 0) {
            return '';
        }

        return 'Books is reading your history: ' . FormatUtils::number($backfill['posted'], 0)
            . ' of about ' . FormatUtils::number($backfill['total'], 0) . ' posted. Reports fill in as it goes.';
    }

    // -- Guards

    /** Throws the sentence once Books is live: what a step may no longer change. */
    private function refuseLive(string $sentence): void
    {
        if (BooksSetup::isLive()) {
            throw new LedgerException($sentence);
        }
    }

    private function requireChart(): void
    {
        if (!$this->chart->isReady()) {
            throw new LedgerException('Create the chart of accounts on the Chart step first.');
        }
    }

    /**
     * Merge changes into the progress and write it.
     *
     * @param  array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private function keep(array $changes): array
    {
        $progress = array_merge(BooksSetup::progress(), $changes);
        Settings::set(AfSettings::SETUP_PROGRESS, (string) wp_json_encode($progress));

        return $progress;
    }
}
