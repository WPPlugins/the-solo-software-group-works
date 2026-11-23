<?php
// src/Controllers/Admin/Expenses/TripEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Expenses;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Billing\BooksBillables;
use TSSG\Works\Af\Expenses\MileageService;
use TSSG\Works\Af\Expenses\PartyJobs;
use TSSG\Works\Af\Expenses\RowData;
use TSSG\Works\Af\Handlers\DocumentPanelHandler;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\ExpenseActivityLog;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\Party;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The trip editor (modules/expenses.md 4), at the field tier so a
 * Servicer logs their own: the fields autosave through core's
 * ModelSaveHandler against MileageTrip::editableFields(), and the
 * trip posts through the model's own hook once it has miles. A no-id
 * visit through the signed Add New link creates a draft dated today
 * with the person as the driver and their last vehicle; the rate in
 * force on the date reads under Total miles through
 * tssg_af_mileage_rate, with the miles and the amount once there are
 * miles, and Round trip doubles the figure in Total miles once. A trip opens only for
 * a person who may act on the row (RowScoped): the core tier on every
 * trip, the field tier on the trips it drove.
 */
class TripEditController extends AbstractEditController
{
    protected function modelClass(): string
    {
        return MileageTrip::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.expenses.trip-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit trip';
    }

    protected function menuTitle(): string
    {
        return 'New trip';
    }

    protected function menuSlug(): string
    {
        return 'tssg-trip-edit';
    }

    protected function listMenuSlug(): ?string
    {
        return 'tssg-expenses-list';
    }

    protected function resolveBackUrl(AbstractModel $model): ?string
    {
        return admin_url('admin.php?page=tssg-expenses-list&tab=mileage');
    }

    /**
     * What a job's page or a team member's dashboard may carry into a
     * new trip: the client, the job and the driver, for the core tier.
     * A Servicer's new trip takes none of them from the address, since
     * the driver is the person and the client the office's to set
     * (MileageTrip::validateField()); a link carrying a client once
     * drew that client's name and jobs to a Servicer who does not
     * serve them (pass 5 of the security review).
     */
    protected function prefillParams(): array
    {
        return Access::isCrmUser(get_current_user_id()) ? ['client_ref', 'job_ref', 'driver_user_id'] : [];
    }

    /** A trip opens only for a person who may act on its row (modules/expenses.md 11). */
    protected function loadModel(int $id): ?AbstractModel
    {
        $trip = parent::loadModel($id);

        if ($trip instanceof MileageTrip && !Access::canActOn($trip, 'view')) {
            wp_die('This trip is another team member\'s.', 'Access denied', ['response' => 403]);
        }

        return $trip;
    }

    // -- The new trip

    /** Today, or the first open day when today is locked; the person as the driver; their last vehicle. */
    protected function afterPrefill(AbstractModel $model): void
    {
        $periods = new PeriodService();
        $today   = current_time('Y-m-d');
        $first   = $periods->firstOpenDay();
        $start   = $periods->booksStartDate();
        if ($start !== null && $start > $first) {
            $first = $start;
        }

        $driver = (int) ($model->driver_user_id ?? 0);
        if ($driver <= 0 || !Access::isCrmUser(get_current_user_id())) {
            $driver = get_current_user_id();
        }

        $model->trip_date      = max($today, $first);
        $model->driver_user_id = $driver;
        $model->vehicle        = trim((string) UserSettings::get(MileageService::LAST_VEHICLE, ''));
        $model->created_by     = get_current_user_id();
    }

    // -- The page

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var MileageTrip $model */
        $periods = new PeriodService();
        $lock    = $periods->lockDate();
        $start   = $periods->booksStartDate();
        $latest  = $periods->latestEntryDate();
        $first   = $periods->firstOpenDay();
        if ($start !== null && $start > $first) {
            $first = $start;
        }

        $client = (int) ($model->client_ref ?? 0);
        $job    = (int) ($model->job_ref ?? 0);
        $driver = (int) ($model->driver_user_id ?? 0);

