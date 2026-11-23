<?php
// src/Model/Traits/ReadsMoney.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * The one place a Books model turns a stored amount into Money: a
 * DECIMAL column arrives as a decimal string, and a figure a sanitizer
 * typed is the string Money wrote or the number it rounds the same
 * way, so the string is the only form parsed (CLAUDE.md, Money). A
 * blank is zero. Templates never parse; they read the accessor.
 */
trait ReadsMoney
{
    protected static function moneyOf(mixed $value, string $currency): Money
    {
        $value = trim((string) ($value ?? ''));

        return Money::fromDecimal($value === '' ? '0' : $value, $currency);
    }
}
