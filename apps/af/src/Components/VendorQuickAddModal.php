<?php
// src/Components/VendorQuickAddModal.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Expenses\AccountOptions;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;

/**
 * The vendor quick-add modal (modules/vendors.md 4): Name, Default
 * category and Terms, the action Add vendor, and More options, a link
 * to the full vendor page carrying the typed name through the signed
 * Add New link. Opened by the picker's New vendor row (vendors.js),
 * which prefills the typed term; tssg_af_vendor_create answers the new
 * option and the picker selects it. Drawn once per page through
 * partials.vendor-quick-add-modal.
 */
class VendorQuickAddModal extends Component
{
    /** @var array<int|string, string|array<int, string>> AccountOptions::categoryGroups() */
    public array $categoryOptions;

    public string $newUrl;

    public function __construct()
    {
        $this->categoryOptions = AccountOptions::categoryGroups();
        $this->newUrl          = AbstractEditController::newRecordUrl('tssg-vendor-edit');
    }

    public function render(): string
    {
        return 'admin.components.vendor-quick-add-modal';
    }
}
