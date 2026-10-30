<?php
// src/Controllers/Public/WorksEntryController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Public;

defined('ABSPATH') || exit;

/**
 * Bare /tssg entry point for Works.
 *
 * Redirects to the dashboard so every install shares one
 * memorable URL. Logged-out visitors ride WordPress's own
 * admin auth: the login screen appears with the dashboard as
 * the preserved destination. Sits at the root of the /tssg
 * public namespace; the exact-match pattern never shadows the
 * tokenized and static routes beneath it.
 */
final class WorksEntryController extends AbstractStaticPublicController
{
    protected static function queryVar(): string
    {
        return 'tssg_entry';
    }

    /** Unused: the rule below matches the bare namespace root. */
    protected static function rewriteSlug(): string
    {
        return '';
    }

    /** Exact match on /tssg with no trailing slug. */
    public static function addRewriteRule(): void
    {
        add_rewrite_rule(
            '^tssg/?$',
            'index.php?' . static::queryVar() . '=1',
            'top'
        );
    }

    protected static function handlePage(): void
    {
        wp_safe_redirect(admin_url('admin.php?page=tssg-works'));
        exit;
    }

    /** Clean entry URL, e.g. https://site.com/tssg/ */
    public static function pageUrl(): string
    {
        return home_url(user_trailingslashit('tssg'));
    }
}
