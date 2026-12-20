<?php
// src/Controllers/Public/WorksEntryController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\AppSwitch;
use TSSG\Works\Bootstrap\LoginBranding;
use TSSG\Works\Controllers\Admin\MailController;

/**
 * The doors into Works, at the root of the /tssg namespace
 * (PUBLIC.md, Doors):
 *
 *   /tssg         the dashboard, in the app the person last used
 *   /tssg/crm     the dashboard in that app, one door an installed
 *   /tssg/books   app, named by its label in lowercase
 *   /tssg/mail    the person's Mail, in a build that carries the page
 *
 * Each is an address a person keeps on a home screen or types, so
 * each only redirects and none shows anything of the business. A
 * logged-out visitor meets WordPress's own sign-in with the door as
 * the preserved destination: the bare root and Mail ride the admin's
 * auth on their target, and an app's door asks first, since it has
 * something to do before it redirects (LoginBranding dresses both).
 *
 * An app's door makes that app the person's active one, as opening
 * one of the app's own pages does (APPS.md, The active app), and
 * lands on the dashboard. It takes nothing from the request but its
 * own path, and a person who may not enter the app lands on the
 * dashboard as they left it. Mail's door opens the page as the
 * envelope does, and the page shows a person only the mailboxes
 * they open.
 *
 * The doors stand under /tssg and never at the site's root, where
 * /books or /mail may be a page of the website's own. The patterns
 * are exact, so none shadows the tokenized and static routes
 * beneath the root, and no list or route takes a door's word.
 */
final class WorksEntryController extends AbstractStaticPublicController
{
    private const HOME = 'tssg-works';
    private const MAIL = 'mail';

    /** What the bare root's rule sets the query var to. */
    private const ROOT = '1';

    protected static function queryVar(): string
    {
        return 'tssg_entry';
    }

    /** Unused: the rules below match the root and each door. */
    protected static function rewriteSlug(): string
    {
        return '';
    }

    /** Exact matches: /tssg, then /tssg/{door}. */
    public static function addRewriteRule(): void
    {
        add_rewrite_rule(
            '^tssg/?$',
            'index.php?' . static::queryVar() . '=' . self::ROOT,
            'top'
        );

        $doors = array_map('preg_quote', self::words());

        if ($doors === []) {
            return;
        }

        add_rewrite_rule(
            '^tssg/(' . implode('|', $doors) . ')/?$',
            'index.php?' . static::queryVar() . '=$matches[1]',
            'top'
        );
    }

    /** What a door answers depends on who asks, so no page cache keeps one. */
    public static function exemptFromPageCache($exempt): array
    {
        $exempt = is_array($exempt) ? $exempt : [];

        foreach (self::words() as $door) {
            $exempt[] = '/tssg/' . $door;
        }

        return $exempt;
    }

    /**
     * The doors' words. Each door's rule stands ahead of the go
     * routes', so a list under the same word would never open, and
     * bin/smoke/registrations.php fails on one.
     *
     * @return string[]
     */
    public static function words(): array
    {
        return array_keys(self::doors());
    }

    public static function intercept(): void
    {
        $door = sanitize_key((string) get_query_var(static::queryVar(), ''));

        if ($door === '') {
            return;
        }

        self::open($door);
    }

    protected static function handlePage(): void
    {
        self::open(self::ROOT);
    }

    /** Clean entry URL, e.g. https://site.com/tssg/ */
    public static function pageUrl(): string
    {
        return home_url(user_trailingslashit('tssg'));
    }

    // -- Doors

    /**
     * Each door's word and the app it opens: an installed app's label
     * in lowercase and its slug, then Mail with no app. Built once.
     *
     * @return array<string, string>
     */
    private static function doors(): array
    {
        static $doors = null;

        if ($doors !== null) {
            return $doors;
        }

        $doors = [];

        foreach (Apps::all() as $slug => $app) {
            $word = sanitize_key($app::LABEL);

            if ($word !== '' && $word !== self::MAIL) {
                $doors[$word] = $slug;
            }
        }

        if (class_exists(MailController::class)) {
            $doors[self::MAIL] = '';
        }

        return $doors;
    }

    private static function open(string $door): void
    {
        $doors = self::doors();

        if (!isset($doors[$door])) {
            self::redirect(admin_url('admin.php?page=' . self::HOME));
        }

        if ($doors[$door] === '') {
            self::redirect(admin_url('admin.php?page=' . MailController::SLUG));
        }

        // The sign-in knows a Works destination by its admin page, which
        // a door is not, so the marker carries the branding.
        if (!is_user_logged_in()) {
            self::redirect(add_query_arg(LoginBranding::MARKER, '1', wp_login_url(self::doorUrl($door))));
        }

        Apps::switchTo($doors[$door]);

        self::redirect(AppSwitch::homeUrl());
    }

    private static function doorUrl(string $door): string
    {
        return home_url(user_trailingslashit('tssg/' . $door));
    }

    private static function redirect(string $target): void
    {
        nocache_headers();
        wp_safe_redirect($target, 302);
        exit;
    }
}
