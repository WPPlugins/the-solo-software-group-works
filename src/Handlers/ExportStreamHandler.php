<?php
// src/Handlers/ExportStreamHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use Throwable;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\ImportExport\CalendarExportService;
use TSSG\Works\Mail\AddressBookExport;
use TSSG\Works\Reports\ReportExportService;
use TSSG\Works\Utils\Crypt;
use TSSG\Works\Utils\Log;

/**
 * GET endpoint that streams export files, plus the accounting
 * preflight. Standalone like ListHandler: streaming cannot ride
 * the JSON dispatch envelope. A dataset streams through its
 * exporter: core's calendar, and each installed app's
 * exportPresets() (the CRM's clients and invoice presets); an
 * exporter with a preflight() answers the preflight call.
 *
 * Two authorization modes on the stream action:
 *
 *   Token   ?token= present. The token resolves a transient
 *           minted by mintTokenUrl() carrying the full,
 *           server-authored export params, expiry 30 minutes.
 *           Mint refuses a shape its owner could not perform and
 *           records that owner; the read side re-checks the tier
 *           against them and narrows the link's life on first
 *           open.
 *           No login is required, so nopriv is registered: the
 *           link has to open from a phone's SMS thread. But when
 *           a session does exist it has to be the session that
 *           asked, so a link pasted into a shared channel cannot
 *           be opened by a logged-in colleague as though it were
 *           theirs. A link opened with no session still works,
 *           because the SMS thread is the delivery channel and
 *           the phone opening it is not logged in.
 *           Only the assistant's export tool mints a token, and
 *           the free build does not carry it. Token mode and the
 *           nopriv registration exist only while that class does
 *           (TOKEN_MINTER); without it the stream registers
 *           logged-in only and a ?token= is ignored.
 *
 *   Nonce   No token. The 'tssg_export' nonce, checked with
 *           wp_verify_nonce() in the reading function (the wp.org
 *           scan does not count check_ajax_referer() with false
 *           as its third argument), plus a capability check:
 *           CAP_ADMIN for everything except two shapes. A person's
 *           own calendar as .ics is CAP_FIELD, since every staff
 *           member downloads their own schedule; the single-client
 *           vCard download is CAP_CORE (the button sits on the
 *           client view every role can open). A report's download
 *           takes the report's own tier, which its exporter answers
 *           (capabilityFor()) and then checks again with the app
 *           grant and the license as it runs the report. Fails
 *           closed: anything not exactly one of those shapes is
 *           admin-only.
 *
 * Every emitted cell passes CellSanitizer inside the writers, so
 * a client name starting with = can never execute as a formula
 * on the operator's machine. The .ics writer has no cells; its
 * values are escaped by IcsService.
 */
class ExportStreamHandler extends AbstractPublicAjaxHandler
{
    public const NONCE = 'tssg_export';

    private const TRANSIENT_PREFIX = 'tssg_export_';

    /**
     * The one class that mints a token. It lives in the AI tree,
     * which the free build strips, and the nopriv route exists
     * only for links it minted. class_exists() on the name returns
     * false in the free build without a fatal: the autoloader
     * simply finds no file for it.
     */
    private const TOKEN_MINTER = 'TSSG\\Works\\AI\\Tools\\ExportRecordsTool';

    /**
     * Seconds a link stays usable after it is first opened.
     *
     * Deleting outright on first read would be tidier, but these
     * links arrive by SMS and messaging clients fetch a URL to
     * build a preview, which would spend the token before the
     * recipient taps it. A short window survives that and still
     * closes the replay gap the full TTL would leave open.
     */
    private const REPLAY_GRACE = 120;

    private const PARAM_KEYS = [
        'dataset', 'format', 'scope', 'ids', 'filters', 'view_mode',
        'date_from', 'date_to',
        'xero_account_code', 'xero_tax_type', 'xero_date_format',
    ];

    private static function tokenModeAvailable(): bool
    {
        return class_exists(self::TOKEN_MINTER);
    }

    /** nopriv only while a token can be minted; see TOKEN_MINTER. */
    protected static function actions(): array
    {
        return self::tokenModeAvailable()
            ? ['tssg_export_stream' => 'handleStream']
            : [];
    }

    /**
     * Preflight is an admin screen's own call; never public. The
     * stream joins it when no token can be minted, so the free
     * build registers no nopriv export route at all.
     */
    protected static function adminOnlyActions(): array
    {
        $actions = ['tssg_export_preflight' => 'handlePreflight'];

        if (!self::tokenModeAvailable()) {
            $actions['tssg_export_stream'] = 'handleStream';
        }

        return $actions;
    }

    // -- Stream ---------------------------------------------------------------

