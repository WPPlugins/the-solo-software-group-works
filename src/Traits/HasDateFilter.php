<?php
// src/Traits/HasDateFilter.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Traits;

defined('ABSPATH') || exit;

trait HasDateFilter
{
    /**
     * Get available date filters.
     * Returns array of filter names for created_at and updated_at.
     */
    public static function getDateFilters(): array
    {
        return ['created_at', 'updated_at'];
    }
    
    /**
     * Get date range filter options.
     * These are human-readable options for dropdowns.
     */
    public static function getDateRangeOptions(): array
    {
        return [
            'last_24h' => 'Last 24 Hours',
            'last_7d' => 'Last 7 Days',
            'last_30d' => 'Last 30 Days',
            'last_90d' => 'Last 90 Days',
            'last_year' => 'Last Year',
            'this_month' => 'This Month',
            'last_month' => 'Last Month',
            'this_year' => 'This Year',
        ];
    }
    
    /**
     * Convert date range string to actual datetime.
     * Returns [start_date, end_date] or null if invalid.
     *
     * Every bound is on the site's clock, the clock created_at and
     * updated_at are written on: worked out in UTC, "last 24 hours"
     * ran short or long by the site's offset, and "this month"
     * turned over hours before or after the site's own midnight.
     *
     * @param string $range Range key (e.g., 'last_7d')
     * @return array|null [start, end] datetime strings
     */
    public static function getDateRangeValues(string $range): ?array
    {
        $now   = current_datetime();
        $stamp = 'Y-m-d H:i:s';
        $since = static fn(string $ago): array => [$now->modify($ago)->format($stamp), $now->format($stamp)];
        $last  = $now->modify('first day of last month');

        return match($range) {
            'last_24h'   => $since('-24 hours'),
            'last_7d'    => $since('-7 days'),
            'last_30d'   => $since('-30 days'),
            'last_90d'   => $since('-90 days'),
            'last_year'  => $since('-1 year'),
            'this_month' => [$now->format('Y-m-01 00:00:00'), $now->format('Y-m-t 23:59:59')],
            'last_month' => [$last->format('Y-m-01 00:00:00'), $last->format('Y-m-t 23:59:59')],
            'this_year'  => [$now->format('Y-01-01 00:00:00'), $now->format('Y-12-31 23:59:59')],
            default      => null
        };
    }
}
