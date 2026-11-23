<?php
// src/Components/MyTripsPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Af\Repository\MileageTripRepository;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Utils\FormatUtils;

/**
 * The My trips panel on a Servicer's dashboard (modules/expenses.md
 * 10, round C): the ten latest trips they drove, each with its date,
 * purpose, miles and amount and its editor a tap away, and Log a trip
 * through the signed Add New link. Drawn by partials.dashboard-my-trips
 * through AfApp::dashboardPanels(); a person at the core tier has the
 * Mileage tab, so the panel stands down for them.
 */
class MyTripsPanel extends Component
{
    public const SHOWN = 10;

    public bool $canShow;
    /** @var list<array{date: string, purpose: string, miles: string, amount: string, url: string}> */
    public array $rows = [];
    public string $newTripUrl;

    public function __construct()
    {
        $userId = get_current_user_id();

        $this->newTripUrl = AbstractEditController::newRecordUrl('tssg-trip-edit');
        $this->canShow    = $userId > 0 && Access::can(Access::CAP_FIELD) && !Access::isCrmUser($userId);

        if (!$this->canShow) {
            return;
        }

        foreach ((new MileageTripRepository())->findByDriver($userId, self::SHOWN) as $trip) {
            if (!$trip instanceof MileageTrip) {
                continue;
            }

            $this->rows[] = [
                'date'    => FormatUtils::date((string) $trip->trip_date),
                'purpose' => trim((string) ($trip->purpose ?? '')),
                'miles'   => self::milesLabel($trip->miles()),
                'amount'  => FormatUtils::currency($trip->amount()->toDecimal(), $trip->currency()),
                'url'     => admin_url('admin.php?page=tssg-trip-edit&id=' . (int) $trip->id),
            ];
        }
    }

    /** '42.0' reads 42 mi, '12.5' reads 12.5 mi. */
    private static function milesLabel(string $miles): string
    {
        $miles = trim($miles) === '' ? '0' : trim($miles);
        $parts = explode('.', $miles, 2);
        $frac  = isset($parts[1]) ? rtrim($parts[1], '0') : '';

        return number_format((float) $parts[0], 0) . ($frac === '' ? '' : '.' . $frac) . ' mi';
    }

    public function render(): string
    {
        return 'admin.components.my-trips-panel';
    }
}
