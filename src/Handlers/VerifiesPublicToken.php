<?php
// src/Handlers/VerifiesPublicToken.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

/**
 * Public-token authentication for handlers a client reaches while
 * logged out.
 *
 * Invoices, proposals and credit notes each carry a public_token
 * that is the credential on their client-facing pages. Two of the
 * handlers accept either that token or an admin nonce, and the
 * nonce action and capability differ per handler, so authentication
 * is theirs; the half they do share is here. The token is read
 * through the AbstractPublicAjaxHandler helpers, so the page nonce
 * is verified before it, the way every other request value is read.
 *
 * The comparison is constant time. A token is a bearer credential,
 * so a plain !== leaks its prefix through response timing.
 *
 * requireTokenMatch sends a JSON error and exits on failure, which
 * is the contract these handlers already follow.
 */
trait VerifiesPublicToken
{
    /** Provided by AbstractPublicAjaxHandler, which every user of this trait extends. */
    abstract protected static function optionalString(string $key, string $default = ''): string;

    /**
     * Token from the request, empty when absent.
     */
    protected static function publicToken(string $key = 'public_token'): string
    {
        return static::optionalString($key);
    }

    /**
     * Whether this is a token-authenticated call from a client-facing
     * page rather than a nonce-authenticated call from the admin.
     */
    protected static function isPublicRequest(string $key = 'public_token'): bool
    {
        return self::publicToken($key) !== '';
    }

    /**
     * Verify a record's public token and hand the record back.
     *
     * A missing record, a record with no token, and a token mismatch
     * all answer with the same message on purpose: distinguishing
     * them turns the endpoint into an id oracle.
     *
     * @template T of object
     * @param  T|null $record
     * @return T
     */
    protected static function requireTokenMatch(
        ?object $record,
        string  $token,
        string  $message = 'Not found.'
    ): object {
        $expected = (string) ($record->public_token ?? '');

        if (!$record || $expected === '' || !hash_equals($expected, $token)) {
            wp_send_json_error(['message' => $message]);
        }

        return $record;
    }
}
