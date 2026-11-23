<?php
// src/Controllers/Public/AbstractPublicController.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\Support\HtmlString;
use TSSG\Works\Bootstrap\Edition;
use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Bootstrap\Enqueue\PublicAssets;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\Log;

/**
 * Base public-facing controller.
 *
 * Uses WordPress rewrite rules for clean URLs:
 *   /tssg/verify/{token}
 *   /tssg/proposal/{token}
 *
 * WordPress flow:
 *   1. init registers rewrite rule mapping clean URL to query var
 *   2. query_vars filter whitelists the var (WP requires this)
 *   3. template_redirect checks if the var has a value
 *   4. If present, handle() enqueues the page's assets through
 *      PublicAssets::style() / script() / config() and calls
 *      renderPage()
 *   5. renderPage() enqueues the base stack, attaches the page
 *      config, prints the enqueued handles into the layout and
 *      renders the view
 *   6. exit() prevents WordPress from rendering its own template
 *
 * Rewrite rules are flushed on plugin activation/deactivation
 * via TSSGWorks::flushRewriteRules().
 *
 * Layout data: companyName is auto-injected into every renderPage()
 * call, along with headAssets and footerAssets, the stylesheet and
 * script tags WordPress prints for the handles the page enqueued.
 * Public pages never call wp_head() or wp_footer(); assets are
 * printed by handle so nothing another plugin queued reaches a
 * client document.
 *
 * Markup this class hands to a template (the asset tags, the nonce
 * field) is wrapped in HtmlString so the template prints it with
 * {{ }}: Blade's e() passes an Htmlable through untouched, so the
 * output is the same as a raw tag without one in the template.
 *
 * Forms on these pages carry a nonce bound to the record's public
 * token (nonceField() / verifiedInput()). The token in the URL is
 * the credential; the nonce adds freshness, so a form left open
 * past its window is re-rendered rather than acted on. A POST
 * handler reads its fields through verifiedInput(), which verifies
 * the nonce and reads in one place. The page's AJAX calls carry a
 * nonce too (PublicAssets::flushConfig()).
 *
 * A file goes out through streamDownload(), as an attachment that is
 * never cached; a subscribed calendar feed goes out through
 * streamInline(), read in place and revalidated by ETag, so an app
 * polling an unchanged feed gets a bare 304.
 */
abstract class AbstractPublicController
{
    /**
     * What a client sees when a form or an AJAX call arrives with a
     * nonce past its window: the page, not the action, is stale.
     */
    public const EXPIRED_MESSAGE = 'This page has expired. Reload it and try again.';

    /**
     * The query var this controller maps to internally.
     * e.g. 'tssg_verify', 'tssg_proposal'
     */
    abstract protected static function queryVar(): string;

    /**
     * The URL slug after /tssg/ for this controller.
     * e.g. 'verify', 'proposal', 'optin', 'pay'
     */
    abstract protected static function rewriteSlug(): string;

    /**
     * Handle the request when the query var is present.
     * Must call renderPage() or wp_die() before returning.
     */
    abstract protected static function handle(string $value): void;

    /**
     * Register rewrite rule, query var, and intercept hook, and keep
     * the route out of the host's page cache.
     */
    public static function register(): void
    {
        add_action('init', [static::class, 'addRewriteRule']);
        add_filter('query_vars', [static::class, 'addQueryVar']);
        add_action('template_redirect', [static::class, 'intercept']);
        add_filter('epc_exempt_uri_contains', [static::class, 'exemptFromPageCache']);
    }

    /**
     * Register the rewrite rule mapping clean URL to query var.
     * Pattern: /tssg/{slug}/{token}
     */
    public static function addRewriteRule(): void
    {
        add_rewrite_rule(
            '^tssg/' . static::rewriteSlug() . '/([^/]+)/?$',
            'index.php?' . static::queryVar() . '=$matches[1]',
            'top'
        );
    }

    /**
     * Whitelist the query var (required by WP for rewrite rules).
     */
    public static function addQueryVar(array $vars): array
    {
        $vars[] = static::queryVar();
        return $vars;
    }

    /**
     * Exempt this route from Endurance Page Cache, the file cache on
     * Bluehost installs that run without the Bluehost plugin. It
     * decides at init, before any of these pages has sent a header,
     * and keeps a signed-out response as a static file served
     * without PHP, whatever its Cache-Control or status. These pages
     * answer from live state, and a calendar feed link retired by
     * Regenerate or Turn off has to stop answering at once, so each
     * route is matched by its path and never cached.
     *
     * @param string[] $exempt Substrings of the request URI EPC skips
     * @return string[]
     */
    public static function exemptFromPageCache($exempt): array
    {
        $exempt   = is_array($exempt) ? $exempt : [];
        $exempt[] = '/tssg/' . static::rewriteSlug() . '/';

        return $exempt;
    }

