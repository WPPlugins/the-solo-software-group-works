<?php
// src/AfApp.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Billing\BooksBillables;
use TSSG\Works\Af\Controllers\Admin\Banking\BankAccountEditController;
use TSSG\Works\Af\Controllers\Admin\Banking\BankImportController;
use TSSG\Works\Af\Controllers\Admin\Banking\BankReviewController;
use TSSG\Works\Af\Controllers\Admin\Banking\BankRuleEditController;
use TSSG\Works\Af\Controllers\Admin\Banking\ReconcileController;
use TSSG\Works\Af\Controllers\Admin\Banking\BankingActivityListController;
use TSSG\Works\Af\Controllers\Admin\Banking\BankingController;
use TSSG\Works\Af\Controllers\Admin\Expenses\BillEditController;
use TSSG\Works\Af\Controllers\Admin\Expenses\ExpenseActivityListController;
use TSSG\Works\Af\Controllers\Admin\Expenses\ExpenseEditController;
use TSSG\Works\Af\Controllers\Admin\Expenses\ExpensesController;
use TSSG\Works\Af\Controllers\Admin\Expenses\ReceiptsReviewController;
use TSSG\Works\Af\Controllers\Admin\Expenses\TripEditController;
use TSSG\Works\Af\Controllers\Admin\Ledger\AccountEditController;
use TSSG\Works\Af\Controllers\Admin\Ledger\AccountingActivityListController;
use TSSG\Works\Af\Controllers\Admin\Ledger\AccountingController;
use TSSG\Works\Af\Controllers\Admin\Ledger\JournalEditController;
use TSSG\Works\Af\Controllers\Admin\Ledger\JournalViewController;
use TSSG\Works\Af\Controllers\Admin\Setup\BooksSetupController;
use TSSG\Works\Af\Controllers\Admin\Taxes\TaxActivityListController;
use TSSG\Works\Af\Controllers\Admin\Taxes\TaxAgencyEditController;
use TSSG\Works\Af\Controllers\Admin\Taxes\TaxPeriodEditController;
use TSSG\Works\Af\Controllers\Admin\Taxes\TaxRateEditController;
use TSSG\Works\Af\Controllers\Admin\Taxes\TaxesController;
use TSSG\Works\Af\Controllers\Admin\Vendors\VendorActivityListController;
use TSSG\Works\Af\Controllers\Admin\Vendors\VendorEditController;
use TSSG\Works\Af\Controllers\Admin\Vendors\VendorListController;
use TSSG\Works\Af\Database\Tables as T;
use TSSG\Works\Af\Ledger\LedgerPoster;
use TSSG\Works\Af\Model;
use TSSG\Works\Af\Tasks\ReconcileBillingPostings;
use TSSG\Works\Af\Tasks\ReconcileDocumentPostings;
use TSSG\Works\Af\Tax\BooksTaxRates;
use TSSG\Works\Apps\AbstractApp;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Enqueue\AppAssets;
use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Bootstrap\Enqueue\SettingsAssets;
use TSSG\Works\Bootstrap\Enqueue\SharedAssets;
use TSSG\Works\Contracts\Billables;
use TSSG\Works\Contracts\JobCosts;
use TSSG\Works\Contracts\LedgerStart;
use TSSG\Works\Contracts\TaxRates;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Controllers\Admin\DashboardController;
use TSSG\Works\Controllers\Admin\SettingsController;
use TSSG\Works\Events\Billing as Billing;
use TSSG\Works\Events\Move\MoveCardRan;
use TSSG\Works\ImportExport\Move\Move as MovePage;
use TSSG\Works\Settings\SettingKeys;

/**
 * Works Books, the accounting app, declared to core.
 *
 * Everything Books contributes is read from this one class by the
 * Apps registry (ARCHITECTURE.md, The App contract): the constants
 * here and one seam method per registry core holds, each returning
 * constants and class-strings only. Each module fills its seams
 * behind its own doc under docs/modules/, the ledger first
 * (docs/modules/ledger.md, approved 2 November 2026): round A landed
 * its tables, models, services and posting engine, round B its
 * screens, handlers, panels and tabs. The Vendors and Expenses modules
 * (docs/modules/vendors.md, docs/modules/expenses.md, approved 6
 * November 2026) landed their round A the same way: the data layer,
 * the posting path through DocumentPoster, the services, the handlers
 * the screens of round B will call and the document walk. The Taxes
 * module (docs/modules/taxes.md, 10 November 2026) fills its seams
 * round by round, the data layer, the split and the filing services
 * first.
 *
 * Books requires the CRM and reaches it only through the contracts
 * under core's src/Contracts/, never a CRM class or table (CLAUDE.md,
 * Dependency and contracts). Nothing here calls WordPress at load
 * time: bin/prefix-gate.php loads the apps without it.
 */
final class AfApp extends AbstractApp
{
    public const SLUG         = 'af';
    public const LABEL        = 'Books';
    public const ICON         = 'book';
    public const PITCH        = 'Expenses, bills, bank statements, sales tax and the reports, posted from the invoices the CRM already sends.';
    public const VERSION      = '3.1.1';
    public const TABLE_MODULE = 'af';
    public const REQUIRES     = ['crm'];
    public const GRANT        = 'tssg_works_app_af';
    public const NAMESPACE    = 'TSSG\\Works\\Af\\';
    /** A journal entry's receipts are staff papers (core ARCHITECTURE.md, the public boundary). */
    public const STAFF_FILES  = true;
    /** The line under "Works Books is ready to set up" on core's setup offer (modules/setup.md 4). */
    public const SETUP_LINE   = 'Books keeps your books from the invoices and payments the CRM already holds. Two answers set it up, and nothing posts until you finish.';

    // -- Pages and navigation

    /**
     * The Accounting page and the pages behind it (modules/ledger.md
     * 4); the Vendors list, page and activity (modules/vendors.md 4);
     * the Expenses page and, paid, the Receipts worklist
     * (modules/expenses.md 4); the Banking pages (modules/banking.md
     * 4); the Taxes page and the pages behind it (modules/taxes.md 4);
     * the setup wizard (modules/setup.md 4), hidden, which
     * setupWizard() names. Core registers a page only while the build
     * carries its controller, and the Pro page answers the slug of one
     * it does not (lockedPages()).
     */
    public static function pages(): array
    {
        return [
            AccountingController::class,
            AccountingActivityListController::class,
            AccountEditController::class,
            JournalEditController::class,
            JournalViewController::class,
            VendorListController::class,
            VendorEditController::class,
            VendorActivityListController::class,
            ExpensesController::class,
            ExpenseActivityListController::class,
            ExpenseEditController::class,
            BillEditController::class,
            TripEditController::class,
            ReceiptsReviewController::class,
            BankingController::class,
            BankAccountEditController::class,
            BankImportController::class,
            BankReviewController::class,
            BankRuleEditController::class,
            ReconcileController::class,
            BankingActivityListController::class,
            TaxesController::class,
            TaxPeriodEditController::class,
            TaxRateEditController::class,
            TaxAgencyEditController::class,
            TaxActivityListController::class,
            BooksSetupController::class,
        ];
    }

    /** The worklist the free build's Pro page lists, at the field tier its page opens at (modules/expenses.md 6). */
    public static function lockedPages(): array
    {
        return [
            'tssg-receipts-review' => ['af_receipt_inbox', ReceiptsReviewController::class, Access::CAP_FIELD],
            'tssg-banking'         => ['af_banking', BankingController::class, Access::CAP_CORE],
        ];
    }

    /**
     * The two paid keys of the Expenses module (modules/expenses.md 6)
     * and the Banking module's (modules/banking.md 6), each at the
     * Premium tier: Access::carries() answers by the class's presence on
     * the free build and Access::allows() by the license on the paid one.
     */
    public static function features(): array
    {
        return [
            'af_receipt_inbox' => [
                'tier'  => Access::TIER_PREMIUM,
                'class' => ReceiptsReviewController::class,
                'title' => 'Receipt inbox',
                'line'  => 'Forward or photograph a receipt and it becomes an expense, read by the assistant.',
            ],
            'af_recurring'     => [
                'tier'  => Access::TIER_PREMIUM,
                'class' => Expenses\RecurringDocuments::class,
                'title' => 'Recurring bills and expenses',
                'line'  => 'A subscription or a monthly bill copies itself on its schedule, posted or held for your review.',
            ],
            // Banking, whole (modules/banking.md 6): the Banking page
            // stands for the module, stripped from the free build.
            'af_banking'       => [
                'tier'  => Access::TIER_PREMIUM,
                'class' => BankingController::class,
                'title' => 'Banking',
                'line'  => 'Import a statement and the lines arrive matched and categorized; confirm the month in a few taps and reconcile it.',
            ],
        ];
    }

    /**
     * The Books bar (NAVIGATION.md 2): the CRM's Invoices, Clients
     * and Library placed under Sales, which is what makes them shared
     * pages (APPS.md, Shared pages), then Expenses and Vendors under
     * Expenses, Banking, Taxes, Accounting, then Reports, core's page,
     * placed here because Books has reports to list on it (core
     * REPORTS.md, Registration and the Reports page). Each row is
     * placed only when its page registered, so the two placements wait
     * for the CRM's controllers as the CRM's own entries do.
     */
    public static function nav(): array
    {
        return [
            ['slug' => 'tssg-invoices-list', 'label' => 'Invoices',   'icon' => 'dashicons-money-alt', 'color' => 'gold', 'order' => 10, 'section' => 'sales'],
            ['slug' => 'tssg-clients-list',  'label' => 'Clients',    'icon' => 'dashicons-groups',    'color' => 'gold', 'order' => 20, 'section' => 'sales'],
            ['slug' => 'tssg-library-list',  'label' => 'Library',    'icon' => 'dashicons-portfolio', 'color' => 'gold', 'order' => 30, 'section' => 'sales'],
            ['slug' => 'tssg-expenses-list', 'label' => 'Expenses',   'icon' => 'dashicons-cart',      'color' => 'gold', 'order' => 40, 'section' => 'expenses'],
            ['slug' => 'tssg-vendors-list',  'label' => 'Vendors',    'icon' => 'dashicons-store',     'color' => 'gold', 'order' => 50, 'section' => 'expenses'],
            ['slug' => 'tssg-banking',       'label' => 'Banking',    'icon' => 'dashicons-bank',      'color' => 'gold', 'order' => 60, 'section' => 'banking'],
            ['slug' => 'tssg-taxes',         'label' => 'Taxes',      'icon' => 'dashicons-calculator', 'color' => 'gold', 'order' => 70, 'section' => 'taxes'],
            ['slug' => 'tssg-accounting',    'label' => 'Accounting', 'icon' => 'dashicons-book',      'color' => 'teal', 'order' => 80, 'section' => 'accounting'],
            ['slug' => 'tssg-reports',       'label' => 'Reports',    'icon' => 'dashicons-chart-bar', 'color' => 'teal', 'order' => 90, 'section' => 'reports'],
        ];
    }

    public static function titleIcons(): array
    {
        return [
            'tssg-accounting'       => 'book',
            'tssg-vendors-list'     => 'vendors',
            'tssg-expenses-list'    => 'expenses',
            'tssg-receipts-review'  => 'expenses',
            'tssg-banking'          => 'banking',
            'tssg-bank-import'      => 'banking',
            'tssg-bank-review'      => 'banking',
            'tssg-bank-rule-edit'   => 'banking',
            'tssg-reconcile'        => 'banking',
            'tssg-banking-activity' => 'banking',
            'tssg-taxes'            => 'taxes',
            'tssg-tax-period-edit'  => 'taxes',
            'tssg-tax-rate-edit'    => 'taxes',
            'tssg-tax-agency-edit'  => 'taxes',
            'tssg-tax-activity'     => 'taxes',
        ];
    }

    // -- Access

