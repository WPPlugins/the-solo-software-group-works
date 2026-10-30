<?php
// src/Controllers/Admin/Abstract/GatesLicensedModules.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Abstract;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\LicenseLockedPage;

/**
 * License gating for whole admin pages. Mixed into the list,
 * edit, and view controller bases; each base's render() checks
 * licenseAllows() first and short-circuits to the locked page
 * when the install's tier is below the module's feature.
 *
 * Controllers for premium modules override licenseFeature()
 * with the Access::FEATURE_* value (the plain string; the
 * constants are the registry). The default empty string means
 * ungated, which is correct for every core module. Menu items
 * stay visible either way: visible-locked converts, hidden
 * does not.
 *
 * The locked page itself is drawn by LicenseLockedPage, which the
 * free build strips, so the call sits behind class_exists(). It
 * never fires there in practice: no controller the free build
 * ships declares a paid feature, and a module the build does not
 * carry has no controller to gate.
 */
trait GatesLicensedModules
{
    /** License feature gating this page; '' means ungated. */
    protected function licenseFeature(): string
    {
        return '';
    }

    protected function licenseAllows(): bool
    {
        $feature = $this->licenseFeature();

        return $feature === '' || Access::allows($feature);
    }

    /** One value line plus the upgrade action, in the admin shell. */
    protected function renderLicenseLocked(): void
    {
        if (class_exists(LicenseLockedPage::class)) {
            LicenseLockedPage::render($this->licenseFeature());
        }
    }
}
