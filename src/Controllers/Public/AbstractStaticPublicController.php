<?php
// src/Controllers/Public/AbstractStaticPublicController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Public;

defined('ABSPATH') || exit;

/**
 * Base for static public pages with no token in the URL.
 *
 * Extends AbstractPublicController but overrides the rewrite
 * rule and intercept to handle tokenless routes:
 *   /tssg/sms-consent (no capture group)
 *
 * Subclasses implement handlePage() instead of handle().
 * Use pageUrl() instead of publicUrl() for link generation.
 */
abstract class AbstractStaticPublicController extends AbstractPublicController
{
    /**
     * Handle the static page request.
     * No token or value involved.
     */
    abstract protected static function handlePage(): void;

    /**
     * Register tokenless rewrite rule.
     * Pattern: /tssg/{slug} with no capture group.
     */
    public static function addRewriteRule(): void
    {
        add_rewrite_rule(
            '^tssg/' . static::rewriteSlug() . '/?$',
            'index.php?' . static::queryVar() . '=1',
            'top'
        );
    }

    /**
     * Check if the flag query var is set and dispatch.
     */
    public static function intercept(): void
    {
        $value = get_query_var(static::queryVar(), '');

        if ($value === '') {
            return;
        }

        static::handlePage();
        exit;
    }

    /**
     * Satisfies the parent abstract. Delegates to handlePage().
     */
    protected static function handle(string $value): void
    {
        static::handlePage();
    }

    /**
     * Build the clean public URL for this static page, in the shape
     * publicUrl() hands out (the permalinks' trailing slash).
     * e.g. https://site.com/tssg/sms-consent/
     */
    public static function pageUrl(): string
    {
        return home_url(user_trailingslashit('tssg/' . static::rewriteSlug()));
    }
}