    /**
     * Accounting and Taxes open at the features tier (NAVIGATION.md
     * 2, modules/ledger.md 11, modules/taxes.md 11); Vendors and
     * Expenses at the core tier (modules/vendors.md 11,
     * modules/expenses.md 11).
     */
    public static function navCaps(): array
    {
        return [
            'tssg-accounting'          => Access::CAP_FEATURES,
            'tssg-accounting-activity' => Access::CAP_FEATURES,
            'tssg-vendors-list'        => Access::CAP_CORE,
            'tssg-vendor-edit'         => Access::CAP_CORE,
            'tssg-vendor-activity'     => Access::CAP_CORE,
            'tssg-expenses-list'       => Access::CAP_CORE,
            'tssg-expense-activity'    => Access::CAP_CORE,
            'tssg-expense-edit'        => Access::CAP_CORE,
            'tssg-bill-edit'           => Access::CAP_CORE,
            // A trip and the Receipts worklist open at the field tier,
            // where RowScoped keeps a Servicer to the trips they drove
            // and the receipts they sent (modules/expenses.md 11).
            'tssg-trip-edit'           => Access::CAP_FIELD,
            'tssg-receipts-review'     => Access::CAP_FIELD,
            // Banking (modules/banking.md 11): every page at the core
            // tier but the account page, a Works Manager's.
            'tssg-banking'             => Access::CAP_CORE,
            'tssg-bank-import'         => Access::CAP_CORE,
            'tssg-bank-review'         => Access::CAP_CORE,
            'tssg-bank-rule-edit'      => Access::CAP_CORE,
            'tssg-reconcile'           => Access::CAP_CORE,
            'tssg-banking-activity'    => Access::CAP_CORE,
            'tssg-bank-account-edit'   => Access::CAP_FEATURES,
            // Taxes (modules/taxes.md 11): every page a Works Manager's.
            'tssg-taxes'               => Access::CAP_FEATURES,
            'tssg-tax-period-edit'     => Access::CAP_FEATURES,
            // The rate and the agency open read-only below the admin tier.
            'tssg-tax-rate-edit'       => Access::CAP_FEATURES,
            'tssg-tax-agency-edit'     => Access::CAP_FEATURES,
            'tssg-tax-activity'        => Access::CAP_FEATURES,
            // The setup wizard is a Works Admin's (modules/setup.md 11).
            BooksSetupController::SLUG => Access::CAP_ADMIN,
        ];
    }

    /**
     * modules/ledger.md 11: the chart's structure and the periods are a
     * Works Admin's; the journal and what feeds it a Works Manager's.
     * modules/vendors.md 11 and modules/expenses.md 11: vendors and
     * every document a Works User writes are the core tier's; a trip
     * and an inbox item open at the field tier, where RowScoped keeps a
     * Servicer to their own rows; the mileage rates are a Works
     * Admin's. The scoped logs are listed so they do not fall to
     * ActivityLog's admin tier, as the CRM lists its own.
     */
    public static function modelCaps(): array
    {
        return [
            Model\Account::class                => Access::CAP_ADMIN,
            Model\Period::class                 => Access::CAP_ADMIN,
            Model\MileageRate::class            => Access::CAP_ADMIN,
            Model\JournalEntry::class           => Access::CAP_FEATURES,
            Model\JournalLine::class            => Access::CAP_FEATURES,
            Model\Posting::class                => Access::CAP_FEATURES,
            Model\ClientAlias::class            => Access::CAP_FEATURES,
            Model\LedgerActivityLog::class      => Access::CAP_FEATURES,
            Model\Vendor::class                 => Access::CAP_CORE,
            Model\VendorAlias::class            => Access::CAP_CORE,
            Model\VendorActivityLog::class      => Access::CAP_CORE,
            Model\Expense::class                => Access::CAP_CORE,
            Model\ExpenseLine::class            => Access::CAP_CORE,
            Model\Bill::class                   => Access::CAP_CORE,
            Model\BillLine::class               => Access::CAP_CORE,
            Model\BillPayment::class            => Access::CAP_CORE,
            Model\BillPaymentAllocation::class  => Access::CAP_CORE,
            Model\VendorCredit::class           => Access::CAP_CORE,
            Model\ExpenseActivityLog::class     => Access::CAP_CORE,
            Model\MileageTrip::class            => Access::CAP_FIELD,
            Model\InboxItem::class              => Access::CAP_FIELD,
            // Banking (modules/banking.md 11): an account adds a bank or
            // card account to the chart, so it and a reconciliation are
            // a Works Manager's; the lines, rules and matches a Works
            // User's; the import formats a Works Admin's.
            Model\BankAccount::class            => Access::CAP_FEATURES,
            Model\BankStatement::class          => Access::CAP_CORE,
            Model\BankLine::class               => Access::CAP_CORE,
            Model\BankRule::class               => Access::CAP_CORE,
            Model\BankMatch::class              => Access::CAP_CORE,
            Model\BankingActivityLog::class     => Access::CAP_CORE,
            Model\Reconciliation::class         => Access::CAP_FEATURES,
            Model\ImportFormat::class           => Access::CAP_ADMIN,
            // Taxes (modules/taxes.md 11): a rate decides what every new
            // invoice charges, so rates, their parts and the agencies
            // are a Works Admin's; the filing periods a Works Manager's.
            Model\TaxAgency::class              => Access::CAP_ADMIN,
            Model\TaxRate::class                => Access::CAP_ADMIN,
            Model\TaxRateComponent::class       => Access::CAP_ADMIN,
            Model\TaxPeriod::class              => Access::CAP_FEATURES,
            Model\TaxActivityLog::class         => Access::CAP_FEATURES,
            // Reports (modules/reports.md 11): the account an item
            // posts to is the chart's arrangement, a Works Admin's.
            Model\ItemAccount::class            => Access::CAP_ADMIN,
            // The move (modules/setup.md 11): what a QuickBooks account
            // is in Books is the chart's arrangement too.
            Model\AccountMapping::class         => Access::CAP_ADMIN,
        ];
    }

    /**
     * Trash and restore follow the model's tier (modules/vendors.md 11,
     * modules/expenses.md 11): the refusals guard history, the lock and
     * the invoice, not the tier. A payment and a credit are voided,
     * never trashed, and their refusals say so.
     */
    public static function deleteCaps(): array
    {
        return [
            Model\Vendor::class      => Access::CAP_CORE,
            Model\Expense::class     => Access::CAP_CORE,
            Model\Bill::class        => Access::CAP_CORE,
            Model\InboxItem::class   => Access::CAP_CORE,
            Model\MileageTrip::class => Access::CAP_FIELD,
            // The one Banking record that is deleted: a rule, by a Works
            // Manager's hard delete (modules/banking.md 11); every other
            // Banking repository refuses the trash in code.
            Model\BankRule::class    => Access::CAP_FEATURES,
        ];
    }

    /**
     * The chart of accounts reads at the features tier, so a Works
     * Manager's Chart tab pages and searches through ListHandler
     * (modules/ledger.md 4); modelCaps() keeps every write to it an
     * admin's. A Works User reads the bank accounts (the Banking list,
     * the account page) and the import formats (the import reads the
     * artifact), while writing either stays with its tier
     * (modules/banking.md 11). A Works Manager reads the rates, their
     * parts and the agencies, the chart's arrangement, while every
     * write stays an admin's (modules/taxes.md 11). The account an
     * item posts to reads for everyone the item's page opens to, a
     * Works User, and is set by a Works Admin (modules/reports.md 11).
     */
    public static function readCaps(): array
    {
        return [
            Model\Account::class          => Access::CAP_FEATURES,
            Model\BankAccount::class      => Access::CAP_CORE,
            Model\ImportFormat::class     => Access::CAP_CORE,
            Model\TaxAgency::class        => Access::CAP_FEATURES,
            Model\TaxRate::class          => Access::CAP_FEATURES,
            Model\TaxRateComponent::class => Access::CAP_FEATURES,
            Model\ItemAccount::class      => Access::CAP_CORE,
        ];
    }

    /**
     * Handler class => tier (modules/ledger.md 6, modules/vendors.md 6,
     * modules/expenses.md 6). A handler missing here falls closed to the
     * admin tier in Access::capabilityForHandler(). A handler whose
     * actions sit on two tiers lists its floor and raises the rest by
     * the dispatched action in its own capability().
     */
    public static function handlerCaps(): array
    {
        return [
            Handlers\AccountHandler::class      => Access::CAP_ADMIN,
            Handlers\JournalEntryHandler::class => Access::CAP_FEATURES,
            // The floor: PeriodHandler raises the lock move and the
            // reopen to the admin tier by the dispatched action.
            Handlers\PeriodHandler::class       => Access::CAP_FEATURES,
            Handlers\PostingHandler::class      => Access::CAP_FEATURES,
            // A Works User reads the Ledger and Balance panels on the
            // CRM's pages; the Books grant is the gate.
            Handlers\LedgerPanelHandler::class  => Access::CAP_CORE,
            // Vendors and the documents a Works User writes; the client
            // and job lookups a Works User's expense needs.
            Handlers\VendorHandler::class       => Access::CAP_CORE,
            Handlers\ExpenseHandler::class      => Access::CAP_CORE,
            Handlers\ExpenseLineHandler::class  => Access::CAP_CORE,
            Handlers\BillLineHandler::class     => Access::CAP_CORE,
            Handlers\PartyHandler::class        => Access::CAP_CORE,
            // The floors: a void is a Works Manager's, raised by the
            // dispatched action.
            Handlers\BillHandler::class         => Access::CAP_CORE,
            Handlers\BillPaymentHandler::class  => Access::CAP_CORE,
            Handlers\VendorCreditHandler::class => Access::CAP_CORE,
            // A Servicer discards their own trip and reads the rate;
            // Add a rate is a Works Admin's, raised by the action.
            Handlers\MileageHandler::class      => Access::CAP_FIELD,
            // The floor: a Servicer reads their own trip's Posting
            // panel; the expense's and the bill's are raised to the
            // core tier by the dispatched action.
            Handlers\DocumentPanelHandler::class => Access::CAP_FIELD,
            // The floor: a Servicer posts their own trip with Post now
            // or Done; the expense's and the bill's are raised to the
            // core tier by the dispatched action.
            Handlers\DocumentPostHandler::class  => Access::CAP_FIELD,
            Handlers\BillViewRefreshHandler::class => Access::CAP_CORE,
            // The floor: a Servicer adds their own receipt; the moves
            // are a Works User's and the inbox's secrets a Works
            // Admin's, raised by the dispatched action (round C).
            Handlers\ReceiptReviewHandler::class => Access::CAP_FIELD,
            // The Repeat section is a Works User's (round D).
            Handlers\RecurringHandler::class     => Access::CAP_CORE,
            // Banking (modules/banking.md 6): the account page's actions
            // are a Works Manager's, with the panels a Works User's and
            // the source a Works Admin's, raised by the action; the
            // import, the worklist, the rules and the transfer a Works
            // User's, Delete on a rule and Finish and Reopen a Works
            // Manager's by the action; the formats table a Works Admin's.
            Handlers\BankAccountHandler::class  => Access::CAP_FEATURES,
            Handlers\BankImportHandler::class   => Access::CAP_CORE,
            Handlers\BankReviewHandler::class   => Access::CAP_CORE,
            Handlers\BankRuleHandler::class     => Access::CAP_CORE,
            Handlers\TransferHandler::class     => Access::CAP_CORE,
            Handlers\ReconcileHandler::class    => Access::CAP_CORE,
            Handlers\ImportFormatHandler::class => Access::CAP_ADMIN,
            // Taxes (modules/taxes.md 6): the rates, the agencies and the
            // 1099 thresholds are a Works Admin's by declaration; the
            // filing work, Assign among it, a Works Manager's.
            Handlers\TaxRateHandler::class      => Access::CAP_ADMIN,
            Handlers\TaxAgencyHandler::class    => Access::CAP_ADMIN,
            Handlers\TaxSettingsHandler::class  => Access::CAP_ADMIN,
            // The Schedule C review, paid: the Year-end tab's own tier.
            Handlers\YearEndHandler::class      => Access::CAP_FEATURES,
            Handlers\TaxPeriodHandler::class    => Access::CAP_FEATURES,
            // The accountant package's handoff note, paid: the package's own tier.
            Handlers\HandoffHandler::class      => Access::CAP_FEATURES,
            // The month-end notes, paid: the floor is the outlook's
            // reader, and the month's notes ask the features tier of
            // their own action (modules/month-end.md 6).
            Handlers\CloseNotesHandler::class   => Access::CAP_CORE,
            // The account a Library item posts to (modules/reports.md 11).
            Handlers\ItemAccountHandler::class  => Access::CAP_ADMIN,
            // The setup wizard's own actions (modules/setup.md 6), and
            // the dashboard card's progress line, which a Works User
            // reads too.
            Handlers\SetupHandler::class        => Access::CAP_ADMIN,
            Handlers\SetupReadingHandler::class => Access::CAP_CORE,
            // What Books' cards of the move ask beside core's own run
            // (modules/setup.md 6): the move is a Works Admin's.
            Handlers\MoveBooksHandler::class    => Access::CAP_ADMIN,
            // The three presses of setup and the move that ask the
            // assistant (modules/setup.md 9); paid, absent from the
            // free build.
            Handlers\SetupAssistHandler::class  => Access::CAP_ADMIN,
        ];
    }

