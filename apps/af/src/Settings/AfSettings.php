<?php
// src/Settings/AfSettings.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Settings;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Banking\BankingSettings;
use TSSG\Works\Af\Inbox\ReceiptInboxService;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\BankAccount;
use TSSG\Works\Af\Model\MileageRate;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Af\Setup\SetupService;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\SettingsController;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\ValidationError;

/**
 * The Books settings: the Accounting tab, the data it renders with,
 * the keys the generic settings save may write for it and the
 * validators a few need beyond their shape (modules/ledger.md 13,
 * modules/expenses.md 13), in the CrmSettings mould. The ledger's keys
 * are core's SettingKeys constants; the Expenses module's are the
 * constants here, typed once. The lock date, the two cursors and the
 * setup key are not among the editable keys: only the period service,
 * the two walks and the setup wizard write them. Neither is the Books
 * start date, since 15 November 2026: Setup\SetupService::saveBusiness()
 * is its one writer, and only before Finish, so the settings save
 * does not know the key (modules/setup.md 5, Fixed after Finish). The receipt inbox's
 * section (round C, paid) reads ReceiptInboxService::tabData() and
 * lists its keys only while the build carries the inbox, so the free
 * build never names them; its token is written by the rotate action
 * alone and encrypted through core's SECRET_KEYS.
 */
final class AfSettings
{
    // -- The Expenses module's keys (modules/expenses.md 13)

    /** The expense account a trip posts to; the applied chart's Vehicle Expenses account at setup. */
    public const MILEAGE_ACCOUNT_ID = 'af_mileage_account_id';

    /** The income account a billable crosses to (round E); sales when unset. */
    public const BILLABLE_INCOME_ACCOUNT_ID = 'af_billable_income_account_id';

    /** The editor's Markup % default, 0.00 to 100.00; blank means no markup. */
    public const BILLABLE_MARKUP_PERCENT = 'af_billable_markup_percent';

    /** Days before a bill's due date its reminder queues (round D); 3 when unset, 0 turns it off. */
    public const BILL_REMINDER_DAYS = 'af_bill_reminder_days';

    /** Written by ReconcileDocumentPostings alone: one JSON value with a position per document type. */
    public const DOCUMENT_CURSOR = 'af_document_cursor';

    // -- The Banking module's keys (modules/banking.md 13)

    /** The bank account a Stripe payout's net posts to; Undeposited Funds while unset, as the engine did before Banking. */
    public const STRIPE_PAYOUT_ACCOUNT_ID = 'af_stripe_payout_account_id';

    // -- The Reports module's key (modules/reports.md 13)

    /** The basis the statements and the breakdowns open on, accrual or cash; a report's own toggle still switches it. */
    public const REPORT_BASIS = 'af_report_basis';

    public const BASIS_ACCRUAL = 'accrual';
    public const BASIS_CASH    = 'cash';

    // -- The Setup module's keys (modules/setup.md 13)

    /** The wizard's own state as one JSON value, written by SetupService alone and deleted at Finish. */
    public const SETUP_PROGRESS = 'af_setup_progress';

    /** Set once by ReconcileBillingPostings, the first time a run after Finish ends with nothing pending. */
    public const BACKFILL_DONE = 'af_backfill_done';

    /**
     * What the move's Opening balances card last used, as one JSON
     * value: the day, the file's receivable and payable, the file's
     * name and when; and under owned, by side, the gap a person called
     * Works' own, with the day and who (QuickBooksBalances::
     * acknowledge()), which a later use keeps. The card's tie-out and
     * the move's checklist read it once the file has gone
     * (MoveBooksHandler::useBalances()).
     */
    public const MOVE_BALANCES = 'af_move_balances';

    /**
     * The move's last comparison of a trial balance, as one JSON
     * value: the day it ran, the day the file was as of, the basis
     * and how many accounts differed. All a comparison writes
     * (MoveBooksHandler::compare()); the move's checklist reads it.
     */
    public const MOVE_COMPARE = 'af_move_compare';

    // -- The ledger's currency

