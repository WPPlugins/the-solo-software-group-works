<?php
// src/Sending/SendTokens.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Sending;

defined('ABSPATH') || exit;

/**
 * The confirm's token (decision 109): the people a send goes to, each
 * with the channels the confirm left them, fixed on the server when
 * the confirm is answered. Send names the token and never posts a
 * list, so a list picked by a filter goes to the names and counts
 * that were shown, and a person cannot add anyone by hand.
 *
 * A transient keyed by the person and a random word, for half an
 * hour: a token is no use to anyone else, and a confirm left open
 * past that is answered again.
 */
final class SendTokens
{
    public const TTL = 1800;

    /**
     * The tokens this request made, changed or spent, read back from
     * here without a round trip (and by the smoke, whose transients
     * are write-only).
     *
     * @var array<string, array|false>
     */
    private static array $seen = [];

    public static function put(int $userId, array $state): string
    {
        $token = strtolower(wp_generate_password(24, false));

        self::update($userId, $token, $state);

        return $token;
    }

    /** The token's state, or null where it is unknown, spent or someone else's. */
    public static function get(int $userId, string $token): ?array
    {
        if ($userId <= 0 || preg_match('/^[a-z0-9]{24}$/', $token) !== 1) {
            return null;
        }

        $key   = self::key($userId, $token);
        $state = self::$seen[$key] ?? get_transient($key);

        return is_array($state) ? $state : null;
    }

    public static function update(int $userId, string $token, array $state): void
    {
        $key = self::key($userId, $token);

        self::$seen[$key] = $state;
        set_transient($key, $state, self::TTL);
    }

    public static function drop(int $userId, string $token): void
    {
        $key = self::key($userId, $token);

        self::$seen[$key] = false;
        delete_transient($key);
    }

    private static function key(int $userId, string $token): string
    {
        return 'tssg_works_send_' . $userId . '_' . $token;
    }
}