    // -- Registration

    /** The ledger's, the Vendors, Expenses, Banking and Taxes modules' AJAX handlers; each reads through the dispatch trait's helpers alone. */
    public static function handlers(): array
    {
        return [
            Handlers\AccountHandler::class,
            Handlers\JournalEntryHandler::class,
            Handlers\PeriodHandler::class,
            Handlers\PostingHandler::class,
            Handlers\LedgerPanelHandler::class,
            Handlers\VendorHandler::class,
            Handlers\ExpenseHandler::class,
            Handlers\ExpenseLineHandler::class,
            Handlers\BillHandler::class,
            Handlers\BillLineHandler::class,
            Handlers\BillPaymentHandler::class,
            Handlers\VendorCreditHandler::class,
            Handlers\MileageHandler::class,
            Handlers\PartyHandler::class,
            Handlers\DocumentPanelHandler::class,
            Handlers\DocumentPostHandler::class,
            Handlers\BillViewRefreshHandler::class,
            Handlers\ReceiptReviewHandler::class,
            Handlers\RecurringHandler::class,
            Handlers\BankAccountHandler::class,
            Handlers\BankImportHandler::class,
            Handlers\BankReviewHandler::class,
            Handlers\BankRuleHandler::class,
            Handlers\TransferHandler::class,
            Handlers\ReconcileHandler::class,
            Handlers\ImportFormatHandler::class,
            Handlers\TaxRateHandler::class,
            Handlers\TaxAgencyHandler::class,
            Handlers\TaxPeriodHandler::class,
            Handlers\TaxSettingsHandler::class,
            Handlers\YearEndHandler::class,
            Handlers\ItemAccountHandler::class,
            Handlers\HandoffHandler::class,
            Handlers\CloseNotesHandler::class,
            Handlers\SetupHandler::class,
            Handlers\SetupReadingHandler::class,
            Handlers\MoveBooksHandler::class,
            Handlers\SetupAssistHandler::class,
        ];
    }

    /**
     * Action => nonce action for every action the handlers register;
     * core mints each into window.tssgNonces and keeps only the actions
     * a handler this build carries registers (NONCES.md).
     */
    public static function nonces(): array
    {
        return [
            'tssg_af_account_archive' => 'tssg_af_account',
            'tssg_af_account_restore' => 'tssg_af_account',
            'tssg_af_account_discard' => 'tssg_af_account',
            'tssg_af_account_create'  => 'tssg_af_account',
            'tssg_af_journal_post'     => 'tssg_af_journal',
            'tssg_af_journal_reverse'  => 'tssg_af_journal',
            'tssg_af_lock_date_move'   => 'tssg_af_period',
            'tssg_af_lock_date_remove' => 'tssg_af_period',
            'tssg_af_month_lock'       => 'tssg_af_period',
            'tssg_af_year_close'       => 'tssg_af_period',
            'tssg_af_year_reopen'      => 'tssg_af_period',
            'tssg_af_opening_balances' => 'tssg_af_period',
            'tssg_af_posting_run'      => 'tssg_af_posting',
            'tssg_af_invoice_ledger_panel' => 'tssg_af_ledger_panel',
            'tssg_af_client_balance_panel' => 'tssg_af_ledger_panel',
            'tssg_af_vendor_search'           => 'tssg_af_vendor',
            'tssg_af_vendor_default_category' => 'tssg_af_vendor',
            'tssg_af_vendor_create'           => 'tssg_af_vendor',
            'tssg_af_vendor_discard'          => 'tssg_af_vendor',
            'tssg_af_vendor_archive'          => 'tssg_af_vendor',
            'tssg_af_vendor_restore'          => 'tssg_af_vendor',
            'tssg_af_vendor_tax_id_save'      => 'tssg_af_vendor',
            'tssg_af_vendor_tax_id_clear'     => 'tssg_af_vendor',
            'tssg_af_vendor_alias_add'        => 'tssg_af_vendor',
            'tssg_af_vendor_alias_remove'     => 'tssg_af_vendor',
            'tssg_af_vendor_balance_panel'    => 'tssg_af_vendor',
            'tssg_af_expense_discard'      => 'tssg_af_expense',
            'tssg_af_expense_line'         => 'tssg_af_expense_line',
            'tssg_af_bill_discard'         => 'tssg_af_bill',
            'tssg_af_bill_void'            => 'tssg_af_bill',
            'tssg_af_bill_line'            => 'tssg_af_bill_line',
            'tssg_af_payment_items'        => 'tssg_af_payment',
            'tssg_af_payment_record'       => 'tssg_af_payment',
            'tssg_af_payment_apply'        => 'tssg_af_payment',
            'tssg_af_payment_void'         => 'tssg_af_payment',
            'tssg_af_credit_issue'         => 'tssg_af_credit',
            'tssg_af_credit_apply'         => 'tssg_af_credit',
            'tssg_af_credit_void'          => 'tssg_af_credit',
            'tssg_af_trip_discard'         => 'tssg_af_mileage',
            'tssg_af_mileage_rate'         => 'tssg_af_mileage',
            'tssg_af_mileage_rate_save'    => 'tssg_af_mileage',
            // The party search keeps its action name and moves to the
            // party handler's nonce (modules/expenses.md 15, question 14).
            'tssg_af_party_search'         => 'tssg_af_party',
            'tssg_af_party_jobs'           => 'tssg_af_party',
            'tssg_af_expense_posting_panel' => 'tssg_af_document_panel',
            'tssg_af_bill_posting_panel'    => 'tssg_af_document_panel',
            'tssg_af_trip_posting_panel'    => 'tssg_af_document_panel',
            'tssg_af_bill_payments_panel'   => 'tssg_af_document_panel',
            'tssg_af_expense_post'          => 'tssg_af_document_post',
            'tssg_af_bill_post'             => 'tssg_af_document_post',
            'tssg_af_trip_post'             => 'tssg_af_document_post',
            'tssg_af_bill_view_refresh'     => 'tssg_af_bill_view_refresh',
            'tssg_af_receipt_capture'       => 'tssg_af_receipt',
            'tssg_af_receipt_open'          => 'tssg_af_receipt',
            'tssg_af_receipt_read'          => 'tssg_af_receipt',
            'tssg_af_receipt_confirm'       => 'tssg_af_receipt',
            'tssg_af_receipt_ignore'        => 'tssg_af_receipt',
            'tssg_af_receipt_bulk'          => 'tssg_af_receipt',
            'tssg_af_inbox_rotate'          => 'tssg_af_receipt',
            'tssg_af_inbox_blocklist'       => 'tssg_af_receipt',
            'tssg_af_inbox_mailbox'         => 'tssg_af_receipt',
            'tssg_af_recurring_set_up'      => 'tssg_af_recurring',
            'tssg_af_recurring_skip'        => 'tssg_af_recurring',
            'tssg_af_recurring_stop'        => 'tssg_af_recurring',
            'tssg_af_recurring_approve'     => 'tssg_af_recurring',
            'tssg_af_bank_account_discard'  => 'tssg_af_bank_account',
            'tssg_af_bank_account_archive'  => 'tssg_af_bank_account',
            'tssg_af_bank_account_restore'  => 'tssg_af_bank_account',
            'tssg_af_bank_account_panel'    => 'tssg_af_bank_account',
            'tssg_af_bank_account_source'   => 'tssg_af_bank_account',
            'tssg_af_bank_account_test'     => 'tssg_af_bank_account',
            'tssg_af_bank_import_stage'     => 'tssg_af_bank_import',
            'tssg_af_bank_import_map'       => 'tssg_af_bank_import',
            'tssg_af_bank_import_run'       => 'tssg_af_bank_import',
            'tssg_af_bank_import_cancel'    => 'tssg_af_bank_import',
            'tssg_af_bank_pull_now'         => 'tssg_af_bank_import',
            'tssg_af_bank_line_proposal'    => 'tssg_af_bank_review',
            'tssg_af_bank_line_candidates'  => 'tssg_af_bank_review',
            'tssg_af_bank_line_confirm'     => 'tssg_af_bank_review',
            'tssg_af_bank_line_exclude'     => 'tssg_af_bank_review',
            'tssg_af_bank_line_undo'        => 'tssg_af_bank_review',
            'tssg_af_bank_review_bulk'      => 'tssg_af_bank_review',
            'tssg_af_bank_review_categorise' => 'tssg_af_bank_review',
            'tssg_af_bank_rule_from_line'   => 'tssg_af_bank_rule',
            'tssg_af_bank_rule_suggest'     => 'tssg_af_bank_rule',
            'tssg_af_bank_rule_suggest_drop' => 'tssg_af_bank_rule',
            'tssg_af_bank_rule_discard'     => 'tssg_af_bank_rule',
            'tssg_af_bank_rule_toggle'      => 'tssg_af_bank_rule',
            'tssg_af_bank_rule_delete'      => 'tssg_af_bank_rule',
            'tssg_af_bank_transfer'         => 'tssg_af_bank_transfer',
            'tssg_af_reconcile_preview'     => 'tssg_af_reconcile',
            'tssg_af_reconcile_carry'       => 'tssg_af_reconcile',
            'tssg_af_reconcile_finish'      => 'tssg_af_reconcile',
            'tssg_af_reconcile_reopen'      => 'tssg_af_reconcile',
            'tssg_af_import_format_save'    => 'tssg_af_import_format',
            'tssg_af_import_format_delete'  => 'tssg_af_import_format',
            'tssg_af_tax_setup'             => 'tssg_af_tax_rate',
            'tssg_af_tax_rate_create'       => 'tssg_af_tax_rate',
            'tssg_af_tax_rate_default'      => 'tssg_af_tax_rate',
            'tssg_af_tax_rate_archive'      => 'tssg_af_tax_rate',
            'tssg_af_tax_rate_restore'      => 'tssg_af_tax_rate',
            'tssg_af_tax_part_add'          => 'tssg_af_tax_rate',
            'tssg_af_tax_part_save'         => 'tssg_af_tax_rate',
            'tssg_af_tax_part_change'       => 'tssg_af_tax_rate',
            'tssg_af_tax_part_end'          => 'tssg_af_tax_rate',
            'tssg_af_tax_part_remove'       => 'tssg_af_tax_rate',
            'tssg_af_tax_agency_create'     => 'tssg_af_tax_agency',
            'tssg_af_tax_agency_archive'    => 'tssg_af_tax_agency',
            'tssg_af_tax_agency_restore'    => 'tssg_af_tax_agency',
            'tssg_af_tax_period_preview'      => 'tssg_af_tax_period',
            'tssg_af_tax_period_file'         => 'tssg_af_tax_period',
            'tssg_af_tax_period_pay'          => 'tssg_af_tax_period',
            'tssg_af_tax_period_undo_payment' => 'tssg_af_tax_period',
            'tssg_af_tax_period_reopen'       => 'tssg_af_tax_period',
            'tssg_af_tax_period_bulk'         => 'tssg_af_tax_period',
            'tssg_af_tax_assign'              => 'tssg_af_tax_period',
            'tssg_af_1099_threshold_save'   => 'tssg_af_tax_settings',
            'tssg_af_1099_threshold_clear'  => 'tssg_af_tax_settings',
            'tssg_af_schedule_c_review'      => 'tssg_af_year_end',
            'tssg_af_schedule_c_review_save' => 'tssg_af_year_end',
            'tssg_af_item_account_save'      => 'tssg_af_item_account',
            'tssg_af_handoff_note'           => 'tssg_af_handoff',
            'tssg_af_handoff_note_save'      => 'tssg_af_handoff',
            'tssg_af_month_notes'            => 'tssg_af_close_notes',
            'tssg_af_outlook_notes'          => 'tssg_af_close_notes',
            'tssg_af_setup_progress'         => 'tssg_af_setup',
            'tssg_af_setup_preview'          => 'tssg_af_setup',
            'tssg_af_setup_business'         => 'tssg_af_setup',
            'tssg_af_setup_chart'            => 'tssg_af_setup',
            'tssg_af_setup_accounts'         => 'tssg_af_setup',
            'tssg_af_setup_account_remove'   => 'tssg_af_setup',
            'tssg_af_setup_opening'          => 'tssg_af_setup',
            'tssg_af_setup_finish'           => 'tssg_af_setup',
            'tssg_af_setup_status'           => 'tssg_af_setup',
            'tssg_af_setup_reading'          => 'tssg_af_setup_reading',
            // The move's Books cards (one nonce)
            'tssg_af_move_mapping_save'      => 'tssg_af_move',
            'tssg_af_move_balances_use'      => 'tssg_af_move',
            'tssg_af_move_balances_own'      => 'tssg_af_move',
            'tssg_af_move_compare'           => 'tssg_af_move',
            'tssg_af_move_mapping_suggest'   => 'tssg_af_setup_assist',
            'tssg_af_move_compare_notes'     => 'tssg_af_setup_assist',
            'tssg_af_setup_income_suggest'   => 'tssg_af_setup_assist',
        ];
    }