    public static function handleStream(): void
    {
        try {
            $params   = self::resolveParams();
            $dataset  = (string) ($params['dataset'] ?? '');
            $exporter = self::exporter($dataset);

            if ($exporter === null) {
                throw new \InvalidArgumentException('Unknown export.');
            }

            // The calendar streams as .ics; every other dataset is a
            // spreadsheet unless the request says otherwise.
            (new $exporter())->stream(
                $dataset,
                (string) ($params['format'] ?? ($dataset === 'calendar' ? 'ics' : 'csv')),
                $params
            );
        } catch (Throwable $e) {
            Log::debug('[ExportStreamHandler] ' . get_class($e) . ': ' . $e->getMessage());

            if (!headers_sent()) {
                // An exporter that restates a check of its own says
                // which answer a failure is in the exception's code:
                // 403 for a person it refuses, 404 for a thing that
                // is not there. Anything else is a request it could
                // not make sense of.
                if ($e->getCode() === 403) {
                    wp_die(esc_html($e->getMessage()), 'Not allowed', ['response' => 403]);
                }
                if ($e->getCode() === 404) {
                    wp_die(esc_html($e->getMessage()), 'Not found', ['response' => 404]);
                }

                wp_die(
                    esc_html($e->getMessage()),
                    'Export failed',
                    ['response' => 400]
                );
            }
        }

        exit;
    }

