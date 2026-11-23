<?php
// src/Components/AppSetupOffer.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;

/**
 * How a site meets an app that arrived in an update (APPS.md,
 * Wizards): one card on the dashboard for each installed app
 * that names a wizard, has not been set up and was not declined,
 * with the app's SETUP_LINE, a link into the wizard and Not now.
 *
 * Works Admins only, since they alone run a wizard. Not now is
 * the site's answer, not the person's: it posts
 * tssg_app_setup_decline (AppSetupHandler), which stops the card
 * and the app's checklist row for everyone; the app stays in the
 * grid and opening it starts setup. The app whose own dashboard
 * is on screen is left out, because that dashboard is already
 * its setup card.
 */
class AppSetupOffer extends Component
{
    /** @var list<array{slug: string, name: string, label: string, line: string, url: string}> */
    public array $offers = [];

    public function __construct()
    {
        if (!Access::can(Access::CAP_ADMIN)) {
            return;
        }

        $active = Apps::active();

        foreach (Apps::all() as $slug => $app) {
            if ($slug === $active || !Apps::needsSetup($slug) || Apps::setupDeclined($slug)) {
                continue;
            }

            $this->offers[] = [
                'slug'  => $slug,
                'name'  => $app::displayName(),
                'label' => $app::LABEL,
                'line'  => $app::SETUP_LINE,
                'url'   => Apps::setupOf($slug)['url'],
            ];
        }
    }

    public function render(): string
    {
        return 'admin.components.app-setup-offer';
    }
}
