<?php
// src/Controllers/Admin/Vendors/VendorActivityListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Vendors;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\VendorActivityLog;
use TSSG\Works\Controllers\Admin\Abstract\AbstractActivityListController;

/**
 * The Vendors activity page (modules/vendors.md 8), reached from the
 * Activity pill on the Vendors list: every vendor created, edited,
 * archived, restored or trashed, every alias added or removed and
 * every tax id set or cleared, on the shared activity list.
 */
class VendorActivityListController extends AbstractActivityListController
{
    protected function activityModelClass(): string
    {
        return VendorActivityLog::class;
    }

    protected function activityPageTitle(): string
    {
        return 'Vendor Activity';
    }

    protected function activityMenuSlug(): string
    {
        return 'tssg-vendor-activity';
    }

    protected function backSlug(): string
    {
        return 'tssg-vendors-list';
    }

    protected function backLabel(): string
    {
        return 'Vendors';
    }

    protected function pageHintText(): string
    {
        return 'A read-only log of the vendors: who was added, edited, archived or'
            . ' restored, the other names each is known by, and when a tax ID was'
            . ' set or cleared. The number itself is never shown here.';
    }
}
