<?php
// src/Components/LoginBrand.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * Brand lockup at the top of the branded login card.
 *
 * The identity here is the site's own, not TSSG's. A technician
 * signing in to log a service visit works for the business running
 * the CRM, and the login is that business's front door. The company
 * logo already exists as a setting, is already cropped and capped by
 * ImageProcessor, and is already on quotes, invoices, and email, so
 * reusing it means one asset appears everywhere the CRM speaks.
 *
 * That also fixes the logo's background: the same file has to read on
 * white paper, so it lives on the white card rather than on the navy
 * masthead behind it.
 *
 * Resolution falls back rather than failing: company logo, then
 * company name, then the WordPress site title, which always exists.
 *
 * Rendered from LoginBranding rather than as an <x-tssg.*> tag, since
 * wp-login is not a Blade-rendered page.
 */
class LoginBrand extends Component
{
    public string $action;
    public string $logoUrl;
    public string $brandName;
    public string $heading;

    public function __construct(string $action = 'login')
    {
        $this->action    = $action;
        $this->logoUrl   = Settings::string(SettingKeys::COMPANY_LOGO_URL, '');
        $this->brandName = self::resolveBrandName();
        $this->heading   = self::resolveHeading($action);
    }

    /**
     * Company name first, since that is what the business calls
     * itself on its own paperwork. The site title is the floor and
     * is never empty on a working install.
     */
    private static function resolveBrandName(): string
    {
        $company = trim(Settings::string(SettingKeys::COMPANY_NAME, ''));

        if ($company !== '') {
            return $company;
        }

        return (string) get_bloginfo('name', 'display');
    }

    /**
     * The lockup carries the identity, so the heading only has to
     * name the task. Every wp-login action that can reach a branded
     * screen gets its own line.
     */
    private static function resolveHeading(string $action): string
    {
        return match ($action) {
            'lostpassword', 'retrievepassword' => __('Reset your password', 'the-solo-software-group-works'),
            'rp', 'resetpass'                  => __('Choose a new password', 'the-solo-software-group-works'),
            'logout'                           => __('Sign out', 'the-solo-software-group-works'),
            default                            => __('Sign in', 'the-solo-software-group-works'),
        };
    }

    /**
     * Explicit view data. Component::data() would work, but it
     * resolves public properties by reflection and folds in inherited
     * ones; naming them keeps the template's contract readable and
     * pinned.
     */
    public function viewData(): array
    {
        return [
            'action'    => $this->action,
            'logoUrl'   => $this->logoUrl,
            'brandName' => $this->brandName,
            'heading'   => $this->heading,
        ];
    }

    public function render(): string
    {
        return 'admin.components.login-brand';
    }
}
