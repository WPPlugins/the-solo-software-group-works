<?php
// src/Utils/Crypt.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * Encryption at rest for whitelisted secret settings.
 *
 * sodium_crypto_secretbox (present on the PHP 8.1 floor, no
 * dependency). The key derives from the WP salts, or from a
 * dedicated TSSG_WORKS_ENCRYPTION_KEY constant when the host
 * defines one, so the ciphertext is useless without wp-config.
 *
 * Ciphertext format is self-identifying and versioned:
 *   tssg_enc_v1:base64(nonce . box)
 *
 * decrypt() returns '' for anything it cannot open: wrong key
 * (host rotated salts), tampered data, or a value that was
 * never encrypted. Callers treat '' as "re-enter the secret";
 * nothing fatals. There is no legacy plaintext read path.
 *
 * This defeats database-only exposure (SQLi elsewhere, leaked
 * DB backups). It does not defeat an attacker who can read
 * wp-config.php; no plugin-level scheme can.
 */
final class Crypt
{
    private const PREFIX = 'tssg_enc_v1:';

    private static ?string $key = null;

    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box   = sodium_crypto_secretbox($plain, $nonce, self::key());

        return self::PREFIX . base64_encode($nonce . $box);
    }

    public static function decrypt(string $stored): string
    {
        if (!self::isEncrypted($stored)) {
            return '';
        }

        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);

        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return '';
        }

        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box   = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        $plain = sodium_crypto_secretbox_open($box, $nonce, self::key());

        return $plain === false ? '' : $plain;
    }

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    /**
     * 32-byte secretbox key. A dedicated constant wins when
     * defined; otherwise the auth salts feed the derivation.
     * Hashed either way so any input length yields a valid key.
     */
    private static function key(): string
    {
        if (self::$key !== null) {
            return self::$key;
        }

        $material = defined('TSSG_WORKS_ENCRYPTION_KEY')
            ? (string) TSSG_WORKS_ENCRYPTION_KEY
            : wp_salt('auth') . wp_salt('secure_auth');

        self::$key = sodium_crypto_generichash(
            $material,
            '',
            SODIUM_CRYPTO_SECRETBOX_KEYBYTES
        );

        return self::$key;
    }

    /**
     * Short random token for capability URLs (record links,
     * omni handoffs). 16 base62 chars. Regenerates on the
     * astronomically rare all-digit draw so a token can never
     * collide with the numeric /tssg/{entity}/{id} routes.
     */
    public static function urlToken(int $length = 16): string
    {
        // random_int() rather than wp_generate_password(), which
        // runs the random_password filter. Any other plugin can hook
        // that, and every public link in this system, invoice,
        // proposal, consent, file stream, rests on these tokens
        // being unguessable. Not something to leave filterable.
        $alphabet = 'abcdefghijklmnopqrstuvwxyz'
            . 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $max = strlen($alphabet) - 1;

        do {
            $token = '';

            for ($i = 0; $i < $length; $i++) {
                $token .= $alphabet[random_int(0, $max)];
            }
        } while (ctype_digit($token));

        return $token;
    }
}