    /** The currency every Books document and entry is kept in: core's default_currency, USD when unset (LEDGER.md 4.4). */
    public static function currency(): string
    {
        return strtoupper(Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD'));
    }

    // -- The Accounting tab

    /**
     * The Accounting tab, the Taxes tab (modules/taxes.md 13), and the
     * Banking tab where the build carries the module (modules/banking.md
     * 4): its class is stripped from the free build with the rest of
     * Banking.
     *
     * @return array<string, array{label: string, view: string, cap: string, feature: string}>
     */
    public static function tabs(): array
    {
        $tabs = [
            'af_accounting' => [
                'label'   => 'Accounting',
                'view'    => 'admin.modules.ledger.settings-accounting',
                'cap'     => Access::CAP_ADMIN,
                'feature' => '',
            ],
        ];

        $tabs[TaxSettings::TAB] = TaxSettings::tab();

        if (class_exists(BankingSettings::class)) {
            $tabs[BankingSettings::TAB] = BankingSettings::tab();
        }

        return $tabs;
    }

    public static function tabData(string $key): array
    {
        if ($key === 'af_accounting') {
            return self::accounting();
        }
        if ($key === TaxSettings::TAB) {
            return TaxSettings::tabData();
        }
        if ($key === 'af_banking' && class_exists(BankingSettings::class)) {
            return BankingSettings::tabData();
        }

        return [];
    }

    /**
     * Before Books setup is finished the tab is the Books setup
     * section alone (modules/setup.md 4), so nothing else is read:
     * there is no chart yet for an account select to list.
     *
     * @return array<string, mixed>
     */
    private static function accounting(): array
    {
        if (!BooksSetup::isLive()) {
            return [
                'booksLive'  => false,
                'booksSetup' => [
                    'wizardUrl' => BooksSetup::wizardUrl(),
                    'started'   => BooksSetup::progress() !== [],
                ],
            ];
        }

        $periods = new PeriodService();
        $lock    = $periods->lockDate();
        $start   = $periods->booksStartDate();

        return [
            'booksLive'            => true,
            'booksSetup'           => [
                'wizardUrl'  => BooksSetup::wizardUrl(),
                'started'    => true,
                'finished'   => (new SetupService())->finished(),
                'startLabel' => $start === null ? 'Not set' : FormatUtils::date($start),
                'currency'   => self::currency(),
                // The way back leads to this tab, where the link is.
                'moveUrl'    => Move::cards(Move::QUICKBOOKS) !== [] ? Move::url(SettingsController::SLUG, 'af_accounting') : '',
            ],
            'accountingSettings'   => [
                SettingKeys::AF_FISCAL_YEAR_START         => (string) $periods->fiscalYearStartMonth(),
                SettingKeys::AF_BOOKS_START_DATE          => Settings::string(SettingKeys::AF_BOOKS_START_DATE, ''),
                SettingKeys::AF_DEFAULT_INCOME_ACCOUNT_ID => Settings::string(SettingKeys::AF_DEFAULT_INCOME_ACCOUNT_ID, ''),
            ],
            'monthOptions'         => self::monthOptions(),
            'incomeAccountOptions' => self::incomeAccountOptions(),
            'lockDateLabel'        => $lock === null ? 'None' : FormatUtils::date($lock),
            'firstOpenDayLabel'    => FormatUtils::date($periods->firstOpenDay()),
            'periodsUrl'           => admin_url('admin.php?page=tssg-accounting&tab=periods'),
            'reportSettings'       => [self::REPORT_BASIS => self::reportBasis()],
            'reportBasisOptions'   => [self::BASIS_ACCRUAL => 'Accrual', self::BASIS_CASH => 'Cash'],
        ] + self::expenses() + self::receiptInbox();
    }

    /**
     * The Receipt inbox section (modules/expenses.md 13), paid: the
     * data is the inbox's own, and the free build, which strips the
     * class and the partial, renders no section.
     *
     * @return array<string, mixed>
     */
    private static function receiptInbox(): array
    {
        return class_exists(ReceiptInboxService::class) ? ReceiptInboxService::tabData() : [];
    }

    /**
     * The Expenses and Mileage rates sections (modules/expenses.md 13):
     * the mileage account, the billable income account and the default
     * markup, which autosave as the tab's other keys do, and the rates
     * as rows for the table Add a rate writes through MileageHandler.
     *
     * @return array<string, mixed>
     */
    private static function expenses(): array
    {
        $rates = [];
        foreach (MileageRate::findAllRates() as $rate) {
            $rates[] = [
                'id'          => (int) $rate->id,
                'taxYear'     => (int) $rate->tax_year,
                'fromLabel'   => FormatUtils::date((string) $rate->effective_from),
                'centsLabel'  => $rate->centsLabel(),
                'sourceLabel' => $rate->sourceLabel(),
            ];
        }

        return [
            'expenseSettings'       => [
                self::MILEAGE_ACCOUNT_ID         => Settings::string(self::MILEAGE_ACCOUNT_ID, ''),
                self::BILLABLE_INCOME_ACCOUNT_ID => Settings::string(self::BILLABLE_INCOME_ACCOUNT_ID, ''),
                self::BILLABLE_MARKUP_PERCENT    => Settings::string(self::BILLABLE_MARKUP_PERCENT, ''),
                self::BILL_REMINDER_DAYS         => Settings::string(self::BILL_REMINDER_DAYS, ''),
            ],
            'mileageAccountOptions' => self::expenseAccountOptions(),
            'billableIncomeOptions' => self::incomeAccountOptions(),
            'mileageRates'          => $rates,
            'currentYear'           => (int) current_time('Y'),
            'today'                 => current_time('Y-m-d'),
        ];
    }

    /**
     * The live expense accounts, a parent's sub-accounts under it as
     * the category pickers list them, after the choice to leave the
     * mileage account unset, which keeps a trip from posting.
     *
     * @return array<string, string> account id => label
     */
    private static function expenseAccountOptions(): array
    {
        $options = ['' => 'Not set: trips wait until an account is chosen'];
        foreach ((new AccountRepository())->findLive() as $account) {
            if ((string) $account->type !== Account::TYPE_EXPENSE) {
                continue;
            }
            $code = trim((string) ($account->code ?? ''));

            $options[(string) $account->id] = (string) $account->name . ($code === '' ? '' : ' (' . $code . ')');
        }

        return $options;
    }

    /** @return array<string, string> month number => name */
    private static function monthOptions(): array
    {
        $options = [];
        for ($month = 1; $month <= 12; $month++) {
            $options[(string) $month] = FormatUtils::date(sprintf('2026-%02d-01', $month), 'F');
        }

        return $options;
    }

    /**
     * The live income accounts, after the choice to leave the default
     * alone: Sales, the system account the engine falls back to. The
     * Accounting tab's select and the setup wizard's Income step.
     *
     * @return array<string, string> account id => label
     */
    public static function incomeAccountOptions(): array
    {
        $options = ['' => 'Sales, the default'];
        foreach ((new AccountRepository())->findLive() as $account) {
            if ((string) $account->type !== Account::TYPE_INCOME) {
                continue;
            }
            $code = trim((string) ($account->code ?? ''));

            $options[(string) $account->id] = (string) $account->name . ($code === '' ? '' : ' (' . $code . ')');
        }

        return $options;
    }

    // -- The Expenses module's readers

    /** The mileage account while it is set and a live expense account, else null (modules/expenses.md 13). */
    public static function mileageAccount(): ?Account
    {
        $id      = Settings::int(self::MILEAGE_ACCOUNT_ID, 0);
        $account = $id > 0 ? Account::find($id) : null;

        return $account instanceof Account && !$account->isArchived() && $account->type === Account::TYPE_EXPENSE ? $account : null;
    }

    /** The billable income account while it is set and a live income account, else null: the caller falls back to sales. */
    public static function billableIncomeAccount(): ?Account
    {
        $id      = Settings::int(self::BILLABLE_INCOME_ACCOUNT_ID, 0);
        $account = $id > 0 ? Account::find($id) : null;

        return $account instanceof Account && !$account->isArchived() && $account->type === Account::TYPE_INCOME ? $account : null;
    }

    /** The default markup as a two-decimal percent string, '' for none. */
    public static function billableMarkupPercent(): string
    {
        $value = trim(Settings::string(self::BILLABLE_MARKUP_PERCENT, ''));

        return preg_match('/^\d{1,3}(\.\d{1,2})?$/', $value) ? $value : '';
    }

    /** Days before the due date a bill reminder queues; 3 when unset, 0 off. */
    public static function billReminderDays(): int
    {
        $raw = Settings::get(self::BILL_REMINDER_DAYS);

        return $raw === null || $raw === '' ? 3 : max(0, (int) $raw);
    }

    // -- The Reports module's reader

    /**
     * The basis the statements and the breakdowns open on. Unset, it
     * is answered from the chart: Cash where the Schedule C chart was
     * applied, since a sole proprietor files on cash, and Accrual
     * otherwise. That answer is stored once the chart exists, so it
     * is worked out one time and a person's own choice is never
     * second-guessed (modules/reports.md 13).
     */
    public static function reportBasis(): string
    {
        $stored = Settings::string(self::REPORT_BASIS, '');
        if ($stored === self::BASIS_ACCRUAL || $stored === self::BASIS_CASH) {
            return $stored;
        }

        $chart = new ChartService();
        $basis = $chart->appliedPreset() === ChartService::PRESET_SCHEDULE_C ? self::BASIS_CASH : self::BASIS_ACCRUAL;
        if ($chart->isReady()) {
            Settings::set(self::REPORT_BASIS, $basis);
        }

        return $basis;
    }

    // -- The Banking module's readers

    /**
     * The account a payout's net posts to while the setting names a
     * live bank account, else null, which EntryMapper::forPayout()
     * reads as Undeposited Funds (modules/banking.md 13).
     */
    public static function payoutAccount(): ?Account
    {
        $id      = Settings::int(self::STRIPE_PAYOUT_ACCOUNT_ID, 0);
        $account = $id > 0 ? Account::find($id) : null;

        return $account instanceof Account && !$account->isArchived() && (string) $account->type === Account::TYPE_ASSET && (string) $account->subtype === 'bank' ? $account : null;
    }

    // -- The keys the settings save may write

    /** @return array<string, string> key => validator callable string, '' for none */
    public static function keys(): array
    {
        $keys = [
            SettingKeys::AF_FISCAL_YEAR_START         => self::class . '::validateFiscalYearStart',
            SettingKeys::AF_DEFAULT_INCOME_ACCOUNT_ID => self::class . '::validateIncomeAccount',
            self::MILEAGE_ACCOUNT_ID                  => self::class . '::validateMileageAccount',
            self::BILLABLE_INCOME_ACCOUNT_ID          => self::class . '::validateBillableIncomeAccount',
            self::BILLABLE_MARKUP_PERCENT             => self::class . '::validateMarkupPercent',
            self::BILL_REMINDER_DAYS                  => self::class . '::validateReminderDays',
            self::STRIPE_PAYOUT_ACCOUNT_ID            => self::class . '::validatePayoutAccount',
            self::REPORT_BASIS                        => self::class . '::validateReportBasis',
        ];

        // The Taxes tab's one key (modules/taxes.md 13); the 1099
        // thresholds are TaxSettingsHandler's alone.
        $keys += TaxSettings::keys();

        // The inbox's four editable keys exist only where the inbox
        // does; the token is never among them (modules/expenses.md 13).
        // The two lists are one shape, an address or a domain an entry.
        if (class_exists(ReceiptInboxService::class)) {
            $keys[SettingKeys::AF_RECEIPT_INBOX_PROVIDER]    = ReceiptInboxService::class . '::validateProvider';
            $keys[SettingKeys::AF_RECEIPT_INBOX_SIGNING_KEY] = '';
            $keys[SettingKeys::AF_RECEIPT_INBOX_BLOCKLIST]   = self::class . '::validateBlocklist';
            $keys[SettingKeys::AF_RECEIPT_INBOX_ALWAYS_READ] = self::class . '::validateBlocklist';
        }

        return $keys;
    }

    // -- Validators

    public static function validateReportBasis(string $key, mixed $value): ?ValidationError
    {
        return $value === self::BASIS_ACCRUAL || $value === self::BASIS_CASH
            ? null
            : ValidationError::validation($key, 'Reports open on Accrual or Cash.');
    }

    public static function validateFiscalYearStart(string $key, mixed $value): ?ValidationError
    {
        if ($value === null || $value === '') {
            return null;
        }

        $month = (int) $value;
        if ((string) $month !== (string) $value || $month < 1 || $month > 12) {
            return ValidationError::validation($key, 'The fiscal year starts in a month from 1 to 12.');
        }

        // A closed year is stored under the label its months had, so a
        // new first month would read it over other months and the next
        // close would move the wrong figure (security pass 5, R1 S4).
        $periods = new PeriodService();
        if ($month !== $periods->fiscalYearStartMonth() && $periods->closedYears() !== []) {
            return ValidationError::validation($key, 'The fiscal year\'s first month cannot change while a year is closed. Reopen the closed years first.');
        }

        return null;
    }

    public static function validateIncomeAccount(string $key, mixed $value): ?ValidationError
    {
        if ($value === null || $value === '') {
            return null;
        }

        $account = Account::find((int) $value);
        if (!$account instanceof Account || $account->isArchived() || $account->type !== Account::TYPE_INCOME) {
            return ValidationError::validation($key, 'Choose a live income account.');
        }

        return null;
    }

    /** A live expense account (modules/expenses.md 13). */
    public static function validateMileageAccount(string $key, mixed $value): ?ValidationError
    {
        if ($value === null || $value === '') {
            return null;
        }

        $account = Account::find((int) $value);
        if (!$account instanceof Account || $account->isDraft() || $account->isArchived() || $account->type !== Account::TYPE_EXPENSE) {
            return ValidationError::validation($key, 'Choose a live expense account.');
        }

        return null;
    }

    public static function validateBillableIncomeAccount(string $key, mixed $value): ?ValidationError
    {
        return self::validateIncomeAccount($key, $value);
    }

    /** 0.00 to 100.00 with up to two decimals; blank means no markup. */
    public static function validateMarkupPercent(string $key, mixed $value): ?ValidationError
    {
        if ($value === null || $value === '') {
            return null;
        }

        $percent = str_replace([',', ' ', '%'], '', trim((string) $value));
        if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $percent) || Money::fromDecimal($percent, 'USD')->compare(Money::fromDecimal('100', 'USD')) > 0) {
            return ValidationError::validation($key, 'Enter a markup from 0.00 to 100.00.');
        }

