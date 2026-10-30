<?php
// src/Bootstrap/PublicRoutes.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\AI\Mcp\McpRouter;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Controllers\Public\CalendarFeedController;
use TSSG\Works\Controllers\Public\FileStreamController;
use TSSG\Works\Controllers\Public\GoController;
use TSSG\Works\Controllers\Public\MarketingOptinController;
use TSSG\Works\Controllers\Public\SmsConsentController;
use TSSG\Works\Controllers\Public\UnsubscribeController;
use TSSG\Works\Controllers\Public\WorksEntryController;
use TSSG\Works\Handlers\CronRunHandler;
use TSSG\Works\Handlers\TwilioInboundHandler;

/**
 * Registers all public-facing controllers and webhook handlers.
 *
 * routes() is the one list of public entry points: core's ROUTES
 * and then each installed app's routes() (Apps::merged()).
 * RewriteManager walks the same list on activation to add each
 * controller's rewrite rule, so the two cannot drift. An entry the
 * build does not carry is skipped: the free build omits the paid
 * modules' public pages, the Twilio webhook and the AI app
 * connection router, which claims its paths by request line and
 * owns no rewrite rule. The Works entry point comes first so its
 * exact-match rule sits at the root of the /tssg namespace.
 */
final class PublicRoutes
{
    /** @var array<int, class-string> */
    private const ROUTES = [
        WorksEntryController::class,
        GoController::class,
        TwilioInboundHandler::class,
        CronRunHandler::class,
        McpRouter::class,
        CalendarFeedController::class,
        SmsConsentController::class,
        UnsubscribeController::class,
        MarketingOptinController::class,
        FileStreamController::class,
    ];

    /** @return array<int, class-string> core's routes, then each app's */
    public static function routes(): array
    {
        return Apps::merged('routes', self::ROUTES);
    }

    public static function register(): void
    {
        foreach (self::routes() as $route) {
            if (class_exists($route)) {
                $route::register();
            }
        }
    }

    /**
     * The shipped public controllers that own a rewrite rule, in
     * registration order. Webhook and cron handlers intercept on a
     * query var and have no rule to add.
     *
     * @return array<int, class-string>
     */
    public static function rewriteControllers(): array
    {
        $controllers = [];

        foreach (self::routes() as $route) {
            if (class_exists($route) && method_exists($route, 'addRewriteRule')) {
                $controllers[] = $route;
            }
        }

        return $controllers;
    }
}
