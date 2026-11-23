<?php
// src/Expenses/RecurringSchedule.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Expenses;

defined('ABSPATH') || exit;

/**
 * The cadence a repeating expense or bill runs on (modules/expenses.md
 * 5, Recurring): the six frequencies the CRM's invoices use, in their
 * words, and the date arithmetic Invoice::computeNextGenerationDate()
 * does, with a month step that keeps the anchor day and lands on the
 * last day of a shorter month. Free: the models read it for their
 * frequency rule and the Repeat filter; the generation itself is
 * RecurringDocuments', paid.
 */
final class RecurringSchedule
{
    public const WEEKLY    = 'weekly';
    public const BIWEEKLY  = 'biweekly';
    public const MONTHLY   = 'monthly';
    public const QUARTERLY = 'quarterly';
    public const ANNUALLY  = 'annually';
    public const CUSTOM    = 'custom';

    public const FREQUENCIES = [
        self::WEEKLY    => 'Weekly',
        self::BIWEEKLY  => 'Every two weeks',
        self::MONTHLY   => 'Monthly',
        self::QUARTERLY => 'Quarterly',
        self::ANNUALLY  => 'Yearly',
        self::CUSTOM    => 'Every so many days',
    ];

    /** The filter's one chip (modules/expenses.md 4). */
    public const FILTER_OPTIONS = ['1' => 'Repeating'];

    /** The date one cycle after $from, null for a frequency the schedule does not know or custom days of none. */
    public static function next(string $from, string $frequency, int $customDays = 0): ?string
    {
        return self::shift($from, $frequency, $customDays, 1);
    }

    /** The date one cycle before $from, the undo of a skip. */
    public static function previous(string $from, string $frequency, int $customDays = 0): ?string
    {
        return self::shift($from, $frequency, $customDays, -1);
    }

    /** The first cycle date from $anchor that is not before $today, the anchor itself when it qualifies. */
    public static function firstOnOrAfter(string $anchor, string $today, string $frequency, int $customDays = 0): ?string
    {
        $date = $anchor;

        for ($i = 0; $i < 1000 && $date < $today; $i++) {
            $date = self::next($date, $frequency, $customDays);
            if ($date === null) {
                return null;
            }
        }

        return $date >= $today ? $date : null;
    }

    /** "monthly", "every 45 days": the cadence as a hint reads it. */
    public static function phrase(string $frequency, int $customDays = 0): string
    {
        return match ($frequency) {
            self::WEEKLY    => 'weekly',
            self::BIWEEKLY  => 'every two weeks',
            self::MONTHLY   => 'monthly',
            self::QUARTERLY => 'quarterly',
            self::ANNUALLY  => 'yearly',
            self::CUSTOM    => 'every ' . max(1, $customDays) . ' days',
            default         => '',
        };
    }

    private static function shift(string $from, string $frequency, int $customDays, int $direction): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $from, new \DateTimeZone('UTC'));

        if ($date === false || $date->format('Y-m-d') !== $from) {
            return null;
        }

        return match ($frequency) {
            self::WEEKLY    => $date->modify(($direction * 7) . ' days')->format('Y-m-d'),
            self::BIWEEKLY  => $date->modify(($direction * 14) . ' days')->format('Y-m-d'),
            self::CUSTOM    => $customDays > 0 ? $date->modify(($direction * $customDays) . ' days')->format('Y-m-d') : null,
            self::MONTHLY   => self::shiftMonths($date, $direction),
            self::QUARTERLY => self::shiftMonths($date, $direction * 3),
            self::ANNUALLY  => self::shiftMonths($date, $direction * 12),
            default         => null,
        };
    }

    /** The anchor day kept, or the last day of a shorter month (the 31st steps to the 28th and back to the 31st). */
    private static function shiftMonths(\DateTimeImmutable $from, int $months): string
    {
        $anchorDay = (int) $from->format('j');
        $total     = (int) $from->format('Y') * 12 + ((int) $from->format('n') - 1) + $months;
        $year      = intdiv($total, 12);
        $month     = ($total % 12) + 1;
        $lastDay   = (int) (new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('t');

        return sprintf('%04d-%02d-%02d', $year, $month, min($anchorDay, $lastDay));
    }
}
