<?php
// src/Controllers/Admin/Taxes/TaxAgencyEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Taxes;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\TaxActivityLog;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Model\TaxRate;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Repository\TaxRateComponentRepository;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Model\AbstractModel;

/**
 * The agency page (modules/taxes.md 4): who a tax is paid to. A Works
 * Admin edits it and a Works Manager opens it read-only, the account
 * page's mould. Every field autosaves through core's ModelSaveHandler
 * against TaxAgency::editableFields(); the model's own hooks carry a
 * new name to the sub-account and a new cadence or due day to the
 * periods not yet filed. The sidebar shows the sub-account under
 * Sales Tax Payable with its balance, the rates the agency is part
 * of and its next periods. Archive and Restore are TaxAgencyHandler's
 * actions, and TaxService refuses an archive while a part in force
 * names the agency, a filed period waits for its payment or the
 * account holds a balance.
 *
 * An agency is created whole from the agency modal, never as a draft,
 * so a visit without an id lands on the Rates tab.
 */
class TaxAgencyEditController extends AbstractEditController
{
    public const SLUG = 'tssg-tax-agency-edit';

    /** How many of the agency's unpaid periods the sidebar lists. */
    private const PERIODS_SHOWN = 4;

    protected function modelClass(): string
    {
        return TaxAgency::class;
    }

    /** The page opens at the features tier, read-only below the admin tier (modules/taxes.md 11). */
    protected function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.taxes.tax-agency-edit';
    }

    protected function pageTitle(): string
    {
        return 'Agency';
    }

    protected function menuTitle(): string
    {
        return 'Agency';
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

    /** No agency is made here: the agency modal creates it whole, so a signed link, which nothing mints, is refused. */
    protected function newModel(array $prefill): never
    {
        wp_die('An agency is added from the Rates tab.', 'Not available', ['response' => 400]);
        exit;
    }

    /** Done only: an agency is archived from its sidebar, never trashed. */
    protected function getHeaderActions(AbstractModel $model, bool $isDeleted): array
    {
        return $this->doneAction($model);
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var TaxAgency $model */
        $today    = current_time('Y-m-d');
        $canEdit  = Access::can(Access::CAP_ADMIN);
        $archived = $model->isArchived();
        $account  = $model->liabilityAccount();
        $ledger   = new LedgerQuery();

        return [
            'canEdit'        => $canEdit,
            'isLocked'       => !$canEdit || $archived,
            'isArchived'     => $archived,
            'backLabel'      => 'Rates',
            'cadenceOptions' => TaxAgency::CADENCE_LABELS,
            'accountName'    => $account instanceof Account ? (string) $account->name : '',
            'accountUrl'     => $account instanceof Account ? admin_url('admin.php?page=tssg-account-edit&id=' . (int) $account->id) : '',
            'balance'        => $account instanceof Account ? $ledger->format($ledger->balanceOf($account)) : '',
            'rates'          => $this->rates($model, $today),
            'periods'        => $this->periods($model, $today),
            'periodsUrl'     => TaxesController::tabUrl(TaxesController::TAB_SALES_TAX, ['agency' => (int) $model->id, 'state' => TaxPeriodRepository::STATE_ALL]),
            'canArchive'     => $canEdit && !$archived,
            'canRestore'     => $canEdit && $archived,
            'activity'       => TaxActivityLog::forModel(TaxAgency::class, (int) $model->id),
        ];
    }

    /**
     * The live rates a part of this agency's is in force on, or will
     * be: each once, with what the agency takes of it.
     *
     * @return list<array{name: string, url: string, share: string}>
     */
    private function rates(TaxAgency $agency, string $today): array
    {
        $rows = [];

        foreach ((new TaxRateComponentRepository())->findByAgency((int) $agency->id) as $part) {
            $rate = $part->rate();
            if (!$rate instanceof TaxRate || $rate->isArchived() || $part->endedBefore($today)) {
                continue;
            }

            $id = (int) $rate->id;
            if (isset($rows[$id])) {
                continue;
            }

            $rows[$id] = [
                'name'  => $rate->displayTitle(),
                'url'   => $rate->adminEditUrl(),
                'share' => $part->label(),
            ];
        }

        return array_values($rows);
    }

    /**
     * The agency's next periods: the ones not yet paid, the earliest
     * due first, each with its due date in the Sales tax tab's words.
     *
     * @return list<array{label: string, url: string, due: string, overdue: bool, state: string, stateLabel: string}>
     */
    private function periods(TaxAgency $agency, string $today): array
    {
        $rows = [];

        foreach ((new TaxPeriodRepository())->findUnpaidByAgency((int) $agency->id, self::PERIODS_SHOWN) as $period) {
            $rows[] = [
                'label'      => $period->label(),
                'url'        => $period->adminEditUrl(),
                'due'        => $period->dueLabel($today),
                'overdue'    => $period->isOverdue($today),
                'state'      => $period->state($today),
                'stateLabel' => $period->stateLabel($today),
            ];
        }

        return $rows;
    }
}
