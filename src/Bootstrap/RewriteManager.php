<?php
// src/Bootstrap/RewriteManager.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

/**
 * Manages rewrite rules and plugin lifecycle hooks.
 *
 * Registers activation and deactivation hooks to ensure
 * all public controller rewrite rules are flushed when
 * the plugin is activated or deactivated.
 *
 * A new public controller is added to its app's routes() (or to
 * core's PublicRoutes list); the activation pass below reads the
 * same merged list.
 */
final class RewriteManager
{
    public static function register(): void
    {
        register_activation_hook(
            TSSG_WORKS_PLUGIN_DIR . 'tssg-works.php',
            [self::class, 'activate']
        );

        register_deactivation_hook(
            TSSG_WORKS_PLUGIN_DIR . 'tssg-works.php',
            [self::class, 'deactivate']
        );
    }

    /**
     * Plugin activation: register all rewrite rules then flush.
     */
    public static function activate(): void
    {
        // The same list PublicRoutes registers from, so a new public
        // controller is added in one place (PublicRoutes::routes()).
        foreach (PublicRoutes::rewriteControllers() as $controller) {
            $controller::addRewriteRule();
        }

        flush_rewrite_rules();
    }

    /**
     * Plugin deactivation: clean up rewrite rules.
     */
    public static function deactivate(): void
    {
        flush_rewrite_rules();
    }
}
