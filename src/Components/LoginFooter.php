<?php
// src/Components/LoginFooter.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * Everything below the branded login card.
 *
 * Replaces core's #backtoblog and privacy links rather than sitting
 * under them, so the site's own destinations share one row under the
 * card: the site the visitor is signing in to, and its privacy page.
 * Core's back arrow is dropped with them, since the site link goes to
 * the home page rather than back anywhere. The sign-in page is public,
 * so nothing here links to the plugin's maker.
 *
 * The help line names the company rather than a person. A locked-out
 * technician needs to know who to ask, not the owner's address, and
 * publishing an administrator's name or email on a page anyone can
 * load is a disclosure with no matching benefit.
 */
class LoginFooter extends Component
{
    public string $action;
    public string $helpText;
    public string $siteLabel;
    public string $siteUrl;
    public string $privacyUrl;

    public function __construct(string $action = 'login')
    {
        $this->action     = $action;
        $this->helpText   = self::resolveHelpText($action);
        $this->siteLabel  = self::resolveSiteLabel();
        $this->siteUrl    = home_url('/');
        $this->privacyUrl = (string) get_privacy_policy_url();
    }

    /**
     * Only on the sign-in screen. On the reset screens the form in
     * front of the visitor already answers the question.
     */
    private static function resolveHelpText(string $action): string
    {
        if ($action !== 'login') {
            return '';
        }

        return sprintf(
            /* translators: %s: company or site name. */
            __('Trouble signing in? Contact your administrator at %s.', 'the-solo-software-group-works'),
            self::brandName()
        );
    }

    private static function resolveSiteLabel(): string
    {
        return sprintf(
            /* translators: %s: site name. */
            __('Visit %s', 'the-solo-software-group-works'),
            (string) get_bloginfo('name', 'display')
        );
    }

    private static function brandName(): string
    {
        $company = trim(Settings::string(SettingKeys::COMPANY_NAME, ''));

        if ($company !== '') {
            return $company;
        }

        return (string) get_bloginfo('name', 'display');
    }

    /** @see LoginBrand::viewData() */
    public function viewData(): array
    {
        return [
            'action'     => $this->action,
            'helpText'   => $this->helpText,
            'siteLabel'  => $this->siteLabel,
            'siteUrl'    => $this->siteUrl,
            'privacyUrl' => $this->privacyUrl,
        ];
    }

    public function render(): string
    {
        return 'admin.components.login-footer';
    }
}
