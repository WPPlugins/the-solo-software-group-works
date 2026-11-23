<?php
// src/Controllers/Admin/Taxes/TaxRateEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Taxes;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\TaxActivityLog;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Model\TaxRate;
use TSSG\Works\Af\Model\TaxRateComponent;
use TSSG\Works\Af\Repository\TaxAgencyRepository;
use TSSG\Works\Af\Tax\Percent;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\FormatUtils;

/**
 * The rate page (modules/taxes.md 4). A Works Admin edits it, since a
 * rate decides what every new invoice charges; a Works Manager, who
 * opens Taxes and its Rates tab, opens the page read-only (the
 * layout's locked state over the fields, the activity in the sidebar),
 * the account page's mould. The name autosaves through core's
 * ModelSaveHandler; everything else is an action of TaxRateHandler:
 * Make default, the parts' moves (Add a part, Edit and Remove while a
 * part is unused, Change percentage, End), Archive and Restore.
 * TaxService holds every rule and answers a refusal as a sentence.
 *
 * A rate is created whole from the rate modal, never as a draft, so
 * there is no Add New page: a visit without an id lands on the Rates
 * tab.
 */
class TaxRateEditController extends AbstractEditController
{
    public const SLUG = 'tssg-tax-rate-edit';

    protected function modelClass(): string
    {
        return TaxRate::class;
    }

    /** The page opens at the features tier, read-only below the admin tier (modules/taxes.md 11). */
    protected function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.taxes.tax-rate-edit';
    }

    protected function pageTitle(): string
    {
        return 'Rate';
    }

    protected function menuTitle(): string
    {
        return 'Rate';
    }

    protected function menuSlug(): string
    {
        return self::SLUG;
    }

    protected function listMenuSlug(): ?string
    {
        return TaxesController::SLUG;
    }

    protected function resolveBackUrl(AbstractModel $model): ?string
    {
        return TaxesController::tabUrl(TaxesController::TAB_RATES);
    }

    /** No rate is made here: the rate modal creates it whole, so a signed link, which nothing mints, is refused. */
    protected function newModel(array $prefill): never
    {
        wp_die('A rate is added from the Rates tab.', 'Not available', ['response' => 400]);
        exit;
    }

    /** Done only: a rate is archived from its sidebar, never trashed. */
    protected function getHeaderActions(AbstractModel $model, bool $isDeleted): array
    {
        return $this->doneAction($model);
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var TaxRate $model */
        $today    = current_time('Y-m-d');
        $canEdit  = Access::can(Access::CAP_ADMIN);
        $archived = $model->isArchived();
        $open     = $canEdit && !$archived;

        $current = [];
        $coming  = [];
        $past    = [];
        foreach ($model->parts() as $part) {
            if ($part->endedBefore($today)) {
                $past[] = $this->partRow($part, false);
            } elseif ($part->appliesOn($today)) {
                $current[] = $this->partRow($part, $open);
            } else {
                $coming[] = $this->partRow($part, $open);
            }
        }

        $agencyOptions = [];
        foreach ((new TaxAgencyRepository())->findLive() as $agency) {
            $agencyOptions[(int) $agency->id] = $agency->displayTitle();
        }

        return [
            'canEdit'       => $canEdit,
            'isLocked'      => !$open,
            'isArchived'    => $archived,
            'backLabel'     => 'Rates',
            'percentLabel'  => $model->percentLabel(),
            'currentParts'  => $current,
            'comingParts'   => $coming,
            'pastParts'     => $past,
            'canAddPart'    => $open,
            'canDefault'    => $open && !$model->isDefault(),
            'canArchive'    => $canEdit && !$archived,
            'canRestore'    => $canEdit && $archived,
            'agencyOptions' => $agencyOptions,
            // A new part applies from the Books start date, or from today without one; a new percentage from today.
            'fromDefault'   => (new PeriodService())->booksStartDate() ?? $today,
            'today'         => $today,
            'activity'      => TaxActivityLog::forModel(TaxRate::class, (int) $model->id),
        ];
    }

    /**
     * A part as the Made of list draws it: its label, its agency with
     * the agency's page, the days it runs, and which moves it offers.
     * Edit corrects a part in place, every field while no posted
     * invoice uses it and its name alone after that; Remove is for an
     * unused part only; Change percentage and End are for a part that
     * has not ended.
     *
     * @return array<string, mixed>
     */
    private function partRow(TaxRateComponent $part, bool $open): array
    {
        $agency = $part->agency();
        $from   = (string) $part->effective_from;
        $to     = (string) ($part->effective_to ?? '');
        $used   = $part->isUsed();

        return [
            'id'        => (int) $part->id,
            'label'     => $part->label(),
            'name'      => (string) $part->name,
            'percent'   => Percent::plain($part->percent()),
            'agency'    => $agency instanceof TaxAgency ? $agency->displayTitle() : 'An agency since removed',
            'agencyId'  => (int) ($part->agency_id ?? 0),
            'agencyUrl' => $agency instanceof TaxAgency ? $agency->adminEditUrl() : '',
            'from'      => $from,
            'fromLabel' => FormatUtils::date($from),
            'to'        => $to,
            'toLabel'   => $to === '' ? '' : FormatUtils::date($to),
            'used'      => $used,
            'canEdit'   => $open,
            'canRemove' => $open && !$used,
            'canChange' => $open,
            'canEnd'    => $open && $to === '',
        ];
    }
}
