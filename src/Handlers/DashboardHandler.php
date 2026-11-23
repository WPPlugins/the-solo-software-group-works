<?php
// src/Handlers/DashboardHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Service\DashboardLayout;

/**
 * The person's own order for the dashboard's panels (APPS.md,
 * Dashboard), posted by dashboard-arrange.js: each move while the
 * dashboard is arranged saves the order of the panels on the page,
 * and Reset to default forgets it.
 *
 * The order is the person's alone and is kept per app, so the app
 * is posted with it and must be one they may enter; the keys are
 * held to that app's registry by DashboardLayout, which drops any
 * it does not declare. The field tier, since every staff account
 * has a dashboard.
 */
final class DashboardHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_dashboard';
    }

    protected static function actions(): array
    {
        return [
            'tssg_dashboard_order'       => 'order',
            'tssg_dashboard_order_reset' => 'reset',
        ];
    }

    public static function order(): array
    {
        $app = self::app();

        return [
            'custom' => DashboardLayout::save(
                $app,
                DashboardLayout::registry(Apps::get($app)),
                self::optionalKeyList('order')
            ),
        ];
    }

    public static function reset(): array
    {
        DashboardLayout::reset(self::app());

        return ['custom' => false];
    }

    private static function app(): string
    {
        $app = self::optionalKey('app');

        if (!in_array($app, Apps::forUser(), true)) {
            throw new AjaxException('That dashboard is not one you can open.', 403);
        }

        return $app;
    }
}
