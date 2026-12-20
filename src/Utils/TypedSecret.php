<?php
// src/Utils/TypedSecret.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * A secret as a page sends it: the bytes of what was typed, written
 * as hex.
 *
 * Every read of a request is a sanitized one (HandlesAjaxDispatch),
 * and a sanitizer rewrites text: it trims, folds whitespace and drops
 * what looks like a tag. A password has to reach its check exactly
 * as it was typed, so the page sends its bytes as hex digits
 * (TSSGAjax.hexOf()), which no sanitizer changes, and this turns
 * them back. The WordPress password Utils\Reauth asks for travels
 * this way, as a mailbox's password does.
 */
final class TypedSecret
{
    /** The longest secret taken, in bytes. */
    public const MAX_BYTES = 1024;

    /** What was typed, or null where the hex did not arrive whole. */
    public static function fromHex(string $hex, int $maxBytes = self::MAX_BYTES): ?string
    {
        $hex = strtolower($hex);

        if (preg_match('/^([0-9a-f]{2}){1,' . max(1, $maxBytes) . '}$/', $hex) !== 1) {
            return null;
        }

        return (string) hex2bin($hex);
    }
}