    /**
     * Authorize and return the export params for this request:
     * the minted payload in token mode, the whitelisted query
     * args in nonce mode.
     */
    private static function resolveParams(): array
    {
        $token = sanitize_text_field(wp_unslash($_GET['token'] ?? ''));

        if ($token !== '' && self::tokenModeAvailable()) {
            $key     = self::TRANSIENT_PREFIX . $token;
            $payload = get_transient($key);

            if (!is_array($payload)) {
                wp_die(
                    'This download link has expired. Request a new export.',
                    'Link expired',
                    ['response' => 410]
                );
            }

            $owner   = (int) ($payload['user_id'] ?? 0);
            $current = get_current_user_id();

            if ($owner > 0 && $current > 0 && $current !== $owner) {
                wp_die(
                    'This download link belongs to someone else. Request your own export.',
                    'Not allowed',
                    ['response' => 403]
                );
            }

            $params = self::whitelist($payload);

            // The tier is re-read against the user the token was
            // minted for, not the session, because there usually
            // is no session. Mint already refused a shape the
            // owner could not perform; this catches a role change
            // inside the token's lifetime.
            if (!self::mayExport($params, (int) $owner)) {
                wp_die(
                    'You do not have permission to export this data.',
                    'Not allowed',
                    ['response' => 403]
                );
            }

            self::consume($key, $payload);

            return $params;
        }

        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), self::NONCE)) {
            wp_die('Invalid or expired export link.', 'Not allowed', ['response' => 403]);
        }

        // Nonce mode: the query args, unslashed and sanitized at the
        // read, then narrowed to the export keys.
        $params = self::whitelist(map_deep(wp_unslash($_GET), 'sanitize_text_field'));

        if (!self::mayExport($params, get_current_user_id())) {
            wp_die('You do not have permission to export this data.', 'Not allowed', ['response' => 403]);
        }

        return $params;
    }

    /**
     * Whether a person may make an export: its tier
     * (requiredCapability()) and the grant of the app its exporter
     * belongs to. The handler sits on the public base, where the
     * dispatch's own grant check never runs, so the grant is asked
     * here, at the mint, at the token's read and at the nonce's.
     * Every export but two is a Works Admin's, who holds every app;
     * the one it matters for is the single client's vCard, which a
     * Works User with Books and not the CRM downloaded for any client
     * id until pass 5.
     */
    private static function mayExport(array $params, int $userId): bool
    {
        if ($userId <= 0 || !user_can($userId, self::requiredCapability($params))) {
            return false;
        }

        $exporter = self::exporter((string) ($params['dataset'] ?? ''));

        return $exporter === null || Apps::holds($exporter, $userId);
    }

    /**
     * CAP_FIELD for a person's own calendar, CAP_CORE for the
     * single-client vCard; every other shape CAP_ADMIN, including
     * any other calendar scope or format. One rule beside those: an
     * exporter that declares capabilityFor(array $params) answers for
     * its own dataset, which is how a report's download follows the
     * report (ReportExportService). An exporter that declares none
     * keeps the admin tier.
     */
    private static function requiredCapability(array $params): string
    {
        $exporter = self::exporter((string) ($params['dataset'] ?? ''));

        if ($exporter !== null && method_exists($exporter, 'capabilityFor')) {
            return (string) $exporter::capabilityFor($params);
        }

        if (($params['dataset'] ?? '') === 'calendar') {
            return ($params['scope'] ?? '') === 'own' && ($params['format'] ?? '') === 'ics'
                ? Access::CAP_FIELD
                : Access::CAP_ADMIN;
        }

        $ids = array_filter(array_map('intval', explode(',', (string) ($params['ids'] ?? ''))));

        $singleVcard = ($params['dataset'] ?? '') === 'clients'
            && ($params['format'] ?? '') === 'vcf'
            && ($params['scope'] ?? '') === 'selected'
            && count($ids) === 1;

        return $singleVcard ? Access::CAP_CORE : Access::CAP_ADMIN;
    }

    /**
     * Narrow a token's remaining life on first use.
     *
     * The export regenerates on demand and streams in one
     * request, so nothing needs the payload again after this.
     */
    private static function consume(string $key, array $payload): void
    {
        if (!empty($payload['opened_at'])) {
            return;
        }

        $payload['opened_at'] = time();

        set_transient($key, $payload, self::REPLAY_GRACE);
    }

    /**
     * Narrow a source to the export keys. The source is already
     * unslashed and sanitized: the request args by the caller that
     * read them, a minted payload by its author.
     *
     * @return array<string, string|array<string, string>>
     */
    private static function whitelist(array $source): array
    {
        $params = [];

        foreach (self::PARAM_KEYS as $key) {
            if (!isset($source[$key])) {
                continue;
            }

            // The filters value is a JSON object, or already an
            // array on a minted payload; it is decoded and
            // sanitized value by value here. Everything else is
            // a scalar.
            $params[$key] = $key === 'filters'
                ? self::filterValues($source[$key])
                : sanitize_text_field((string) $source[$key]);
        }

        foreach (['date_from', 'date_to'] as $key) {
            if (isset($params[$key]) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $params[$key])) {
                unset($params[$key]);
            }
        }

        return $params;
    }

    /**
     * Decode and sanitize the filters value. Both export services
     * take the array as it is, so nothing re-encodes it.
     *
     * @return array<string, string>
     */
    private static function filterValues(mixed $raw): array
    {
        if (!is_array($raw)) {
            $raw = json_decode((string) $raw, true);
        }

        return is_array($raw) ? map_deep($raw, 'sanitize_text_field') : [];
    }

    // -- Preflight ----------------------------------------------------------

    public static function handlePreflight(): void
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), self::NONCE)) {
            wp_send_json_error(['message' => 'Invalid or expired nonce.'], 403);
        }

        if (!current_user_can(Access::CAP_ADMIN)) {
            wp_send_json_error(['message' => 'Not allowed.'], 403);
        }

        $params   = self::whitelist(map_deep(wp_unslash($_POST), 'sanitize_text_field'));
        $dataset  = (string) ($params['dataset'] ?? '');
        $exporter = self::exporter($dataset);

        if ($exporter === null || !method_exists($exporter, 'preflight')) {
            wp_send_json_error(['message' => 'Preflight does not apply to this export.'], 400);
        }

        try {
            $result = (new $exporter())->preflight($dataset, $params);
        } catch (Throwable $e) {
            Log::debug('[ExportStreamHandler] preflight: ' . $e->getMessage());
            wp_send_json_error(['message' => 'Preflight failed.'], 500);
        }

        wp_send_json_success($result);
    }

    // -- Exporters --------------------------------------------------------------

    /**
     * Core's datasets; each installed app's exportPresets() add
     * theirs. The address book's exporter is the paid edition's:
     * exporter() passes over a class this build does not carry. It
     * answers its own tier (capabilityFor()), one person's vCard for
     * a Works User and the book for a Works Admin.
     */
    private const EXPORTERS = [
        'calendar'     => CalendarExportService::class,
        'report'       => ReportExportService::class,
        'address_book' => AddressBookExport::class,
    ];

    /** The exporter class a dataset streams through, or null for a dataset nothing exports. */
    private static function exporter(string $dataset): ?string
    {
        static $exporters = null;

        $exporters ??= Apps::merged('exportPresets', self::EXPORTERS);
        $class = $exporters[$dataset] ?? null;

        return $class !== null && class_exists($class) ? $class : null;
    }

    // -- Token minting --------------------------------------------------------

    /**
     * Store a server-authored param payload; returns the URL, or
     * an empty string when the owner may not perform the export.
     *
     * The tier gate lives here rather than in the caller because
     * this class owns the capability map, and the caller is the
     * assistant, which decides what to mint from a conversation.
     * A caller that never checked cannot mint an export its user
     * could not have downloaded from the list screen.
     *
     * The owner is resolved here too, so the read-side owner check
     * has something to compare against on every minted link.
     * user_can() rather than Access::can(): a mint reached through
     * the inbound SMS channel runs on a webhook with no session.
     */
    public static function mintTokenUrl(array $params, int $ttlSeconds = 1800): string
    {
        $owner = (int) ($params['user_id'] ?? 0) ?: get_current_user_id();

        if ($owner <= 0) {
            return '';
        }

        if (!self::mayExport(self::whitelist($params), $owner)) {
            Log::debug('[ExportStreamHandler] mint refused for user ' . $owner);

            return '';
        }

        $params['user_id'] = $owner;

        $token = Crypt::urlToken();

        set_transient(self::TRANSIENT_PREFIX . $token, $params, $ttlSeconds);

        return admin_url('admin-ajax.php')
            . '?action=tssg_export_stream&token=' . rawurlencode($token);
    }
}
