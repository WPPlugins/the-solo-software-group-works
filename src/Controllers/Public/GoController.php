<?php
// src/Controllers/Public/GoController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\AbstractMessage;

/**
 * Short semantic routes into the admin.
 *
 * Three URL shapes:
 *
 *   /tssg/{entity}/{id}   record edit or view page
 *   /tssg/{plural}        module list page
 *   /tssg/q/{token}       omni results page
 *
 * These exist so outbound links (AI SMS replies, admin
 * notifier texts) stay short and human-readable. Every record
 * slug maps to a model class, core's one row (the notifier) and
 * each installed app's goRecords() rows; resolveById() returns
 * the correctly typed instance for STI families, and the model's
 * own adminEditUrl or adminViewUrl supplies the destination,
 * so type forks stay in the models.
 *
 * The list and omni routes ride WordPress admin auth on the
 * redirect target. The record route answers before it looks
 * anything up: a logged-out visitor goes to the login screen
 * with the short route as redirect_to, the same answer for any
 * id, and resolves it after signing in. A signed-in account
 * that cannot read the module lands on its list whether or not
 * the id exists, as do unknown slugs, missing ids and records
 * scoped away from the account (a visit or log it may not
 * view), so the Location header never discloses whether a
 * record exists. An account that cannot open that list either
 * (a Servicer) lands on the dashboard instead.
 *
 * Emitters use the static builders (urlFor, recordUrl,
 * omniUrl) rather than composing paths by hand.
 */
final class GoController extends AbstractPublicController
{
    /**
     * Core's record slug => its row: the model the id is resolved
     * through and the class a record is matched by when a link is
     * built for it; a row with field set opens at the field tier,
     * so a Servicer can follow a link to their own visit or log
     * (canActOn() on the loaded record is the real gate), and names
     * the feature whose absence sends them to the dashboard. Each
     * installed app's goRecords() rows follow (records()).
     */
    private const RECORDS = [
        'notifier' => ['model' => AbstractMessage::class, 'match' => AbstractMessage::class],
    ];

    /** Core's list slug => admin page; each app's goLists() follow (lists()). */
    private const LISTS = [
        'messaging' => 'tssg-messaging-list',
        'logs'      => 'tssg-logs',
    ];

    /** Core's record slug => fallback list page for missing ids; each app's goFallbacks() follow (fallbacks()). */
    private const FALLBACKS = [
        'notifier' => 'tssg-messaging-list',
    ];

    protected static function queryVar(): string
    {
        return 'tssg_go';
    }

    /** Unused: rules below register their own patterns. */
    protected static function rewriteSlug(): string
    {
        return '';
    }

    /** Unused: intercept() below owns dispatch. */
    protected static function handle(string $value): void
    {
    }

    /**
     * Three patterns. Registration order puts the record rule
     * first, so /tssg/{word}/{digits} resolves here while the
     * existing token routes keep everything non-numeric.
     */
    public static function addRewriteRule(): void
    {
        add_rewrite_rule(
            '^tssg/q/([^/]+)/?$',
            'index.php?tssg_go_q=$matches[1]',
            'top'
        );

        add_rewrite_rule(
            '^tssg/(' . implode('|', array_keys(self::lists())) . ')/?$',
            'index.php?tssg_go_list=$matches[1]',
            'top'
        );

        add_rewrite_rule(
            '^tssg/([a-z][a-z-]*)/(\d+)/?$',
            'index.php?tssg_go=$matches[1]&tssg_go_id=$matches[2]',
            'top'
        );
    }

    public static function addQueryVar(array $vars): array
    {
        $vars[] = 'tssg_go';
        $vars[] = 'tssg_go_id';
        $vars[] = 'tssg_go_list';
        $vars[] = 'tssg_go_q';

        return $vars;
    }

    public static function intercept(): void
    {
        $omni = sanitize_text_field(get_query_var('tssg_go_q', ''));
        if ($omni !== '') {
            self::redirect(admin_url('admin.php?page=tssg-omni&token=' . rawurlencode($omni)));
        }

        $list = sanitize_key(get_query_var('tssg_go_list', ''));
        if ($list !== '' && isset(self::lists()[$list])) {
            self::redirect(admin_url('admin.php?page=' . self::lists()[$list]));
        }

        $slug = sanitize_key(get_query_var('tssg_go', ''));
        $id   = (int) get_query_var('tssg_go_id', 0);

        if ($slug !== '' && $id > 0) {
            if (!is_user_logged_in()) {
                self::redirect(wp_login_url(self::recordUrl($slug, $id)));
            }

            self::redirect(self::resolveRecord($slug, $id));
        }
    }

    // -- Maps

    /** @return array<string, array{model: class-string, match: class-string, field?: bool, feature?: string}> core's rows, then each app's, built once */
    private static function records(): array
    {
        static $records = null;

        return $records ??= Apps::merged('goRecords', self::RECORDS);
    }

    /** @return array<string, string> core's list slugs, then each app's, built once */
    private static function lists(): array
    {
        static $lists = null;

        return $lists ??= Apps::merged('goLists', self::LISTS);
    }