    /**
     * Check if our query var is present and dispatch.
     */
    public static function intercept(): void
    {
        $value = get_query_var(static::queryVar(), '');

        // Cleaned first, then asked whether anything is left. A value
        // of one space, or an array, is not empty as it arrives and is
        // empty once cleaned, and an empty token is no token: a lookup
        // on '' reads as "the column is null" (Utils\Filter), which
        // found the newest contact with no link pending and drew its
        // page for whoever asked.
        $value = is_string($value) ? sanitize_text_field($value) : '';

        if ($value === '') {
            return;
        }

        static::handle($value);
        exit;
    }

    /**
     * Build the clean public URL for a token, in the shape the site's
     * permalinks settle on: core's canonical redirect adds the
     * trailing slash a slash-terminated structure expects, so the
     * link is handed out in that form rather than earning a 301 on
     * every visit (and every calendar app refresh).
     * e.g. https://site.com/tssg/meeting/abc123/
     *
     * @param string $token The unique token
     */
    public static function publicUrl(string $token): string
    {
        return home_url(user_trailingslashit('tssg/' . static::rewriteSlug() . '/' . $token));
    }

    /**
     * True for a form submission; everything else is a page view.
     */
    protected static function isPost(): bool
    {
        return isset($_SERVER['REQUEST_METHOD'])
            && strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) === 'POST';
    }

    /**
     * Nonce action for a form on a token-addressed page: bound to the
     * record's public token, so a field minted for one record does
     * not verify for another.
     */
    protected static function formNonceAction(string $token): string
    {
        return 'tssg_public_' . $token;
    }

    /**
     * Hidden nonce input for a form on a token-addressed page.
     * Core-built markup, returned as an HtmlString so templates
     * print it with {{ }}.
     */
    protected static function nonceField(string $token): HtmlString
    {
        return new HtmlString(wp_nonce_field(self::formNonceAction($token), '_tssg_nonce', false, false));
    }

    /**
     * The fields of a form submission, read only after the nonce
     * nonceField() printed has verified. Null on a missing, stale or
     * foreign nonce, and the caller re-renders the page with
     * EXPIRED_MESSAGE. $fields maps each POST key to how it is
     * read: key, text, textarea, plain (tags stripped, nothing else
     * touched), int, bool, ids (a list of ids, null when none was
     * posted) or map (a keyed list of textarea values). A form with
     * no fields passes an empty map: the check is the point.
     *
     * @param  array<string, string> $fields
     * @return array<string, mixed>|null
     */
    protected static function verifiedInput(string $token, array $fields): ?array
    {
        $nonce = sanitize_text_field(wp_unslash($_POST['_tssg_nonce'] ?? ''));

        if (!wp_verify_nonce($nonce, self::formNonceAction($token))) {
            return null;
        }

        $input = [];

        foreach ($fields as $key => $type) {
            $scalar = is_scalar($_POST[$key] ?? null);

            $input[$key] = match ($type) {
                'key'      => $scalar ? sanitize_key($_POST[$key]) : '',
                'text'     => $scalar ? sanitize_text_field(wp_unslash((string) $_POST[$key])) : '',
                'textarea' => $scalar ? sanitize_textarea_field(wp_unslash((string) $_POST[$key])) : '',
                'plain'    => $scalar ? wp_strip_all_tags(wp_unslash((string) $_POST[$key])) : '',
                'int'      => $scalar ? (int) $_POST[$key] : 0,
                'bool'     => !empty($_POST[$key]),
                'ids'      => is_array($_POST[$key] ?? null) ? array_map('absint', wp_unslash($_POST[$key])) : null,
                'map'      => is_array($_POST[$key] ?? null) ? map_deep(wp_unslash($_POST[$key]), 'sanitize_textarea_field') : [],
            };
        }

        return $input;
    }

    /**
     * Render a standalone public page.
     *
     * Layout variables (companyName, headAssets, footerAssets) are
     * auto-injected so the public layout always has them. The page's
     * own handles must already be enqueued when this runs; the base
     * stack is enqueued here.
     *
     * @param string $view   Blade view path
     * @param array  $data   Variables to pass to the view
     * @param int    $status HTTP status code
     */
    protected static function renderPage(
        string $view,
        array  $data = [],
        int    $status = 200
    ): void {
        status_header($status);
        header('Content-Type: text/html; charset=utf-8');
        // Public pages reflect mutable state (accepted, expired) so they
        // must never be served from a cache.
        nocache_headers();
        self::guardHeaders();

        PublicAssets::base();
        // The page config, with the AJAX nonce, prints once ahead of
        // the public core; the page's own config() calls have run.
        PublicAssets::flushConfig();
        // Core-printed tag markup, wrapped so the layout prints it
        // with {{ }} rather than a raw tag. The explicit-handle form
        // prints the page's handles and their dependencies only, so
        // nothing another plugin queued reaches a client document.
        $data['headAssets']   = new HtmlString(AssetConfig::printStyles(PublicAssets::styleHandles()));
        $data['footerAssets'] = new HtmlString(AssetConfig::printScripts(PublicAssets::scriptHandles()));

        $data = array_merge(self::layoutData(), $data);

        try {
            tssg_works_display_view($view, $data);
        } catch (\Throwable $e) {
            Log::debug('[AbstractPublicController] Render failed: ' . $e->getMessage());
            self::renderFallback($data);
        }
    }

    /**
     * Send generated content as a file download.
     *
     * A download reflects mutable state the same way a page does --
     * a visit moves, a meeting is re-sent -- so it is never served
     * from a cache.
     */
    protected static function streamDownload(
        string $content,
        string $filename,
        string $contentType
    ): void {
        nocache_headers();
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $contentType . '; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($content));

        self::writeOutput($content);
    }

    /**
     * Send generated content to be read in place: a calendar app's
     * subscription, which fetches the same URL again and again.
     *
     * Unlike a download it may be revalidated rather than refetched.
     * The ETag is a hash of the body, so a client that sends it back
     * gets a bare 304 until the content actually changes; no-cache
     * makes it ask every time, private keeps it out of shared caches.
     */
    protected static function streamInline(
        string $content,
        string $contentType,
        string $filename = ''
    ): void {
        $etag = '"' . md5($content) . '"';

        header('Cache-Control: private, no-cache');
        header('ETag: ' . $etag);

        // A bare 304: no body, and not the text/html type WordPress
        // sent ahead of template_redirect, which describes nothing.
        if (self::ifNoneMatch($etag)) {
            header_remove('Content-Type');
            status_header(304);
            return;
        }

        $disposition = 'inline';
        if ($filename !== '') {
            $disposition .= '; filename="' . $filename . '"';
        }

        status_header(200);
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $contentType . '; charset=utf-8');
        header('Content-Disposition: ' . $disposition);
        header('Content-Length: ' . strlen($content));

        self::writeOutput($content);
    }

    /**
     * The three headers every public page answers with. The type it
     * declares is the type it is (nosniff). Its address is its
     * credential, the token in the path, so a link followed off the
     * page to another site carries no Referer (same-origin). And the
     * page is drawn in this site's own frames only, the admin's
     * preview among them, never inside another site's
     * (SAMEORIGIN), where a press could be led. A download carries
     * the first alone.
     */
    private static function guardHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('X-Frame-Options: SAMEORIGIN');
    }

    /**
     * Whether the request already holds $etag. A proxy may weaken
     * the tag (W/"...") or forward several candidates at once; any
     * one of them matching, or *, is a hit. Read from the request
     * headers the way isPost() reads the method.
     */
    private static function ifNoneMatch(string $etag): bool
    {
        $header = isset($_SERVER['HTTP_IF_NONE_MATCH'])
            ? sanitize_text_field(wp_unslash($_SERVER['HTTP_IF_NONE_MATCH']))
            : '';

        if ($header === '') {
            return false;
        }

        foreach (explode(',', $header) as $candidate) {
            $candidate = preg_replace('#^W/#', '', trim($candidate));

            if ($candidate === $etag || $candidate === '*') {
                return true;
            }
        }

        return false;
    }

    /**
     * A generated body (ICS), not HTML: it is written to the output
     * stream, not printed into a page.
     */
    private static function writeOutput(string $content): void
    {
        $out = fopen('php://output', 'wb');
        if ($out !== false) {
            fwrite($out, $content); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- php://output is the response body, not a file
            fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the output stream, not a file
        }
    }

    /**
     * Base layout variables available to every public page. Assets
     * are not among them: the layout prints those by handle from
     * headAssets and footerAssets, which renderPage() captures.
     */
    private static function layoutData(): array
    {
        return [
            'companyName' => Settings::companyName(),
        ];
    }

    /**
     * Minimal HTML fallback if Blade rendering fails.
     */
    private static function renderFallback(array $data): void
    {
        $title   = $data['title']   ?? Edition::name();
        $heading = $data['heading'] ?? '';
        $message = $data['message'] ?? '';
        $success = $data['success'] ?? false;
        $color   = $success ? '#3A8E6E' : '#B84040';

        echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . esc_html($title) . '</title></head>'
            . '<body style="font-family:sans-serif;display:flex;justify-content:center;'
            . 'align-items:center;min-height:100vh;margin:0;background:#F5F7FA;">'
            . '<div style="text-align:center;max-width:420px;padding:40px;">'
            . '<h1 style="color:' . esc_attr($color) . ';font-size:24px;">' . esc_html($heading) . '</h1>'
            . '<p style="color:#5E6F87;font-size:15px;line-height:1.6;">' . esc_html($message) . '</p>'
            . '</div></body></html>';
    }
}
