<?php
// src/Handlers/AbstractPublicAjaxHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Controllers\Public\AbstractPublicController;

/**
 * Public-facing AJAX base. Registers BOTH wp_ajax_<key> and
 * wp_ajax_nopriv_<key> for every public action, so
 *
 *   grep -rn "extends AbstractPublicAjaxHandler" src/
 *
 * lists the whole public AJAX surface. Sibling of
 * AbstractAjaxHandler, never a parent or child of it, so the
 * public-vs-admin boundary stays readable by parent name.
 *
 * Registration and the request-input helpers are all this owns.
 * Authentication belongs to the subclass, because the endpoints
 * behind client-facing pages do not share one scheme: most
 * authenticate with a record's public_token through
 * VerifiesPublicToken, some accept either a token or an admin
 * nonce with a capability behind it, and their nonce actions and
 * capabilities differ.
 *
 * What every call does share is the page nonce. The public page
 * config carries it (PublicAssets::flushConfig()) and the admin
 * transport sends it too (GlobalAssets::nonceMap()), so a handler
 * that serves clients and operators alike sees it either way.
 * Handler code reads request input only through the helpers
 * below, each of which verifies that nonce before it reads, the
 * way the admin trait's helpers do; a stale one is answered with
 * the page's reload message. The record token stays the
 * credential; the nonce adds freshness, the pairing the public
 * forms already use.
 *
 * A handler needing a companion action that must stay logged-in
 * only, such as a preflight, declares it in adminOnlyActions() so
 * it registers without a nopriv pair.
 */
abstract class AbstractPublicAjaxHandler
{
    /**
     * Nonce action every public AJAX call carries as _tssg_nonce.
     */
    public const NONCE_ACTION = 'tssg_public_ajax';

    /**
     * Public actions, mapping each wp_ajax key to the method that
     * serves it. Every entry gets both hooks.
     *
     * @return array<string, string>
     */
    abstract protected static function actions(): array;

    /**
     * Companion actions on the same handler that must not answer
     * logged out.
     *
     * @return array<string, string>
     */
    protected static function adminOnlyActions(): array
    {
        return [];
    }

    /**
     * Whether the signed-in person may enter the app this handler
     * belongs to, for the staff half of a handler that takes "a
     * record's token, or a nonce and a tier". The admin dispatch asks
     * a handler's app for every action it routes
     * (HandlesAjaxDispatch::doDispatch()); these actions never pass
     * through it, so a staff path that checked its nonce and its tier
     * and stopped there answered a person who holds another app. Core's
     * own public handlers have no owner and pass.
     */
    protected static function staffHoldsApp(): bool
    {
        return Apps::holds(static::class);
    }

    /**
     * Every wp_ajax action this handler registers, the admin-only
     * companions included; GlobalAssets mints nonces for these.
     *
     * @return string[]
     */
    public static function registeredActions(): array
    {
        return array_keys(static::actions() + static::adminOnlyActions());
    }

    public static function register(): void
    {
        foreach (static::actions() as $wpAction => $method) {
            add_action('wp_ajax_' . $wpAction, [static::class, $method]);
            add_action('wp_ajax_nopriv_' . $wpAction, [static::class, $method]);
        }

        foreach (static::adminOnlyActions() as $wpAction => $method) {
            add_action('wp_ajax_' . $wpAction, [static::class, $method]);
        }
    }

    // Request input
    //
    // Every helper opens with the page-nonce check, written as an
    // if in the helper itself, and then makes one sanitized read.
    // Public handlers answer directly rather than through the JSON
    // dispatch envelope, so a failed check sends and exits.

    protected static function optionalInt(string $key, int $default = 0): int
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_tssg_nonce'] ?? '')), self::NONCE_ACTION)) {
            wp_send_json_error(['message' => AbstractPublicController::EXPIRED_MESSAGE], 403);
        }

        $val = isset($_POST[$key]) ? sanitize_text_field(wp_unslash((string) $_POST[$key])) : null;
        return ($val === null || $val === '') ? $default : (int) $val;
    }

    protected static function optionalString(string $key, string $default = ''): string
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_tssg_nonce'] ?? '')), self::NONCE_ACTION)) {
            wp_send_json_error(['message' => AbstractPublicController::EXPIRED_MESSAGE], 403);
        }

        return isset($_POST[$key]) ? sanitize_text_field(wp_unslash((string) $_POST[$key])) : $default;
    }

    protected static function optionalTextarea(string $key, string $default = ''): string
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_tssg_nonce'] ?? '')), self::NONCE_ACTION)) {
            wp_send_json_error(['message' => AbstractPublicController::EXPIRED_MESSAGE], 403);
        }

        return isset($_POST[$key]) ? sanitize_textarea_field(wp_unslash((string) $_POST[$key])) : $default;
    }

    /** A slug-shaped value: lowercase letters, digits, underscore and hyphen. */
    protected static function optionalKey(string $key, string $default = ''): string
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_tssg_nonce'] ?? '')), self::NONCE_ACTION)) {
            wp_send_json_error(['message' => AbstractPublicController::EXPIRED_MESSAGE], 403);
        }

        return isset($_POST[$key]) ? sanitize_key($_POST[$key]) : $default;
    }

    /**
     * A checkbox or flag. Absent means $default; a posted value is
     * read the way filter_var() reads booleans ('1', 'true', 'on'
     * and 'yes' are true).
     */
    protected static function optionalBool(string $key, bool $default = false): bool
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_tssg_nonce'] ?? '')), self::NONCE_ACTION)) {
            wp_send_json_error(['message' => AbstractPublicController::EXPIRED_MESSAGE], 403);
        }

        return isset($_POST[$key])
            ? (bool) filter_var(wp_unslash($_POST[$key]), FILTER_VALIDATE_BOOLEAN)
            : $default;
    }

    /**
     * The upload posted under $key, read member by member: the name
     * sanitized, the browser's type reduced to a mime string, the
     * numbers cast. tmp_name is the path PHP wrote the upload to,
     * and is_uploaded_file() confirms that is what it is. Null when
     * no complete upload was posted; the handler words the refusal.
     *
     * @return array{name: string, type: string, tmp_name: string, error: int, size: int}|null
     */
    protected static function optionalUpload(string $key): ?array
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_tssg_nonce'] ?? '')), self::NONCE_ACTION)) {
            wp_send_json_error(['message' => AbstractPublicController::EXPIRED_MESSAGE], 403);
        }

        if (!isset(
            $_FILES[$key]['name'],
            $_FILES[$key]['type'],
            $_FILES[$key]['tmp_name'],
            $_FILES[$key]['error'],
            $_FILES[$key]['size']
        )) {
            return null;
        }

        $file = [
            'name'     => sanitize_file_name(wp_unslash($_FILES[$key]['name'])),
            'type'     => sanitize_mime_type(wp_unslash($_FILES[$key]['type'])),
            'tmp_name' => (string) $_FILES[$key]['tmp_name'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a server-written path, confirmed by is_uploaded_file() below
            'error'    => (int) $_FILES[$key]['error'],
            'size'     => (int) $_FILES[$key]['size'],
        ];

        if ($file['error'] === UPLOAD_ERR_OK && !is_uploaded_file($file['tmp_name'])) {
            return null;
        }

        return $file;
    }
}
