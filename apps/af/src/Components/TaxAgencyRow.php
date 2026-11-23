<?php
// src/Components/TaxAgencyRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Repository\TaxPeriodRepository;

/**
 * One row of the Agencies group on the Rates tab (modules/taxes.md
 * 4): the agency's name, linking to its page; how often it files;
 * the next due date, which is its earliest period not yet paid, in
 * the Sales tax tab's words ("Due Nov 20", "Overdue, 9 days"); and
 * the balance of its sub-account under Sales Tax Payable, what the
 * books say is owed to it today.
 */
class TaxAgencyRow extends Component
{
    public TaxAgency $agency;
    public string $url;
    public string $cadence;
    public string $nextDue = '';
    public bool $overdue = false;
    public string $balance = '';
    /** What the tab's search box matches: the name, how often it files and the registration number, in lower case. */
    public string $search;

    private static ?LedgerQuery $ledger = null;

    public function __construct(TaxAgency $agency, string $today = '')
    {
        $today = $today !== '' ? $today : current_time('Y-m-d');

        $this->agency  = $agency;
        $this->url     = $agency->adminEditUrl();
        $this->cadence = $agency->cadenceLabel();
        $this->search  = mb_strtolower(trim($agency->displayTitle() . ' ' . $this->cadence . ' ' . (string) ($agency->registration ?? '')));

        $next = (new TaxPeriodRepository())->nextDue((int) $agency->id);
        if ($next instanceof TaxPeriod) {
            $this->nextDue = $next->dueLabel($today);
            $this->overdue = $next->isOverdue($today);
        }

        $account = $agency->liabilityAccount();
        if ($account instanceof Account) {
            self::$ledger ??= new LedgerQuery();
            $this->balance = self::$ledger->format(self::$ledger->balanceOf($account));
        }
    }

    public function render(): string
    {
        return 'admin.components.tax-agency-row';
    }
}