    /**
     * The two walks, hourly inside the tick and due every tick while
     * they have work (modules/ledger.md 5, modules/expenses.md 5), and
     * the two daily repeat runs (round D), paid: core registers a task
     * only while the build carries its class, and taskFeatures() keeps
     * the runner off them on a license without the feature. The daily
     * tax refresh (modules/taxes.md 6) is free and mapped to nothing.
     */
    public static function tasks(): array
    {
        return [
            ReconcileBillingPostings::class,
            ReconcileDocumentPostings::class,
            Tasks\GenerateRecurringExpenses::class,
            Tasks\GenerateRecurringBills::class,
            Tasks\PullBankLines::class,
            Tasks\RefreshTaxes::class,
        ];
    }

    public static function taskFeatures(): array
    {
        return [
            Tasks\GenerateRecurringExpenses::class => 'af_recurring',
            Tasks\GenerateRecurringBills::class    => 'af_recurring',
            Tasks\PullBankLines::class             => 'af_banking',
        ];
    }

    /**
     * The receipt inbox's webhook (modules/expenses.md 5), paid: core
     * registers a route only while the build carries its class, so the
     * free build, which strips the handler, serves nothing at its query
     * var.
     */
    public static function routes(): array
    {
        return [Handlers\ReceiptInboxWebhookHandler::class];
    }

    /**
     * One listener per billing event core dispatches, as callable strings
     * so the free build may strip a class and class_exists() on the
     * string is the guard. The CRM speaks, Books listens; Books dispatches
     * nothing (EVENTS.md). The one event that is no billing event is
     * core's own, a card of the move having run.
     */
    public static function listeners(): array
    {
        $poster = LedgerPoster::class;

        return [
            Billing\InvoiceIssued::class      => [$poster . '::onInvoiceIssued'],
            Billing\InvoiceEdited::class      => [$poster . '::onInvoiceEdited'],
            Billing\InvoiceVoided::class      => [$poster . '::onInvoiceVoided'],
            Billing\InvoiceDeleted::class     => [$poster . '::onInvoiceDeleted'],
            Billing\PaymentRecorded::class    => [$poster . '::onPaymentRecorded'],
            Billing\PaymentRefunded::class    => [$poster . '::onPaymentRefunded'],
            Billing\PaymentTransferred::class => [$poster . '::onPaymentTransferred'],
            Billing\CreditNoteIssued::class   => [$poster . '::onCreditNoteIssued'],
            Billing\CreditNoteApplied::class  => [$poster . '::onCreditNoteApplied'],
            Billing\CreditNoteRefunded::class => [$poster . '::onCreditNoteRefunded'],
            Billing\CreditNoteVoided::class   => [$poster . '::onCreditNoteVoided'],
            Billing\PayoutSettled::class      => [$poster . '::onPayoutSettled'],
            Billing\ClientMerged::class       => [$poster . '::onClientMerged'],
            Billing\PromoRedeemed::class      => [$poster . '::onPromoRedeemed'],
            Billing\ClientCreated::class      => [$poster . '::onClientCreated'],
            // A card of the move ran: an item brought in takes the
            // income account its file named (modules/setup.md 5).
            MoveCardRan::class                => [Move\ItemAccountReplay::class . '::onMoveCardRan'],
        ];
    }

    // -- Assets

    /** The list-type pages whose slug does not end in -list. */
    public static function listPages(): array
    {
        return [
            'tssg-accounting',
            'tssg-accounting-activity',
            'tssg-vendor-activity',
            'tssg-expense-activity',
            'tssg-receipts-review',
            'tssg-banking',
            'tssg-bank-review',
            'tssg-banking-activity',
            'tssg-taxes',
            'tssg-tax-activity',
        ];
    }

    /** The entry view is read-only: the view stylesheet, none of the edit stack. */
    public static function logViewPages(): array
    {
        return ['tssg-journal-view'];
    }

    /**
     * The ledger's stylesheet and script, through the helpers bound to
     * this app's assets/ (ARCHITECTURE.md, Assets): on its lists after
     * core's list framework, on the Logs hub for the Ledger tab's
     * rows, and on its edit pages after core's edit stack. The CRM's
     * invoice, client and item pages, where the panels draw, reach
     * here after the CRM's own assets (Enqueue::loadApp()); the
     * panels use core's classes alone, and only the item page's,
     * which saves, brings a script.
     */
    public static function enqueue(string $page, bool $isList): void
    {
        $assets = AssetConfig::app(self::SLUG);

        // The setup wizard is drawn on core's wizard shell
        // (modules/setup.md 7): the settings field stack, then the
        // shell's stylesheet and script. The Chart step's Add account
        // is the ledger's quick-add modal, which ledger.js binds.
        if ($page === BooksSetupController::SLUG) {
            SettingsAssets::wizardShell();
            SharedAssets::segmentedToggle();
            // The Balances step's grid is the Periods tab's, a list
            // table that is cards on a phone (ListAssets::load registers
            // the sheet on a list page; this is not one).
            AssetConfig::style('tssg-lists', 'list.css', ['tssg-components']);
            $assets->style('tssg-ledger', 'ledger.css', ['tssg-components', 'tssg-lists']);
            SharedAssets::searchableSelect();
            $assets->script('tssg-ledger', 'ledger.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-input-format', 'tssg-searchable-select']);
            $assets->script('tssg-opening-grid', 'opening-grid.js', ['jquery', 'tssg-ajax-core', 'tssg-input-format']);
            $assets->style('tssg-books-setup', 'books-setup.css', ['tssg-wizard', 'tssg-segmented-toggle', 'tssg-ledger']);
            $assets->script('tssg-books-setup', 'books-setup.js', ['jquery', 'tssg-ajax-core', 'tssg-wizard', 'tssg-segmented-toggle', 'tssg-opening-grid']);
            // The Chart and Balances steps each open a card of the move
            // (x-tssg.move-card, standalone), so the page brings core's
            // move stack itself, then what Books' cards add to it.
            SharedAssets::fileUpload();
            SharedAssets::move();
            self::enqueueMove($assets);

            return;
        }

        // The Move from QuickBooks page is core's, stylesheet and
        // scripts, and asks each app that hands it a card
        // (Enqueue::loadApp()). Books' cards bring their own after it.
        if ($page === MovePage::PAGE) {
            self::enqueueMove($assets);

            return;
        }

        // The Reports page is core's, stylesheet and scripts. Books
        // adds the accountant package's handoff note, where the build
        // carries the assistant; the section itself is an @includeIf.
        if ($page === 'tssg-reports') {
            if (class_exists(AI\Review\HandoffNote::class)) {
                $assets->style('tssg-reports-handoff', 'reports-handoff.css', ['tssg-report']);
                $assets->script('tssg-reports-handoff', 'reports-handoff.js', ['jquery', 'tssg-ajax-core']);
            }
            // The Cash Outlook report's Notes on the outlook with AI,
            // drawn in the handoff note's classes (modules/month-end.md 7).
            if (class_exists(Handlers\CloseNotesHandler::class)) {
                $assets->script('tssg-af-close-notes', 'close-notes.js', ['jquery', 'tssg-ajax-core']);
            }

            return;
        }

        if ($page === 'tssg-item-edit') {
            SharedAssets::searchableSelect();
            $assets->script('tssg-item-accounts', 'item-accounts.js', ['jquery', 'tssg-ajax-core', 'tssg-searchable-select']);

            return;
        }

        if (in_array($page, ['tssg-accounting', 'tssg-accounting-activity', 'tssg-logs'], true)) {
            // The Chart tab's Live / Archived toggle is the segmented
            // toggle's radio variant; the Periods tab's opening grid
            // formats and rounds its amounts through core's
            // input-format, as the journal editor does.
            SharedAssets::segmentedToggle();
            SharedAssets::inputFormat();
            $assets->style('tssg-ledger', 'ledger.css', ['tssg-components', 'tssg-lists', 'tssg-segmented-toggle']);
            $assets->script('tssg-ledger', 'ledger.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-input-format']);
            // The Periods tab's grid is the component the setup wizard
            // draws too, with its own script.
            $assets->script('tssg-opening-grid', 'opening-grid.js', ['jquery', 'tssg-ajax-core', 'tssg-input-format']);
            // Notes on the month with AI, under the month-end checklist,
            // drawn in the handoff note's classes (modules/month-end.md 7).
            if (class_exists(Handlers\CloseNotesHandler::class)) {
                $assets->style('tssg-reports-handoff', 'reports-handoff.css', ['tssg-components']);
                $assets->script('tssg-af-close-notes', 'close-notes.js', ['jquery', 'tssg-ajax-core']);
            }

