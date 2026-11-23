<?php
// src/Components/PaymentModal.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Expenses\AccountOptions;
use TSSG\Works\Af\Expenses\ExpenseService;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\BillPayment;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;

/**
 * The payment modal (modules/expenses.md 4): Paid to, fixed by whoever
 * opens it; Amount; Date with the ledger's rules; Method; Reference;
 * Paid from, the bank, card and cash accounts under a heading a kind
 * and My own money, the person's last used preselected; Memo; and the
 * vendor's open bills,
 * which tssg_af_payment_items lists when the modal opens and
 * expenses.js prefills in order up to the amount. Drawn once per page
 * that offers Record payment through partials.payment-modal; the
 * figures are the server's.
 */
class PaymentModal extends Component
{
    /** @var array<int|string, string|array<int, string>> AccountOptions::payingAccountGroups() */
    public array $accounts;

    public int $ownerAccountId = 0;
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

        if (BooksSetup::isLive()) {
            $this->ownerAccountId = (int) (new ChartService())->systemAccount(SystemAccounts::OWNER_INVESTMENT)->id;
        }

        $this->accounts        = AccountOptions::payingAccountGroups();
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
        return 'admin.components.payment-modal';
    }
}
