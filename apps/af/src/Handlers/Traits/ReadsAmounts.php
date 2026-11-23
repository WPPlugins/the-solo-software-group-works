<?php
// src/Handlers/Traits/ReadsAmounts.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers\Traits;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the
// message names the field the figure came from and is thrown to the
// dispatch envelope, which answers it as JSON; it is never written into
// HTML.

use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Utils\Money;

/**
 * A posted amount as Money. The modals send a decimal string as
 * input-format.js leaves it, digits with up to two decimals; grouping
 * characters and blanks are dropped, anything else is refused, and no
 * float is made on the way (CLAUDE.md, Money). The service decides
 * whether zero or a negative figure is allowed.
 */
trait ReadsAmounts
{
    /** A decimal amount as the modals send it: digits and up to two decimals. */
    private const AMOUNT_PATTERN = '/^-?\d{1,12}(\.\d{1,2})?$/';

    protected static function requireAmount(string $key, string $currency): Money
    {
        return self::amountFrom(static::requireString($key), $key, $currency);
    }

    /** The amount under a key of a decoded payload, for an allocation set. */
    protected static function amountFrom(mixed $value, string $key, string $currency): Money
    {
        $value = str_replace([',', ' ', '$'], '', trim((string) ($value ?? '')));

        if ($value === '' || !preg_match(self::AMOUNT_PATTERN, $value)) {
            throw new AjaxException('Enter ' . str_replace('_', ' ', $key) . ' as a number with up to two decimals.');
        }

        return Money::fromDecimal($value, $currency);
    }
}