            return;
        }

        // The parent picker is a searchable select with a create row.
        if ($page === 'tssg-account-edit') {
            SharedAssets::searchableSelect();
            $assets->style('tssg-ledger', 'ledger.css', ['tssg-components']);
            $assets->script('tssg-ledger', 'ledger.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-model-save', 'tssg-searchable-select']);

            return;
        }

        // The editor formats its amounts through core's input-format,
        // its pickers are searchable selects and its memo carries
        // core's char counter. Each line's Vendor is the Vendors
        // module's picker with its quick-add modal, and its Job fills
        // from the client through books-party.js, both shared with the
        // document editors.
        if ($page === 'tssg-journal-edit') {
            SharedAssets::searchableSelect();
            AssetConfig::script('tssg-char-counter', 'char-counter.js');
            $assets->style('tssg-vendors', 'vendors.css', ['tssg-components']);
            $assets->style('tssg-ledger', 'ledger.css', ['tssg-components', 'tssg-vendors']);
            $assets->script('tssg-vendors', 'vendors.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-searchable-select']);
            // The date's note and the future-date question are the
            // Expenses module's books-dates.js, shared with the three
            // document editors (modules/expenses.md 7).
            $assets->script('tssg-books-dates', 'books-dates.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core']);
            $assets->script('tssg-books-party', 'books-party.js', ['jquery', 'tssg-ajax-core']);
            $assets->script('tssg-ledger', 'ledger.js', [
                'jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core',
                'tssg-input-format', 'tssg-searchable-select', 'tssg-char-counter', 'tssg-books-dates',
                'tssg-books-party', 'tssg-vendors',
            ]);

            return;
        }

        if ($page === 'tssg-journal-view') {
            $assets->style('tssg-ledger', 'ledger.css', ['tssg-components']);
            $assets->script('tssg-ledger', 'ledger.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core']);

            return;
        }

        // The Taxes page (modules/taxes.md 4): the Sales tax tab's
        // strip is core's stat strip, after core's list framework; the
        // pill tones and the Rates tab's group heads are the ledger's
        // (ledger.css, which the free build keeps); the filing modal is a form modal
        // whose payment date carries the manual entry's rules
        // (books-dates.js) and whose amount formats through core's
        // input-format.
        if ($page === TaxesController::SLUG) {
            SharedAssets::segmentedToggle();
            SharedAssets::inputFormat();
            // The modals' record pickers (an agency, Paid from, the
            // difference's account) are the searchable select.
            SharedAssets::searchableSelect();
            AssetConfig::style('tssg-stat-strip', 'stat-strip.css', ['tssg-components']);
            $assets->style('tssg-ledger', 'ledger.css', ['tssg-components', 'tssg-lists', 'tssg-segmented-toggle']);
            $assets->style('tssg-taxes', 'taxes.css', ['tssg-components', 'tssg-lists', 'tssg-stat-strip', 'tssg-ledger']);
            // The Year-end tab's Close the year and Reopen are the
            // Periods tab's: its modal, bound by the ledger's script.
            $assets->script('tssg-ledger', 'ledger.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-input-format']);
            $assets->script('tssg-books-dates', 'books-dates.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core']);
            $assets->script('tssg-taxes', 'taxes.js', [
                'jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-input-format', 'tssg-books-dates',
                'tssg-searchable-select',
            ]);

            // The Year-end tab's Review for Schedule C, where the build
            // carries the assistant; the section itself is an @includeIf.
            if (class_exists(AI\Review\ScheduleCReview::class)) {
                $assets->style('tssg-tax-review', 'tax-review.css', ['tssg-taxes']);
                $assets->script('tssg-tax-review', 'tax-review.js', ['jquery', 'tssg-ajax-core']);
            }

            return;
        }

        // The period page: the filing modal with its date rules and its
        // amount, Undo payment and Reopen, after core's edit stack,
        // which carries the autosave and the attachments section's
        // upload stack; the lines table is the list framework's.
        if ($page === TaxPeriodEditController::SLUG) {
            SharedAssets::inputFormat();
            SharedAssets::searchableSelect();
            AssetConfig::style('tssg-lists', 'list.css', ['tssg-components']);
            $assets->style('tssg-taxes', 'taxes.css', ['tssg-components', 'tssg-lists']);
            $assets->script('tssg-books-dates', 'books-dates.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-save-core']);
            $assets->script('tssg-taxes', 'taxes.js', [
                'jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-input-format', 'tssg-books-dates',
                'tssg-searchable-select',
            ]);

            return;
        }

        // The rate and the agency pages: the autosave is core's edit
        // stack's; the actions and the part modals are the module's.
        if ($page === TaxRateEditController::SLUG || $page === TaxAgencyEditController::SLUG) {
            // The part modal's Agency is the searchable select.
            SharedAssets::searchableSelect();
            $assets->style('tssg-taxes', 'taxes.css', ['tssg-components']);
            $assets->script('tssg-taxes', 'taxes.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-model-save', 'tssg-searchable-select']);

            return;
        }

        // The Banking page (modules/banking.md 4): the Accounts tab's
        // strip is core's stat strip and its Live / Archived toggle the
        // segmented toggle's radio variant, after core's list framework;
        // the Rules tab's switches and bulk bar are bank-rules.js's,
        // which stands down on the other tab.
        if ($page === 'tssg-banking') {
            SharedAssets::segmentedToggle();
            AssetConfig::style('tssg-stat-strip', 'stat-strip.css', ['tssg-components']);
            $assets->style('tssg-banking', 'banking.css', ['tssg-components', 'tssg-lists', 'tssg-segmented-toggle', 'tssg-stat-strip']);
            // The transfer modal is a form modal whose date carries the
            // manual entry's rules (books-dates.js, shared with the
            // journal and the payment modal).
            $assets->script('tssg-books-dates', 'books-dates.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core']);
            $assets->script('tssg-banking', 'banking.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-books-dates']);
            $assets->script('tssg-bank-rules', 'bank-rules.js', ['jquery', 'tssg-ajax-core', 'tssg-toast-core']);

            return;
        }

        // The import page: core's upload zone (file-upload.js hands a
        // drop to the input) and the module's own script, which posts
        // the file and draws the columns, the preview and the result.
        if ($page === 'tssg-bank-import') {
            SharedAssets::fileUpload();
            // The preview and sample tables are the list framework's
            // (ListAssets::load registers the sheet on a list page;
            // this page is a workflow, so it asks for the sheet alone).
            AssetConfig::style('tssg-lists', 'list.css', ['tssg-components']);
            $assets->style('tssg-banking', 'banking.css', ['tssg-components', 'tssg-lists', 'tssg-file-upload']);
            $assets->script('tssg-bank-import', 'bank-import.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-toast-core', 'tssg-file-upload']);

            return;
        }

        // The To review worklist: the Vendor and Client fields in a row
        // are searchable selects, the vendor's with its quick-add modal
        // (vendors.js) and the Job filled through books-party.js; the
        // split, exclude and candidates modals are form modals, and the
        // split's amounts format through core's input-format.
        if ($page === 'tssg-bank-review') {
            SharedAssets::searchableSelect();
            SharedAssets::inputFormat();
            $assets->style('tssg-vendors', 'vendors.css', ['tssg-components']);
            $assets->style('tssg-banking', 'banking.css', ['tssg-components', 'tssg-lists', 'tssg-vendors']);
            $assets->script('tssg-vendors', 'vendors.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-searchable-select']);
            $assets->script('tssg-books-party', 'books-party.js', ['jquery', 'tssg-ajax-core']);
            $assets->script('tssg-bank-review', 'bank-review.js', [
                'jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core',
                'tssg-searchable-select', 'tssg-vendors', 'tssg-books-party',
            ]);

            return;
        }

        // The reconciliation page: the list framework's tables, the
        // edit layout's collapsible sections (SharedAssets::coreEditStack
        // registers them on an edit page; this page is a workflow), the
        // balance through core's input-format, the modals as form
        // modals, and the attachments section's upload stack on a closed
        // reconciliation.
        if ($page === 'tssg-reconcile') {
            SharedAssets::inputFormat();
            SharedAssets::fileUpload();
            SharedAssets::fileModal();
            AssetConfig::style('tssg-lists', 'list.css', ['tssg-components']);
            AssetConfig::style('tssg-section-collapse', 'section-collapse.css', ['tssg-components']);
            AssetConfig::script('tssg-section-collapse', 'section-collapse.js', ['jquery']);
            $assets->style('tssg-banking', 'banking.css', ['tssg-components', 'tssg-lists', 'tssg-section-collapse']);
            $assets->script('tssg-reconcile', 'reconcile.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-input-format']);

            return;
        }

        // The rule editor: the Category and Other account pickers are
        // searchable selects, the Vendor the Vendors module's picker
        // with its quick-add modal, the amounts core's amount field.
        if ($page === 'tssg-bank-rule-edit') {
            SharedAssets::searchableSelect();
            SharedAssets::amountField();
            $assets->style('tssg-vendors', 'vendors.css', ['tssg-components']);
            $assets->style('tssg-banking', 'banking.css', ['tssg-components', 'tssg-vendors']);
            $assets->script('tssg-vendors', 'vendors.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-searchable-select']);
            $assets->script('tssg-bank-rules', 'bank-rules.js', [
                'jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core',
                'tssg-model-save', 'tssg-searchable-select', 'tssg-vendors',
            ]);

            return;
        }

        // The account page: the ledger account picker is a searchable
        // select; the modals are form modals; a connection's key is
        // core's secret field.
        if ($page === 'tssg-bank-account-edit') {
            SharedAssets::searchableSelect();
            SharedAssets::secretInput();
            $assets->style('tssg-banking', 'banking.css', ['tssg-components']);
            $assets->script('tssg-banking', 'banking.js', [
                'jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core',
                'tssg-model-save', 'tssg-searchable-select',
            ]);

            return;
        }

        // The Vendors list: the Live / Archived toggle is the segmented
        // toggle's radio variant, after core's list framework.
        if ($page === 'tssg-vendors-list') {
            SharedAssets::segmentedToggle();
            $assets->style('tssg-vendors', 'vendors.css', ['tssg-components', 'tssg-lists', 'tssg-segmented-toggle']);
            $assets->script('tssg-vendors', 'vendors.js', ['jquery']);

            return;
        }

        if ($page === 'tssg-vendor-activity') {
            $assets->style('tssg-vendors', 'vendors.css', ['tssg-components', 'tssg-lists']);

            return;
        }

        if ($page === 'tssg-banking-activity') {
            $assets->style('tssg-banking', 'banking.css', ['tssg-components', 'tssg-lists']);

            return;
        }

        // The Taxes activity page: the module's action badges after
        // core's list framework.
        if ($page === TaxActivityListController::SLUG) {
            $assets->style('tssg-taxes', 'taxes.css', ['tssg-components', 'tssg-lists']);

            return;
        }

        if ($page === 'tssg-expense-activity') {
            $assets->style('tssg-expenses', 'expenses.css', ['tssg-components', 'tssg-lists']);

            return;
        }

        // The dashboard: the Bills due panel's and the Receipts card's
        // own rules, after core's dashboard stylesheet; the page's slug
        // is the plugin's, as the CRM's enqueue() names it for the
        // Feedback widget.
        if ($page === 'tssg-works') {
            $assets->style('tssg-expenses', 'expenses.css', ['tssg-components', 'tssg-dashboard']);
            // The Cash panel's rules, where the build carries Banking.
            if (class_exists(BankingController::class)) {
                $assets->style('tssg-banking', 'banking.css', ['tssg-components', 'tssg-dashboard']);
            }
            // The Taxes due panel's rules.
            $assets->style('tssg-taxes', 'taxes.css', ['tssg-components', 'tssg-dashboard']);
            // The Month end panel's, with the checklist lines it draws.
            $assets->style('tssg-ledger', 'ledger.css', ['tssg-components', 'tssg-dashboard']);
            // The setup card's progress line, repainted while Books
            // reads the CRM's history after Finish.
            if (Setup\BooksSetup::isReading()) {
                $assets->script('tssg-books-reading', 'books-reading.js', ['jquery', 'tssg-ajax-core']);
            }

            return;
        }

        // The Accounting settings tab: the Mileage rates table's Add a
        // rate posts through the module's script (modules/expenses.md
        // 13), and the Receipt inbox section's Rotate through the
        // worklist's, where the build carries it.
        if ($page === SettingsController::SLUG) {
            SharedAssets::inputFormat();
            // The tabs' tables are core's cards on a phone
            // (tssg-list-table--cards). The recipe is the list
            // framework's sheet, which the settings page does not
            // bring by itself; it is brought for a phone alone, so at
            // a desk each table stays the settings table it is.
            SharedAssets::listCards();
            $assets->style('tssg-expenses', 'expenses.css', ['tssg-components', 'tssg-settings', 'tssg-lists']);
            $assets->script('tssg-books-dates', 'books-dates.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core']);
            $assets->script('tssg-books-party', 'books-party.js', ['jquery', 'tssg-ajax-core']);
            $assets->script('tssg-expenses', 'expenses.js', [
                'jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-input-format',
                'tssg-books-dates', 'tssg-books-party',
            ]);
            if (class_exists(ReceiptsReviewController::class)) {
                $assets->script('tssg-receipts-review', 'receipts-review.js', ['jquery', 'tssg-ajax-core', 'tssg-toast-core', 'tssg-file-core']);
            }
            // The Banking tab's formats table and its edit modal
            // (modules/banking.md 4), where the build carries Banking.
            if (class_exists(BankingController::class)) {
                $assets->style('tssg-banking', 'banking.css', ['tssg-components', 'tssg-settings', 'tssg-lists']);
                $assets->script('tssg-banking', 'banking.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core']);
            }
            // The Taxes tab's 1099 thresholds table and its Edit modal
            // (modules/taxes.md 13).
            $assets->style('tssg-taxes', 'taxes.css', ['tssg-components', 'tssg-settings', 'tssg-lists']);
            $assets->script('tssg-taxes', 'taxes.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core']);

            return;
        }

        // The Receipts worklist (round C): the module's rows after core's
        // list framework, and its script, which downscales a photo
        // through core's file helpers before it posts.
        if ($page === 'tssg-receipts-review') {
            $assets->style('tssg-expenses', 'expenses.css', ['tssg-components', 'tssg-lists']);
            $assets->script('tssg-receipts-review', 'receipts-review.js', ['jquery', 'tssg-ajax-core', 'tssg-toast-core', 'tssg-file-core']);

            return;
        }

        // The Expenses page: the Mileage tab's strip is core's stat
        // strip; the Bills tab's Pay opens the payment modal, whose
        // amounts format through core's input-format.
        if ($page === 'tssg-expenses-list') {
            SharedAssets::inputFormat();
            // The payment modal's Paid from is the searchable select.
            SharedAssets::searchableSelect();
            AssetConfig::style('tssg-stat-strip', 'stat-strip.css', ['tssg-components']);
            $assets->style('tssg-expenses', 'expenses.css', ['tssg-components', 'tssg-lists', 'tssg-stat-strip']);
            $assets->script('tssg-books-dates', 'books-dates.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core']);
            $assets->script('tssg-expenses', 'expenses.js', [
                'jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-input-format', 'tssg-books-dates',
                'tssg-searchable-select',
            ]);

            return;
        }

        // The vendor page: the Country and Default category pickers
        // are searchable selects; the modals are form modals, Record
        // payment and Void among them from the Expenses module.
        if ($page === 'tssg-vendor-edit') {
            SharedAssets::searchableSelect();
            SharedAssets::inputFormat();
            $assets->style('tssg-vendors', 'vendors.css', ['tssg-components']);
            $assets->style('tssg-expenses', 'expenses.css', ['tssg-components', 'tssg-vendors']);
            $assets->script('tssg-vendors', 'vendors.js', [
                'jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core',
                'tssg-model-save', 'tssg-searchable-select',
            ]);
            $assets->script('tssg-books-dates', 'books-dates.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-save-core']);
            $assets->script('tssg-expenses', 'expenses.js', [
                'jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-input-format', 'tssg-books-dates',
            ]);

            return;
        }

        // The expense and bill editors: the line-item cards and their
        // script, the vendor picker and its quick add, the segmented
        // toggle, the amount field, the date rules shared with the
        // journal and, on a bill, the region refresh.
        if ($page === 'tssg-expense-edit' || $page === 'tssg-bill-edit') {
            self::enqueueDocumentEditor($assets);

            return;
        }

        // The trip editor: the client and driver pickers are searchable
        // selects; the date rules and the rate line are the module's.
        if ($page === 'tssg-trip-edit') {
            SharedAssets::searchableSelect();
            $assets->style('tssg-expenses', 'expenses.css', ['tssg-components']);
            $assets->script('tssg-books-dates', 'books-dates.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-save-core']);
            $assets->script('tssg-books-party', 'books-party.js', ['jquery', 'tssg-ajax-core']);
            $assets->script('tssg-expenses', 'expenses.js', [
                'jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-input-format',
                'tssg-model-save', 'tssg-searchable-select', 'tssg-books-dates', 'tssg-books-party',
            ]);
        }
    }

    /** What Books' cards of the move draw and post: the mapping table, the categories, the balances. */
    private static function enqueueMove(AppAssets $assets): void
    {
        $assets->style('tssg-books-move', 'books-move.css', ['tssg-move']);
        $assets->script('tssg-books-move', 'books-move.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-move']);

        // The assistant's presses on the cards and on the wizard's
        // Income step (modules/setup.md 9), where the build carries
        // them: paid, and stripped from the free build with their
        // handler. Each press itself is an @includeIf.
        if (class_exists(Handlers\SetupAssistHandler::class)) {
            $assets->style('tssg-books-assist', 'books-assist.css', ['tssg-books-move']);
            $assets->script('tssg-books-move-assist', 'books-move-assist.js', ['jquery', 'tssg-ajax-core', 'tssg-books-move']);
            $assets->script('tssg-books-setup-assist', 'books-setup-assist.js', ['jquery', 'tssg-ajax-core']);
        }
    }

    /**
     * The stack the expense and bill editors share: the line-item
     * cards (the CRM's line-items.css, core's line-items-core.js) under
     * the Books cards, the vendor picker and its quick-add modal, the
     * segmented toggle and the amount field, books-dates.js and
     * books-party.js, and the module's own stylesheet and script after
     * core's edit stack.
     */
    private static function enqueueDocumentEditor(AppAssets $assets): void
    {
        SharedAssets::searchableSelect();
        SharedAssets::segmentedToggle();
        SharedAssets::amountField();
        // The cards' stylesheet is the CRM's, beside core's script that
        // drives them; Books requires the CRM, so the file is always in
        // the composed tree (modules/expenses.md 7).
        AssetConfig::style('tssg-line-items', 'line-items.css', ['tssg-components'], 'admin', 'crm');
        AssetConfig::script('tssg-line-items-core', 'line-items-core.js', ['jquery', 'tssg-save-core', 'tssg-toast-core', 'tssg-input-format', 'tssg-undo-core']);
        $assets->style('tssg-vendors', 'vendors.css', ['tssg-components']);
        $assets->script('tssg-vendors', 'vendors.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-searchable-select']);
        $assets->script('tssg-books-dates', 'books-dates.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-save-core']);
        $assets->script('tssg-books-party', 'books-party.js', ['jquery', 'tssg-ajax-core']);
        $assets->style('tssg-expenses', 'expenses.css', ['tssg-components', 'tssg-line-items', 'tssg-vendors']);
        $assets->script('tssg-expenses', 'expenses.js', [
            'jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal', 'tssg-toast-core', 'tssg-input-format',
            'tssg-model-save', 'tssg-searchable-select', 'tssg-line-items-core', 'tssg-vendors', 'tssg-books-dates', 'tssg-books-party',
        ]);

        // The Repeat section's script, where the build carries repeats
        // (round D); the section itself is an @includeIf.
        if (class_exists(Expenses\RecurringDocuments::class)) {
            $assets->script('tssg-books-recurring', 'books-recurring.js', ['jquery', 'tssg-ajax-core', 'tssg-toast-core']);
        }
    }


    /** The app's marks, shipped under assets/images/icons/: the app's own, the Vendors, Expenses, Banking and Taxes pages' and the trip tile's. */
    public static function icons(): array
    {
        return ['book', 'vendors', 'expenses', 'trip', 'banking', 'taxes'];
    }

    // -- The assistant (modules/expenses.md 9, modules/vendors.md 9, modules/taxes.md 9, AI_IN_BOOKS.md 4)

    /**
     * The tools under src/AI/, paid and stripped whole from the free
     * build, each behind the Books grant through Apps::ownerOfAiTool():
     * the two lookups, the four reviewable creates, the alias and the
     * bank rule, and the four committed actions the person confirms,
     * a vendor payment, a set of bank lines, a reconciliation
     * (modules/banking.md 9) and a filing period marked filed
     * (modules/taxes.md 9).
     */
    public static function aiTools(): array
    {
        return [
            AI\Tools\Context\FindVendorByNameTool::class,
            AI\Tools\Context\ListLinesAwaitingReviewTool::class,
            AI\Tools\Context\GetCloseChecklistTool::class,
            AI\Tools\Context\GetCashOutlookTool::class,
            AI\Tools\Reviewable\CreateExpenseAction::class,
            AI\Tools\Reviewable\CreateExpenseFromReceiptAction::class,
            AI\Tools\Reviewable\CreateBillAction::class,
            AI\Tools\Reviewable\CreateVendorAction::class,
            AI\Tools\Reviewable\SaveVendorAliasAction::class,
            AI\Tools\Reviewable\SaveBankRuleAction::class,
            AI\Tools\Committed\RecordBillPaymentAction::class,
            AI\Tools\Committed\CategoriseBankLinesAction::class,
            AI\Tools\Committed\ReconcileAccountAction::class,
            AI\Tools\Committed\MarkTaxPeriodFiledAction::class,
        ];
    }

    /** The entities the assistant may query, each visible by Access::capabilityForModel() through modelCaps(). */
    public static function aiSpecs(): array
    {
        return [
            AI\Specs\ExpenseAiSpec::class,
            AI\Specs\BillAiSpec::class,
            AI\Specs\BillPaymentAiSpec::class,
            AI\Specs\VendorCreditAiSpec::class,
            AI\Specs\MileageTripAiSpec::class,
            AI\Specs\VendorAiSpec::class,
            AI\Specs\BankLineAiSpec::class,
            AI\Specs\BankAccountAiSpec::class,
            AI\Specs\TaxPeriodAiSpec::class,
            AI\Specs\TaxRateAiSpec::class,
            AI\Specs\TaxRatePartAiSpec::class,
        ];
    }

    public static function aiGuides(): array
    {
        return class_exists(AI\BooksAiGuides::class) ? AI\BooksAiGuides::GUIDES : [];
    }

    /** Tool name => the entity whose record it changes, for the tools that act on one existing record (AIToolRegistry). */
    public static function aiMutates(): array
    {
        return [
            'record_bill_payment'   => 'bills',
            'save_vendor_alias'     => 'vendors',
            'categorise_bank_lines' => 'bank_lines',
            'reconcile_account'     => 'bank_accounts',
            'mark_tax_period_filed' => 'tax_periods',
        ];
    }

    /**
     * Books' paragraph in the system prompt, read when a prompt is
     * built. Before setup's Finish it says the one true thing, that
     * Books is not set up and who sets it up, since no Books tool
     * works and nothing has posted (modules/setup.md 9); after it,
     * what Books is, with the sentence about a bill from before the
     * start date.
     */
    public static function aiIdentity(): string
    {
        if (!Setup\BooksSetup::isLive()) {
            return 'You are working in ' . self::displayName() . ', the accounting app, which is not set up yet. Nothing has posted, no Books report exists and no Books tool works until a Works Admin finishes Books setup, which starts from Set up Books on the Books dashboard and needs two answers (how the business files its taxes, and the day the books start) and one press to make the chart of accounts. Say so when asked for anything in Books, and read get_guide for books-setup before describing how setup works. Invoices and clients are the CRM\'s records and are not affected.';
        }

        return 'You are working in ' . self::displayName() . ', the accounting app: expenses, bills and the payments and vendor credits on them, mileage, vendors, the receipts worklist, and the bank accounts with their statements. Invoices and clients are the CRM\'s records, shown here under Sales. A record a person finishes posts to the books on its own once it is complete. What you make does not: an expense or a bill you draft is held as a draft until the person opens it and presses Approve in its editor, a bank rule you save is switched off until they turn it on, and a payment waits for the person\'s confirmation. A bill dated before the Books start date is what was still owed when the books began: it posts as an opening balance, never as a cost of this year. A vendor credit is read and never issued, applied or voided by you: a person applies an available one from the bill it comes off. Bank statements import as lines you review and confirm; a line is counted only once confirmed. Sales tax is kept as rates and agencies a person sets and as filing periods: you propose marking a period filed and the person confirms, and you never decide what is taxable or where to file. A figure about the books (sales, profit, a balance, what is owed, tax collected) comes from run_report, never from memory and never from sums you do yourself; list_reports names the reports this person may open. What is left to close a month comes from get_close_checklist and how cash looks over the next thirteen weeks from get_cash_outlook; locking a month is a Works Admin\'s press on Accounting, Periods, never yours. An email to a vendor goes through create_email_draft and send_email, and list_files names a bill\'s or an expense\'s files to attach.';
    }

    // -- Contracts

    /**
     * Books provides the unbilled costs the CRM's invoice editor takes
     * (modules/expenses.md 5, Billables), the named sales tax rates
     * it offers (modules/taxes.md 5), which replace core's one unnamed
     * rate by being present, what each job has cost as posted, for
     * the CRM's Job Profitability report (modules/reports.md 5), and
     * the day the books start, for the move's Unpaid invoices card
     * (modules/setup.md 5, The CRM's cards).
     */
    public static function provides(): array
    {
        return [
            Billables::class   => BooksBillables::class,
            TaxRates::class    => BooksTaxRates::class,
            JobCosts::class    => Reports\BooksJobCosts::class,
            LedgerStart::class => Setup\BooksLedgerStart::class,
        ];
    }

    // -- Mail (core's MAIL.md, Part 11)

    /** Whose an email address is among the vendors (core's Mail\Parties). */
    public static function mailParties(): array
    {
        return [Mail\VendorParties::class];
    }

    /**
     * Save as vendor and Save as receipt (Mail\Actions\SendToBooks), on
     * a conversation and on an address-book person's page (core's
     * Mail\Seams::actions()). Paid, so the free build's list holds two
     * names that are not there.
     */
    public static function mailActions(): array
    {
        return [Mail\Actions\SaveAsVendor::class, Mail\Actions\SendToBooks::class];
    }

    /**
     * receipts@: the mailbox marked af.receipts hands each email to the
     * receipt inbox (Inbox\ReceiptsMailbox::KEY, written out here since
     * the free build carries no Inbox class to read it from).
     */
    public static function mailConsumers(): array
    {
        return ['af.receipts' => Inbox\ReceiptsMailbox::class];
    }

    // -- Messaging (modules/expenses.md 8, modules/taxes.md 8)

    /** The Bill and Tax period groups, for the picker. */
    public static function mergeTagGroups(): array
    {
        return Data\BooksTags::groups();
    }

    /** The bill and tax period categories and the groups each may use. */
    public static function mergeTagContexts(): array
    {
        return Data\BooksTags::contexts();
    }

    public static function mergeTagContext(array $objects, string $channel): array
    {
        return Data\BooksTags::context($objects, $channel);
    }

    public static function sampleContext(string $channel): array
    {
        return Data\BooksTags::sample($channel);
    }

    /** Books' stock notifiers, every one internal, bodies under src/Data/StockNotifiers/ (BooksStockNotifiers). */
    public static function stockNotifiers(): array
    {
        return Data\BooksStockNotifiers::all();
    }

    // -- The calendar (modules/expenses.md 8)

    /**
     * The three kinds Books declares: a bill's due date, an all-day row
     * the bill labels itself (Bill::calendarDisplay()), shown at the
     * core tier behind the Books grant, with the bill's own statuses;
     * a bank account's statement due date, the nudge of
     * modules/banking.md 8, behind the Banking feature, labelled by the
     * account (BankAccount::calendarDisplay()) with Due and Imported;
     * and a filing period's due date (modules/taxes.md 8), free, at the
     * period's own tier, labelled by the period
     * (TaxPeriod::calendarDisplay()) with Due, Filed and Paid.
     */
    public static function calendarKinds(): array
    {
        return [
            Model\Bill::CALENDAR_KIND => [
                'label'         => 'Bill due',
                'plural'        => 'Bills',
                'feature'       => '',
                'subject'       => Model\Bill::class,
                'dates'         => ['due_date'],
                'span'          => false,
                'capability'    => Access::capabilityForModel(Model\Bill::class),
                'parentCascade' => [],
                'parentSetNull' => [],
                'jobColumn'     => '',
                'fallbackTitle' => 'Bill due',
                'personLabel'   => 'Entered by',
                'statuses'      => Model\Bill::CALENDAR_STATUS_LABELS,
            ],
            Model\BankAccount::CALENDAR_KIND => [
                'label'         => 'Statement due',
                'plural'        => 'Statements',
                'feature'       => 'af_banking',
                'subject'       => Model\BankAccount::class,
                'dates'         => ['statement_due_on'],
                'span'          => false,
                'capability'    => Access::capabilityForModel(Model\BankAccount::class),
                'parentCascade' => [],
                'parentSetNull' => [],
                'jobColumn'     => '',
                'fallbackTitle' => 'Statement due',
                'personLabel'   => 'Last imported by',
                'statuses'      => Model\BankAccount::CALENDAR_STATUS_LABELS,
            ],
            Model\TaxPeriod::CALENDAR_KIND => [
                'label'         => 'Sales tax due',
                // One word: the Show menu's switch is keyed by it (CalendarService::layers()).
                'plural'        => 'Taxes',
                'feature'       => '',
                'subject'       => Model\TaxPeriod::class,
                'dates'         => ['due_on'],
                'span'          => false,
                'capability'    => Access::capabilityForModel(Model\TaxPeriod::class),
                'parentCascade' => [],
                'parentSetNull' => [],
                'jobColumn'     => '',
                'fallbackTitle' => 'Sales tax due',
                'personLabel'   => 'Filed by',
                'statuses'      => Model\TaxPeriod::CALENDAR_STATUS_LABELS,
            ],
        ];
    }

    // -- Settings

    /** The Accounting and Taxes tabs, and Banking's where the build carries it; each a Works Admin's (modules/ledger.md 13, modules/taxes.md 13). */
    public static function settingsTabs(): array
    {
        return Settings\AfSettings::tabs();
    }

    public static function settingsTabData(string $key): array
    {
        return Settings\AfSettings::tabData($key);
    }

    /** The keys the Accounting and Taxes tabs edit, with their validators (modules/ledger.md 13, modules/expenses.md 13, modules/taxes.md 13). */
    public static function settingKeys(): array
    {
        return Settings\AfSettings::keys();
    }

    /**
     * Books holds the home currency fixed once it is set up, since
     * every entry in the ledger is kept in it (modules/setup.md 5,
     * Fixed after Finish): core's settings save refuses the key with
     * the sentence the callable answers, and a field drawn for it
     * reads as its value.
     */
    public static function heldSettings(): array
    {
        return [SettingKeys::DEFAULT_CURRENCY => Setup\BooksSetup::class . '::hold'];
    }

    // -- Setup (modules/setup.md)

    /** First entry into Books: the wizard, a hidden page on core's wizard shell. */
    public static function setupWizard(): ?string
    {
        return BooksSetupController::class;
    }

    /** Set once, by the wizard's Finish; until then Books is closed (Setup\BooksSetup::isLive()). */
    public static function setupCompletedKey(): string
    {
        return SettingKeys::AF_SETUP_COMPLETED;
    }

    /**
     * The Books row of core's setup checklist: complete once Books
     * is live. Not now, on the offer or on the wizard's first step,
     * takes the row away for everyone, as it takes the offer.
     */
    public static function setupChecklist(): array
    {
        $live = Setup\BooksSetup::isLive();

        if (!$live && Apps::setupDeclined(self::SLUG)) {
            return [];
        }

        return [
            [
                'key'      => 'books',
                'label'    => 'Books set up',
                'complete' => $live,
                'url'      => Setup\BooksSetup::wizardUrl(),
            ],
        ];
    }

    // -- Seeders

    /**
     * The standard mileage rates, inserted on activation and on update
     * for each effective date not yet present and never over a row a
     * person entered (modules/expenses.md 14). The chart itself seeds
     * nothing: the setup wizard applies a preset.
     */
    public static function seeders(): array
    {
        return [Data\MileageRateSeeder::class];
    }

    // -- Dashboard

    /**
     * The Books tile row (NAVIGATION.md 8): Expenses, Vendors, Banking,
     * Taxes and Accounting, until the other modules bring theirs. A Servicer's
     * row is the two things the field tier does in Books
     * (modules/expenses.md 11): their receipts, while the build carries
     * the worklist, and a fresh trip through the signed Add New link.
     */
    public static function dashboardTiles(): array
    {
        // Before Finish the setup card is all Books shows
        // (modules/setup.md 5, The hold).
        if (!Setup\BooksSetup::isLive()) {
            return [];
        }

        if (!Access::can(Access::CAP_CORE)) {
            $tiles = [];

            if (class_exists(ReceiptsReviewController::class)) {
                $tiles[] = DashboardController::tile('tssg-receipts-review', 'Receipts', 'expenses', 'af_receipt_inbox');
            }

            $tiles[] = DashboardController::tile('tssg-trip-edit', 'Log a trip', 'trip', url: AbstractEditController::newRecordUrl('tssg-trip-edit'));

            return [['label' => 'Books', 'tiles' => $tiles]];
        }

        $tiles = [
            DashboardController::tile('tssg-expenses-list', 'Expenses', 'expenses'),
            DashboardController::tile('tssg-vendors-list', 'Vendors', 'vendors'),
        ];

        // Banking (modules/banking.md 4): locked on a lapsed license,
        // absent on the free build, which strips the controller.
        if (class_exists(BankingController::class)) {
            $tiles[] = DashboardController::tile('tssg-banking', 'Banking', 'banking', 'af_banking');
        }

        // Taxes, a Works Manager's page, before Accounting (modules/taxes.md 10).
        if (Access::can(Access::CAP_FEATURES)) {
            $tiles[] = DashboardController::tile(TaxesController::SLUG, 'Taxes', 'taxes');
        }

        $tiles[] = DashboardController::tile('tssg-accounting', 'Accounting', 'book', primary: true);

        // Reports, after Accounting (modules/reports.md 10): on a phone
        // the bar is behind the menu and the tiles are the way in.
        $tiles[] = DashboardController::tile('tssg-reports', 'Reports', 'report');

        return [['label' => 'Books', 'tiles' => $tiles]];
    }

    /**
     * The Books dashboard's panels in their default order,
     * NAVIGATION.md 8's: what costs money if it waits, then where the
     * money is, then how the business is doing, then the calendar.
     * Each is a partial drawing one component that reads its own data
     * and draws nothing outside its tier or with nothing to say, so a
     * person sees only the ones that are theirs, in this order until
     * they arrange their own (core's DashboardLayout).
     *
     * - Taxes due: the sales tax returns past due or due this month
     *   that owe money, with the ones that owe nothing as one line
     *   (modules/taxes.md 10). Late tax costs penalties and interest.
     * - Bills due: the open bills already overdue, then the next
     *   fourteen days', each group under its total.
     * - Receipts to review, while any wait (paid, through @includeIf).
     * - Month end, from the 1st the month just ended with only what
     *   is still open, until it is locked (modules/month-end.md 4).
     * - Cash, the balance of each account, with what waits for review.
     * - Unpaid invoices, the receivables aging as of today.
     * - This month for a Works Manager, the profit and loss against
     *   last month, or At a glance in its place for a Works User.
     * - Cash outlook, thirteen weeks of cash on a line (paid with
     *   Banking, through @includeIf).
     * - My trips, for a Servicer.
     * - The calendar last: its Books rows are the bill, tax and
     *   statement dates the first panels already list.
     *
     * Before the setup wizard's Finish the setup card is the one
     * panel (modules/setup.md 4 and 5, The hold); after it the card
     * is pinned ahead of the others while Books reads the CRM's
     * history, and draws nothing once the read has finished. The
     * keys are what a person's order stores and never change.
     */
    public static function dashboardPanels(): array
    {
        $setup = DashboardController::panel('setup', 'Books setup', 'admin.modules.setup.partials.dashboard-setup', pinned: true);

        if (!Setup\BooksSetup::isLive()) {
            return [$setup];
        }

        return [
            $setup,
            DashboardController::panel('taxes-due',          'Taxes due',          'admin.modules.taxes.partials.dashboard-taxes-due'),
            DashboardController::panel('bills-due',          'Bills due',          'admin.modules.expenses.partials.dashboard-bills-due'),
            DashboardController::panel('receipts-to-review', 'Receipts to review', 'admin.modules.expenses.partials.dashboard-receipts-to-review'),
            DashboardController::panel('month-end',          'Month end',          'admin.modules.ledger.partials.dashboard-month-end'),
            DashboardController::panel('cash',               'Cash',               'admin.modules.banking.partials.dashboard-cash'),
            DashboardController::panel('unpaid-invoices',    'Unpaid invoices',    'admin.modules.ledger.partials.dashboard-unpaid-invoices'),
            DashboardController::panel('this-month',         'This month',         'admin.modules.ledger.partials.dashboard-this-month'),
            DashboardController::panel('at-a-glance',        'At a glance',        'admin.modules.expenses.partials.dashboard-books-glance'),
            DashboardController::panel('cash-outlook',       'Cash outlook',       'admin.modules.banking.partials.dashboard-cash-outlook'),
            DashboardController::panel('my-trips',           'My trips',           'admin.modules.expenses.partials.dashboard-my-trips'),
            DashboardController::calendar(),
        ];
    }

    // -- Panels

    /**
     * The Ledger panel on the CRM's invoice edit page and the Balance
     * panel on its two client edit pages (modules/ledger.md 4 and 7),
     * and the Income account panel on its item page
     * (modules/reports.md 4): each partial draws one Books component
     * that reads the host page's $model->id and stands down without
     * the Books grant.
     */
    public static function sidebarPanels(string $editSlug): array
    {
        return match ($editSlug) {
            'tssg-invoice-edit'                                   => ['admin.modules.ledger.partials.invoice-ledger-panel'],
            'tssg-client-residential', 'tssg-client-commercial'   => ['admin.modules.ledger.partials.client-balance-panel'],
            'tssg-item-edit'                                      => ['admin.modules.ledger.partials.item-accounts-panel'],
            default                                               => [],
        };
    }

    // -- Logs

    /**
     * The Logs hub's Ledger tab (modules/ledger.md 8, NAVIGATION.md 8):
     * the engine's posts and reversals with their source and entry
     * (the revision rides the Event cell's title, technical detail
     * under a plain label), the walk's runs, and every action a person
     * took, on the ledger's own row template.
     */
    public static function logTabs(): array
    {
        return [
            'ledger' => [
                'label'             => 'Ledger',
                'modelClass'        => Model\LedgerActivityLog::class,
                'editSlugPrefix'    => 'tssg-activity-log-view',
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => 'Nothing has posted yet.',
                'searchPlaceholder' => 'Search the ledger log...',
                'rowTemplate'       => 'admin.modules.ledger.ledger-log-rows',
                'filters'           => [
                    'search' => 'search',
                    'action' => 'log_action',
                ],
                'filterLabels'      => ['action' => 'Action'],
                'columns'           => [
                    ['key' => 'description', 'label' => 'Event'],
                    ['key' => 'source',      'label' => 'Source', 'sortable' => false],
                    ['key' => 'entry',       'label' => 'Entry',  'sortable' => false],
                    ['key' => 'actor_type',  'label' => 'Actor'],
                    ['key' => 'created_at',  'label' => 'Date', 'format' => 'datetime'],
                ],
            ],
        ];
    }

    // -- Upgrades

    /**
     * Books' three steps, in the order they run: a site whose chart
     * and start date exist is marked set up, so the wizard neither
     * takes it nor holds it (modules/setup.md 14); the document on
     * the receivable and payable lines posted before a line named
     * one (modules/reports.md 14); then the opening entries brought
     * to what each invoice owed on the Books start date (POSTING.md
     * 6). 3.0.0 is Books' first release, so they have work only on
     * a site that ran a release candidate.
     */
    public static function upgradeSteps(): array
    {
        return [
            '3.0.0' => [
                Upgrade\AfUpgradeSteps::class . '::stampSetup',
                Upgrade\AfUpgradeSteps::class . '::nameOpenLegs',
                Upgrade\AfUpgradeSteps::class . '::settleOpenings',
                Upgrade\AfUpgradeSteps::class . '::maskAccountNumbers',
            ],
        ];
    }

    /** A walk of either step that did not reach the end goes on with every tick, the naming first. */
    public static function settleOwed(?float $deadline): int
    {
        return Upgrade\AfUpgradeSteps::continueNaming($deadline)
            + Upgrade\AfUpgradeSteps::continueOpenings($deadline);
    }

    // -- Reports

    /**
     * The Books catalog on core's report framework, in the order of
     * the Reports page's tabs and of the cards inside them
     * (modules/reports.md 10): Statements, Sales, Expenses, then
     * Accounting. Every report is refused in one place, core's
     * ReportRunner, which asks for the Books grant, the report's tier
     * and its license feature; nothing here repeats that.
     */
    public static function reports(): array
    {
        return [
            Reports\ProfitAndLossReport::class,
            Reports\BalanceSheetReport::class,
            Reports\CashFlowReport::class,
            Reports\ReceivablesAgingReport::class,
            Reports\OpenInvoicesReport::class,
            Reports\SalesByClientReport::class,
            Reports\SalesByItemReport::class,
            Reports\ProfitByJobReport::class,
            Reports\PayablesAgingReport::class,
            Reports\UnpaidBillsReport::class,
            Reports\ExpensesByVendorReport::class,
            Reports\ExpensesByCategoryReport::class,
            Reports\MileageLogReport::class,
            Reports\LinesAwaitingReviewReport::class,
            Reports\ReconciliationReport::class,
            Reports\CashOutlookReport::class,
            Reports\SalesTaxLiabilityReport::class,
            Reports\Form1099SummaryReport::class,
            Reports\ScheduleCReport::class,
            Reports\TrialBalanceReport::class,
            Reports\GeneralLedgerReport::class,
            Reports\JournalReport::class,
            Reports\AccountantPackageReport::class,
        ];
    }

    // -- Import and export

    /**
     * The two Books datasets core's ExportStreamHandler streams, each
     * in its nonce mode behind a check of its own, restated against
     * the session: the 1099 list for filing, a Works Admin's alone
     * (modules/taxes.md 5, Tax\Form1099Export::allowed()), and the
     * accountant package, a Works Manager's (modules/reports.md 5,
     * Reports\AccountantPackage::allowed()). The assistant's export
     * tool lists no Books dataset, so no link is ever minted for
     * either. A report's own CSV is core's dataset, not one of these.
     */
    public static function exportPresets(): array
    {
        return [
            Tax\Form1099Export::DATASET        => Tax\Form1099Export::class,
            Reports\AccountantPackage::DATASET => Reports\AccountantPackage::class,
        ];
    }

    /**
     * Books' cards of the move from QuickBooks that read rows, each
     * under its importer id, so a run's row report and limits are the
     * client import's (core MOVE.md). The cards that read a file whole,
     * the opening balances and the comparison, are no importers.
     */
    public static function importers(): array
    {
        return [
            'qb_accounts' => Move\QuickBooksAccounts::class,
            'qb_vendors'  => Move\QuickBooksVendors::class,
            'qb_bills'    => Move\QuickBooksBills::class,
        ];
    }

    /**
     * Books' cards on the Move from QuickBooks page, core's
     * (modules/setup.md 4 and 5), in the page's order among the CRM's.
     */
    public static function moveCards(): array
    {
        return [
            Move\QuickBooksAccounts::class,
            Move\QuickBooksVendors::class,
            Move\QuickBooksBills::class,
            Move\QuickBooksBalances::class,
            Move\TrialBalanceCompare::class,
        ];
    }

    /**
     * What Books holds about a person, a supplier or a contractor,
     * for WordPress's Export and Erase Personal Data tools (core's
     * Privacy\PrivacyTools).
     */
    public static function privacySources(): array
    {
        return [Privacy\BooksPersonalData::class];
    }

    /**
     * What Books adds under the result of a card of the move that is
     * another app's (modules/setup.md 9): under the Products and
     * services card, the assistant's suggestion of an income account
     * for the items that came in with none, where the build carries
     * it. The view draws nothing where there is nothing to suggest.
     */
    public static function moveResultPanels(string $source, string $list): array
    {
        if ($source !== MovePage::QUICKBOOKS || $list !== 'items' || !class_exists(AI\Setup\ItemAccountSuggester::class)) {
            return [];
        }

        return ['admin.modules.move.partials.move-items-accounts'];
    }

    /** The row templates ListHandler may render: the Ledger tab's rows, the chart's, the Vendors list's, the Expenses page's three, the Sales tax tab's and, where carried, the Receipts worklist's and Banking's. */
    public static function rowTemplates(): array
    {
        $templates = [
            'admin.modules.ledger.ledger-log-rows',
            AccountingController::ACCOUNT_ROWS,
            VendorListController::VENDOR_ROWS,
            ExpensesController::EXPENSE_ROWS,
            ExpensesController::BILL_ROWS,
            ExpensesController::TRIP_ROWS,
            TaxesController::PERIOD_ROWS,
        ];

        if (class_exists(ReceiptsReviewController::class)) {
            $templates[] = ReceiptsReviewController::RECEIPT_ROWS;
        }

        if (class_exists(BankingController::class)) {
            $templates[] = BankingController::ACCOUNT_ROWS;
            $templates[] = BankingController::RULE_ROWS;
        }

        if (class_exists(BankReviewController::class)) {
            $templates[] = BankReviewController::LINE_ROWS;
        }

        return $templates;
    }

    // -- The short routes

    /**
     * The short record routes (/tssg/expense/31/ and the rest), the
     * links the assistant and the reminders carry: a trip and a receipt
     * open at the field tier, the receipt only while the inbox is
     * carried and covered; each resolves through the model's
     * adminEditUrl() and the row rules of canActOn().
     */
    public static function goRecords(): array
    {
        return [
            'expense' => ['model' => Model\Expense::class,     'match' => Model\Expense::class],
            'bill'    => ['model' => Model\Bill::class,        'match' => Model\Bill::class],
            'vendor'  => ['model' => Model\Vendor::class,      'match' => Model\Vendor::class],
            'trip'    => ['model' => Model\MileageTrip::class, 'match' => Model\MileageTrip::class, 'field' => true],
            'receipt' => ['model' => Model\InboxItem::class,   'match' => Model\InboxItem::class, 'field' => true, 'feature' => 'af_receipt_inbox'],
            'bank-account' => ['model' => Model\BankAccount::class, 'match' => Model\BankAccount::class, 'feature' => 'af_banking'],
            'bank-line'    => ['model' => Model\BankLine::class,    'match' => Model\BankLine::class,    'feature' => 'af_banking'],
            'bank-rule'    => ['model' => Model\BankRule::class,    'match' => Model\BankRule::class,    'feature' => 'af_banking'],
            // The link the af-tax-due reminder carries (modules/taxes.md 8).
            'tax-period'   => ['model' => Model\TaxPeriod::class,   'match' => Model\TaxPeriod::class],
            // An entry a ledger report or the assistant cites (modules/reports.md 10).
            'journal-entry' => ['model' => Model\JournalEntry::class, 'match' => Model\JournalEntry::class],
        ];
    }

    public static function goLists(): array
    {
        return [
            'expenses'   => 'tssg-expenses-list',
            'bills'      => 'tssg-expenses-list',
            'vendors'    => 'tssg-vendors-list',
            'receipts'   => 'tssg-receipts-review',
            'banking'    => 'tssg-banking',
            'bank-lines' => 'tssg-bank-review',
            // The Rules tab of the Banking page; the tab rides with the slug.
            'bank-rules' => 'tssg-banking&tab=rules',
        ];
    }

    public static function goFallbacks(): array
    {
        return [
            'expense'    => 'tssg-expenses-list',
            'bill'       => 'tssg-expenses-list',
            'vendor'     => 'tssg-vendors-list',
            'trip'       => 'tssg-expenses-list',
            'receipt'    => 'tssg-receipts-review',
            'tax-period' => 'tssg-taxes',
            'journal-entry' => 'tssg-accounting',
        ];
    }

    /** The pages whose rows open the activity view, which its Back link may return to. */
    public static function activityReturnSlugs(): array
    {
        return [
            'tssg-accounting', 'tssg-accounting-activity',
            'tssg-vendors-list', 'tssg-vendor-activity',
            'tssg-expenses-list', 'tssg-expense-activity', 'tssg-receipts-review',
            'tssg-banking', 'tssg-banking-activity',
            'tssg-taxes', 'tssg-tax-activity',
        ];
    }

    /**
     * The five scoped logs, each by exact class (modules/ledger.md 8,
     * modules/vendors.md 8, modules/expenses.md 8, modules/banking.md
     * 8, modules/taxes.md 8): an alias is logged against its vendor, and a mileage rate's
     * change against the rate, so the Expenses log carries it; an
     * import is logged against its statement and a confirmation
     * against its line, so the Banking log carries them.
     */
    public static function activityScopes(): array
    {
        return [
            Model\LedgerActivityLog::class  => [Model\Account::class, Model\JournalEntry::class, Model\Period::class],
            Model\VendorActivityLog::class  => [Model\Vendor::class],
            Model\ExpenseActivityLog::class => [
                Model\Expense::class,
                Model\Bill::class,
                Model\BillPayment::class,
                Model\VendorCredit::class,
                Model\MileageTrip::class,
                Model\InboxItem::class,
                Model\MileageRate::class,
            ],
            Model\BankingActivityLog::class => [
                Model\BankAccount::class,
                Model\BankStatement::class,
                Model\BankLine::class,
                Model\BankRule::class,
                Model\ImportFormat::class,
                Model\Reconciliation::class,
            ],
            // A part is logged against its rate (modules/taxes.md 8).
            Model\TaxActivityLog::class => [
                Model\TaxAgency::class,
                Model\TaxRate::class,
                Model\TaxPeriod::class,
            ],
        ];
    }

    /** The records whose sidebar timeline the activity refresh may rebuild. */
    public static function activityRefreshModels(): array
    {
        return [
            Model\Account::class,
            Model\JournalEntry::class,
            Model\Period::class,
            Model\Vendor::class,
            Model\Expense::class,
            Model\Bill::class,
            Model\BillPayment::class,
            Model\VendorCredit::class,
            Model\MileageTrip::class,
            Model\InboxItem::class,
            Model\BankAccount::class,
            Model\BankRule::class,
            Model\Reconciliation::class,
            Model\TaxAgency::class,
            Model\TaxRate::class,
            Model\TaxPeriod::class,
        ];
    }

    // -- Data

    /**
     * The Books tables in ERD.md's order, which is foreign-key order:
     * DatabaseInstaller creates each table and adds its keys before
     * the next, so a referenced table comes first. The ledger's six
     * bring tax_agencies, tax_rates, tax_rate_components and vendors
     * with them, since journal_lines keys two of those (modules/ledger.md
     * 3); the Vendors and Expenses modules add the eleven that follow
     * (modules/vendors.md 3, modules/expenses.md 3), expenses carrying
     * the allocation table's key to it since it is created later; the
     * Banking module adds the seven of tables 22 to 28 (modules/banking.md
     * 3), the account row first since every other Banking table keys
     * it, the lines after the statements and the matches after the
     * lines; the Taxes module adds the filing periods
     * (modules/taxes.md 3), which key the agencies, the accounts and
     * the journal; the Reports module adds the account an item posts
     * to (modules/reports.md 3), which keys the accounts; the move adds
     * what an account of another product's chart is in Books, last
     * (modules/setup.md 3), which keys them too. The data layer ships
     * whole.
     */
    public static function tables(): array
    {
        return [
            T\AccountTable::class,
            T\TaxAgencyTable::class,
            T\TaxRateTable::class,
            T\TaxRateComponentTable::class,
            T\VendorTable::class,
            T\JournalEntryTable::class,
            T\JournalLineTable::class,
            T\PostingTable::class,
            T\PeriodTable::class,
            T\ClientAliasTable::class,
            T\BillTable::class,
            T\BillLineTable::class,
            T\BillPaymentTable::class,
            T\BillPaymentAllocationTable::class,
            T\VendorCreditTable::class,
            T\VendorAliasTable::class,
            T\ExpenseTable::class,
            T\ExpenseLineTable::class,
            T\InboxItemTable::class,
            T\MileageRateTable::class,
            T\MileageTripTable::class,
            T\BankAccountTable::class,
            T\ImportFormatTable::class,
            T\BankStatementTable::class,
            T\BankLineTable::class,
            T\BankRuleTable::class,
            T\BankMatchTable::class,
            T\ReconciliationTable::class,
            T\TaxPeriodTable::class,
            T\ItemAccountTable::class,
            T\AccountMappingTable::class,
        ];
    }
}