        return null;
    }

    /** Addresses and domains, separated by spaces, commas or lines; anything else is refused with the first offender named. */
    public static function validateBlocklist(string $key, mixed $value): ?ValidationError
    {
        foreach (preg_split('/[\s,;]+/', (string) $value) ?: [] as $entry) {
            $entry = trim($entry, " \t@");
            if ($entry === '') {
                continue;
            }
            if (!is_email($entry) && !preg_match('/^(?=.{1,253}$)([a-z0-9-]+\.)+[a-z]{2,}$/i', $entry)) {
                return ValidationError::validation($key, "'" . $entry . "' is not an email address or a domain.");
            }
        }

        return null;
    }

    /** A live asset, bank account with a bank row behind it; blank means Undeposited Funds (modules/banking.md 13). */
    public static function validatePayoutAccount(string $key, mixed $value): ?ValidationError
    {
        if ($value === null || $value === '') {
            return null;
        }

        $account = Account::find((int) $value);
        if (!$account instanceof Account || $account->isArchived() || (string) $account->type !== Account::TYPE_ASSET || (string) $account->subtype !== 'bank') {
            return ValidationError::validation($key, 'Choose a live bank account.');
        }
        if (!BankAccount::findByLedgerAccount((int) $account->id) instanceof BankAccount) {
            return ValidationError::validation($key, 'Choose a bank account listed on the Banking page.');
        }

        return null;
    }

    /** A whole number of days, 0 to 365; 0 turns the reminder off. */
    public static function validateReminderDays(string $key, mixed $value): ?ValidationError
    {
        if ($value === null || $value === '') {
            return null;
        }

        $days = (int) $value;
        if ((string) $days !== trim((string) $value) || $days < 0 || $days > 365) {
            return ValidationError::validation($key, 'Enter the reminder as a number of days, 0 for none.');
        }

        return null;
    }
}
