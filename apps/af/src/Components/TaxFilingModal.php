<?php
// src/Components/TaxFilingModal.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Expenses\AccountOptions;
use TSSG\Works\Af\Expenses\ExpenseService;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\BillPayment;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Tax\FilingService;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;

/**
 * The Mark filed modal (modules/taxes.md 4), the payment modal's
 * sibling: the period's figures, Filed on, Confirmation number, the
 * switch "I paid it too" and, behind it, the payment: Paid from (the
 * bank, card and cash accounts under a heading a kind, My own money,
 * Not sure yet, the person's last used preselected), Paid on with the
 * ledger's date rules, Amount paid, Method, Reference, and the
 * difference line when the amount is not the net due. Record payment
 * opens the same modal on a filed period with the filing fields
 * read-only. Drawn once per page that offers either; taxes.js fills
 * it for the period through tssg_af_tax_period_preview, so every
 * figure is the server's.
 */
class TaxFilingModal extends Component
{
    /** @var array<int, string> account id => name, My own money among them */
    public array $accounts;

    /** The bank, card and cash accounts under a heading a kind (AccountOptions::payingAccountGroups()). */
    public array $accountGroups;

    /** What FilingService adds to them: My own money, by account id. */
    public array $ownerAccounts;

    public int $lastAccountId;

    /** @var array<string, string> */
    public array $methods;

    public string $currencySymbol;
    public string $today;
    public string $firstOpenDay;
    public string $latestDate;
    public string $booksStart;
    public string $booksStartLabel;
    public string $latestLabel;

    public function __construct()
    {
        $periods = new PeriodService();
        $start   = $periods->booksStartDate();
        $first   = $periods->firstOpenDay();
        if ($start !== null && $start > $first) {
            $first = $start;
        }

        $this->accounts        = FilingService::payingAccounts();
        $this->accountGroups   = AccountOptions::payingAccountGroups();
        $this->ownerAccounts   = array_diff_key($this->accounts, AccountOptions::payingAccounts());
        $this->lastAccountId   = (int) UserSettings::get(ExpenseService::LAST_PAID_FROM, 0);
        $this->methods         = BillPayment::METHOD_LABELS;
        $this->currencySymbol  = FormatUtils::currencySymbol(AfSettings::currency());
        $this->today           = current_time('Y-m-d');
        $this->firstOpenDay    = $first;
        $this->latestDate      = $periods->latestEntryDate();
        $this->booksStart      = $start ?? '';
        $this->booksStartLabel = $start === null ? '' : FormatUtils::date($start);
        $this->latestLabel     = FormatUtils::date($this->latestDate);
    }

    public function render(): string
    {
        return 'admin.components.tax-filing-modal';
    }
}