    /** @return array<string, string> core's fallbacks, then each app's, built once */
    private static function fallbacks(): array
    {
        static $fallbacks = null;

        return $fallbacks ??= Apps::merged('goFallbacks', self::FALLBACKS);
    }

    // -- Emission builders

    /**
     * Short record URL for a slug and id, e.g. /tssg/invoice/12/.
     * Built in the shape the permalinks settle on, as publicUrl()
     * is, so the link skips core's canonical 301.
     */
    public static function recordUrl(string $slug, int $id): string
    {
        return home_url(user_trailingslashit('tssg/' . $slug . '/' . $id));
    }

    /** Short omni results URL for a token. */
    public static function omniUrl(string $token): string
    {
        return home_url(user_trailingslashit('tssg/q/' . $token));
    }

    /**
     * Whether a URL is one of these short routes on this site and
     * nothing more: a record page, a list, or an omni results page,
     * with no query string. Every one of those opens behind the CRM
     * sign-in, which is what a link handed to an AI app has to
     * guarantee; a client-facing page, which carries a token where
     * the id would be, and a download link never match.
     */
    public static function isShortRoute(string $url): bool
    {
        $home = untrailingslashit(home_url());

        if (strncmp($url, $home . '/', strlen($home) + 1) !== 0) {
            return false;
        }

        $parts = wp_parse_url($url);

        if (!is_array($parts) || !empty($parts['query']) || !empty($parts['fragment'])) {
            return false;
        }

        $base = (string) (wp_parse_url($home, PHP_URL_PATH) ?: '');
        $path = trim(substr((string) ($parts['path'] ?? ''), strlen($base)), '/');

        $records = implode('|', array_map('preg_quote', array_keys(self::records())));
        $lists   = implode('|', array_map('preg_quote', array_keys(self::lists())));

        return (bool) preg_match(
            '#^tssg/(?:q/[A-Za-z0-9_-]+|(?:' . $lists . ')|(?:' . $records . ')/[1-9][0-9]*)$#',
            $path
        );
    }

    /**
     * Short record URL for a model instance: the first row whose
     * match class the record is an instance of, so an app lists a
     * subclass's row before its parent's. Unmapped records fall
     * back to their own admin URL, or empty when they have none.
     */
    public static function urlFor(?object $record): string
    {
        if (!$record || empty($record->id)) {
            return '';
        }

        foreach (self::records() as $slug => $row) {
            if ($record instanceof $row['match']) {
                return self::recordUrl($slug, (int) $record->id);
            }
        }

        return self::adminUrlFrom($record);
    }

    // -- Resolution

    /**
     * Admin destination for a record route. Missing records,
     * records the account may not view, and unknown slugs land
     * on the matching list page, keeping the response shape
     * identical either way. The capability check runs before the
     * lookup, so an account below the module's tier gets the list
     * for every id and cannot probe; a visit or log is asked at
     * the field tier, the tier of its page, and then canActOn()
     * decides on the loaded record.
     */
    private static function resolveRecord(string $slug, int $id): string
    {
        $fallback = admin_url('admin.php?page=' . self::fallbackSlug($slug));
        $row      = self::records()[$slug] ?? null;

        if ($row === null) {
            return $fallback;
        }

        $class   = $row['model'];
        $field   = !empty($row['field']);
        $feature = (string) ($row['feature'] ?? '');

        if (!current_user_can($field ? Access::CAP_FIELD : Access::capabilityForModel($class))) {
            return $fallback;
        }

        // And the app, before the lookup: the Location header was the
        // record's own page for an id that exists and the list for one
        // that does not, to a person without the app (security pass 5,
        // R4 P7).
        if (!Apps::holds($class)) {
            return $fallback;
        }

        // A build without the row's module answers its page with the
        // Pro page (a visit or log without the services module),
        // which is no place for a Servicer following an older
        // reminder link: they get the dashboard.
        if ($field && $feature !== '' && !Access::carries($feature) && !current_user_can(Access::CAP_CORE)) {
            return $fallback;
        }

        $record = $class::resolveById($id);

        if (!$record || !Access::canActOn($record, 'view')) {
            return $fallback;
        }

        $target = self::adminUrlFrom($record);

        return $target !== '' ? $target : $fallback;
    }

    /**
     * List page a record route falls back to, or the dashboard
     * when the account cannot open that list, so a Servicer
     * lands somewhere that opens rather than on a refusal.
     */
    private static function fallbackSlug(string $slug): string
    {
        $list = self::fallbacks()[$slug] ?? 'tssg-works';

        return current_user_can(Access::capabilityForNavSlug($list)) ? $list : 'tssg-works';
    }

    /** A record's own admin URL, edit preferred over view. */
    private static function adminUrlFrom(object $record): string
    {
        if (method_exists($record, 'adminEditUrl')) {
            $url = (string) $record->adminEditUrl();
            if ($url !== '') {
                return $url;
            }
        }

        if (method_exists($record, 'adminViewUrl')) {
            return (string) $record->adminViewUrl();
        }

        return '';
    }

    private static function redirect(string $target): void
    {
        wp_safe_redirect($target, 302);
        exit;
    }
}
