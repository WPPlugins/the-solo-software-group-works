<?php
// src/Components/VendorBalancePanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Utils\FormatUtils;

/**
 * The Balance panel on the vendor page (modules/vendors.md 4): the
 * open bills' balance due, the payments' unapplied remainder, the
 * credits still available and the net owed, from VendorBalance; a
 * surplus of payments and credits over the bills reads as Unapplied
 * in place of a negative balance. The panel carries core's app panel
 * refresh attributes, so it redraws after a payment is recorded from
 * this page; VendorHandler::balancePanel() renders this component
 * again for that answer.
 */
class VendorBalancePanel extends Component
{
    public int $vendorId;
    public string $open;
    public string $unapplied;
    public string $credits;
    public string $owed;
    public string $surplus;
    public string $fronted;
    public bool $hasFronted;
    public bool $hasSurplus;
    public bool $settled;

    public function __construct(Vendor $vendor)
    {
        $balance = $vendor->balance();
        $code    = $balance->owed->currency();

        $this->vendorId   = (int) $vendor->id;
        $this->open       = FormatUtils::currency($balance->openBills->toDecimal(), $code);
        $this->unapplied  = FormatUtils::currency($balance->unappliedPayments->toDecimal(), $code);
        $this->credits    = FormatUtils::currency($balance->availableCredits->toDecimal(), $code);
        $this->owed       = FormatUtils::currency($balance->owed->toDecimal(), $code);
        $this->surplus    = FormatUtils::currency($balance->surplus->toDecimal(), $code);
        $this->fronted    = FormatUtils::currency($balance->fronted->toDecimal(), $code);
        $this->hasFronted = !$balance->fronted->isZero();
        $this->hasSurplus = !$balance->surplus->isZero();
        $this->settled    = $balance->isSettled();
    }

    public function render(): string
    {
        return 'admin.components.vendor-balance-panel';
    }
}