        return [
            'isDraft'         => $model->isDraft(),
            'hasDetails'      => $model->isDraft() && $this->hasDetails($model),
            'isLocked'        => $model->lockRefusal() !== null,
            'lockNote'        => $model->lockRefusal() ?? '',
            'today'           => current_time('Y-m-d'),
            'firstOpenDay'    => $first,
            'latestDate'      => $latest,
            'booksStart'      => $start ?? '',
            'booksStartLabel' => $start === null ? '' : FormatUtils::date($start),
            'latestLabel'     => FormatUtils::date($latest),
            'lockDateLabel'   => $lock === null ? '' : FormatUtils::date($lock),
            'rateLabel'       => $this->rateLabel($model),
            'eachWay'         => $this->eachWay($model),
            'driverOptions'   => UserSettings::fieldUserOptions($driver),
            'canPickDriver'   => Access::isCrmUser(get_current_user_id()),
            'clientOptions'   => $this->clientOptions($client),
            'jobOptions'      => $this->jobOptions($client),
            'hasParty'        => $client > 0 || $job > 0,
            'isBilled'        => $model->isBilled(),
            'billedNote'      => $model->isBilled() ? BooksBillables::lockNote((int) $model->billed_line_ref) : '',
            'postingAction'   => DocumentPanelHandler::TRIP_POSTING,
            'related'         => $this->related($client, $job, (int) ($model->billed_line_ref ?? 0)),
            'activity'        => ExpenseActivityLog::forModel(MileageTrip::class, (int) $model->id),
        ];
    }

    /** "42.0 miles at 76.0¢ a mile on Nov 7, 2026: $31.92", the rate alone before there are miles, or the sentence that says no rate is set for the year. */
    private function rateLabel(MileageTrip $model): string
    {
        $date = (string) ($model->trip_date ?? '');
        if ($date === '') {
            return '';
        }

        try {
            $rate = (new MileageService())->rateFor($date);
        } catch (LedgerException $e) {
            return $e->getMessage();
        }

        $label = $rate->centsLabel() . ' on ' . FormatUtils::date($date);
        if (!$model->hasMiles()) {
            return $label;
        }

        $currency = AfSettings::currency();
        $amount   = Money::fromDecimal($model->miles(), $currency)->times($rate->dollarsFactor());

        return $model->miles() . ' miles at ' . $label . ': ' . FormatUtils::currency($amount->toDecimal(), $currency);
    }

    /** "21.0 each way" on a round trip with miles, else ''. */
    private function eachWay(MileageTrip $model): string
    {
        if (empty($model->round_trip) || !$model->hasMiles()) {
            return '';
        }

        $half = Money::fromDecimal($model->miles(), 'USD')->allocate([1, 1])[0];

        return rtrim(rtrim($half->toDecimal(), '0'), '.') . (str_contains($half->toDecimal(), '.') && !str_ends_with(rtrim($half->toDecimal(), '0'), '.') ? '' : '.0') . ' each way';
    }

    /** True when a draft carries anything beyond its defaults, which is when leaving it unlogged loses work. */
    private function hasDetails(MileageTrip $model): bool
    {
        foreach (['purpose', 'from_place', 'to_place'] as $field) {
            if (trim((string) ($model->{$field} ?? '')) !== '') {
                return true;
            }
        }

        return !empty($model->client_ref) || !empty($model->job_ref) || !empty($model->billable) || !empty($model->round_trip);
    }

    /** @return array<int, string> the chosen client as the select's one option */
    private function clientOptions(int $clientRef): array
    {
        if ($clientRef <= 0) {
            return [];
        }

        $party    = Apps::provider(Party::class);
        $snapshot = $party instanceof Party ? $party->find($clientRef) : null;

        return $snapshot !== null ? [$clientRef => $snapshot->displayName] : [];
    }

    /** @return array<int, string> the client's live jobs */
    private function jobOptions(int $clientRef): array
    {
        $options = [];
        foreach ((new PartyJobs())->optionsFor($clientRef) as $option) {
            $options[(int) $option['value']] = (string) $option['label'];
        }

        return $options;
    }

    /** @return array{client: string, clientUrl: string, job: string} */
    private function related(int $clientRef, int $jobRef, int $billedLineRef = 0): array
    {
        $party    = Apps::provider(Party::class);
        $snapshot = $party instanceof Party && $clientRef > 0 ? $party->find($clientRef) : null;

        return [
            'client'     => $snapshot !== null ? $snapshot->displayName : '',
            'clientUrl'  => $snapshot !== null && $party instanceof Party ? $party->adminUrl($clientRef) : '',
            'job'        => RowData::jobLabel($clientRef, $jobRef),
            'invoice'    => $billedLineRef > 0 ? (BooksBillables::reference($billedLineRef) ?: 'An invoice') : '',
            'invoiceUrl' => $billedLineRef > 0 ? BooksBillables::invoiceUrl($billedLineRef) : '',
        ];
    }
}
