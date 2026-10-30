<?php
// src/Components/AccountMenu.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettings;

/**
 * Account disclosure for the admin header: the signed-in name
 * and access tier, a link to My Profile, and sign out.
 *
 * The CRM hides WordPress's toolbar on its own pages, and the
 * toolbar is where WordPress puts sign out. Without this an
 * account whose only role is a CRM role has no way to leave.
 *
 * Rendered twice, once in the nav utilities for wide screens and
 * once at the foot of the mobile nav menu, with header.css
 * showing whichever fits. The nav items above it are already
 * rendered in both places for the same reason.
 *
 * The tier badge sits beside the name so reduced access reads
 * where the account does, rather than competing for room in the
 * nav utilities. It is empty for accounts with no CRM tier, who
 * never reach a page carrying this header.
 *
 * $placement is 'utils' or 'menu' and only tags the markup for
 * that CSS; the content is identical either way.
 */
class AccountMenu extends Component
{
    public string $placement;
    public string $displayName;
    public string $tierLabel;
    public string $profileUrl;
    public string $logoutUrl;

    public function __construct(string $placement = 'utils')
    {
        $this->placement = $placement === 'menu' ? 'menu' : 'utils';

        // The CRM display name, which falls back to the WordPress
        // profile, so the header names an account the same way every
        // message and document does.
        $name = trim(UserSettings::displayName());

        $this->displayName = $name !== '' ? $name : 'Account';
        $this->tierLabel   = Access::currentTierLabel();
        $this->profileUrl  = Settings::sectionUrl('user');
        $this->logoutUrl   = wp_logout_url(admin_url('admin.php?page=tssg-works'));
    }

    public function render()
    {
        return 'admin.components.account-menu';
    }
}
