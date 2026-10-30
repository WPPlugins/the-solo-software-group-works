<?php
// src/Model/Traits/HasDateFilter.php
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
     * @param string $range Range key (e.g., 'last_7d')
     * @return array|null [start, end] datetime strings
     */
    public static function getDateRangeValues(string $range): ?array
    {
        $now = current_time('mysql');
        
        return match($range) {
            'last_24h' => [
                gmdate('Y-m-d H:i:s', strtotime('-24 hours')),
                $now
            ],
            'last_7d' => [
                gmdate('Y-m-d H:i:s', strtotime('-7 days')),
                $now
            ],
            'last_30d' => [
                gmdate('Y-m-d H:i:s', strtotime('-30 days')),
                $now
            ],
            'last_90d' => [
                gmdate('Y-m-d H:i:s', strtotime('-90 days')),
                $now
            ],
            'last_year' => [
                gmdate('Y-m-d H:i:s', strtotime('-1 year')),
                $now
            ],
            'this_month' => [
                gmdate('Y-m-01 00:00:00'),
                gmdate('Y-m-t 23:59:59')
            ],
            'last_month' => [
                gmdate('Y-m-01 00:00:00', strtotime('first day of last month')),
                gmdate('Y-m-t 23:59:59', strtotime('last day of last month'))
            ],
            'this_year' => [
                gmdate('Y-01-01 00:00:00'),
                gmdate('Y-12-31 23:59:59')
            ],
            default => null
        };
    }
}