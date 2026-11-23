<?php
// src/Components/TripRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Expenses\RowData;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Utils\FormatUtils;

/**
 * One row of the Mileage tab (modules/expenses.md 4): the date, the
 * purpose, from and to, the miles, the amount at the frozen rate, the
 * job through the Party contract and the driver.
 */
class TripRow extends Component
{
    public MileageTrip $trip;

    /** @var list<string> the column keys, in the table's order */
    public array $keys;

    public string $url;
    public string $date;
    public string $purpose;
    public string $route;
    public string $miles;
    public string $amount;
    public string $job;
    public string $driver;
    public bool $canDelete;

    /**
     * @param list<array<string, mixed>|string> $columns the tab's column configs, or their keys
     */
    public function __construct(MileageTrip $trip, array $columns = [])
    {
        $from = trim((string) ($trip->from_place ?? ''));
        $to   = trim((string) ($trip->to_place ?? ''));

        $this->trip      = $trip;
        $this->keys      = self::keysOf($columns);
        $this->url       = admin_url('admin.php?page=tssg-trip-edit&id=' . (int) $trip->id);
        $this->date      = FormatUtils::date((string) $trip->trip_date);
        $this->purpose   = trim((string) ($trip->purpose ?? ''));
        $this->route     = $from !== '' && $to !== '' ? $from . ' to ' . $to : ($from . $to);
        $this->miles     = self::milesLabel($trip->miles());
        $this->amount    = FormatUtils::currency($trip->amount()->toDecimal(), $trip->currency());
        $this->job       = RowData::jobLabel((int) ($trip->client_ref ?? 0), (int) ($trip->job_ref ?? 0));
        $this->driver    = RowData::userName((int) ($trip->driver_user_id ?? 0));
        $this->canDelete = Access::can(Access::deleteCapabilityForModel(MileageTrip::class)) && Access::canActOn($trip, 'manage');
    }

    /** '42.0' reads 42, '12.5' reads 12.5: the miles with a decimal only when it carries one. */
    private static function milesLabel(string $miles): string
    {
        $miles = rtrim(rtrim($miles, '0'), '.');

        return $miles === '' ? '0' : $miles;
    }

    /** @return list<string> */
    private static function keysOf(array $columns): array
    {
        $keys = [];
        foreach ($columns as $column) {
            $key = is_array($column) ? (string) ($column['key'] ?? '') : (string) $column;
            if ($key !== '') {
                $keys[] = $key;
            }
        }

        return $keys === [] ? ['trip_date', 'purpose', 'route', 'miles', 'amount', 'job', 'driver'] : $keys;
    }

    public function render(): string
    {
        return 'admin.components.trip-row';
    }
}
