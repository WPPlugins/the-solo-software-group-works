<?php
// src/Tax/Percent.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

/**
 * A percentage as the Taxes module holds it (modules/taxes.md 3): a
 * four-decimal string, '6.0000', never a float. Every sum and
 * comparison works in ten-thousandths as integers, the way Money
 * works in minor units, so a rate of two parts is exactly the sum of
 * them and 8.375 is charged as written. The two-decimal form is the
 * precision every document stored before per-line tax, which the
 * split's percentage test compares at.
 */
final class Percent
{
    private const SCALE = 10000;

    /** Up to three whole digits and four decimals, as a person types it. */
    private const PATTERN = '/^\d{1,3}(\.\d{1,4})?$/';

    /** '6', '6.5' or '06.5000' as '6.0000' and '6.5000'; null for anything that is not a percentage. */
    public static function normalise(mixed $value): ?string
    {
        $value = rtrim(trim((string) ($value ?? '')), '%');
        $value = trim($value);
        if ($value !== '' && $value[0] === '.') {
            $value = '0' . $value;
        }

        if (!preg_match(self::PATTERN, $value)) {
            return null;
        }

        return self::fromScaled(self::scaled($value));
    }

    /** @param list<string> $percents */
    public static function sum(array $percents): string
    {
        $total = 0;
        foreach ($percents as $percent) {
            $total += self::scaled((string) $percent);
        }

        return self::fromScaled($total);
    }

    public static function compare(string $a, string $b): int
    {
        return self::scaled($a) <=> self::scaled($b);
    }

    public static function isZero(string $percent): bool
    {
        return self::scaled($percent) === 0;
    }

    /** Rounded half away from zero to two decimals, '8.38' for 8.375: what a document stored before per-line tax. */
    public static function twoDecimals(string $percent): string
    {
        $hundredths = intdiv(self::scaled($percent) + 50, 100);

        return sprintf('%d.%02d', intdiv($hundredths, 100), $hundredths % 100);
    }

    /** True when the two read the same at two decimals, the split's percentage test (modules/taxes.md 5). */
    public static function sameAtTwoDecimals(string $a, string $b): bool
    {
        return self::twoDecimals($a) === self::twoDecimals($b);
    }

    /** '6%', '8.375%': the trailing zeros dropped, as a screen writes it. */
    public static function label(string $percent): string
    {
        return self::plain($percent) . '%';
    }

    /** '6', '8.375': the figure a form field starts on. */
    public static function plain(string $percent): string
    {
        $text = self::fromScaled(self::scaled($percent));
        $text = rtrim(rtrim($text, '0'), '.');

        return $text === '' ? '0' : $text;
    }

    /** A stored or typed percentage in ten-thousandths; anything unreadable is zero. */
    private static function scaled(string $percent): int
    {
        $percent = trim($percent);
        if (!preg_match('/^(\d+)(?:\.(\d+))?$/', $percent, $m)) {
            return 0;
        }

        $decimals = substr(str_pad($m[2] ?? '', 4, '0'), 0, 4);

        return (int) $m[1] * self::SCALE + (int) $decimals;
    }

    private static function fromScaled(int $scaled): string
    {
        return sprintf('%d.%04d', intdiv($scaled, self::SCALE), $scaled % self::SCALE);
    }
}
