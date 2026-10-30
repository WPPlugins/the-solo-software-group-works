<?php
// src/Controllers/Admin/Job/AbstractJobEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Job;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Crm\Controllers\Admin\Sidebar\JobSidebarController;
use TSSG\Works\Crm\Traits\HasEditPickerData;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\File;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\JobTask;
use TSSG\Works\Utils\FormatUtils;

/**
 * Shared base for Project and Service edit controllers.
 *
 * Pre-resolves cost-tracker display values and per-task due
 * date strings so the job-cost-tracker and job-task-row
 * blades carry no formatting calls. Numeric profit/loss is
 * passed through unformatted so the blade can choose its
 * own positive/negative class -- that's presentation, not
 * data.
 */
abstract class AbstractJobEditController extends AbstractEditController
{
    use HasEditPickerData;

    protected function listMenuSlug(): ?string
    {
        return 'tssg-jobs-list';
    }

    protected function linkableFields(): array
    {
        return ['client_id', 'proposal_id'];
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        $clientOptions   = $this->buildClientOptions();
        $contactOptions  = $this->buildContactOptions($model->client_id);
        $userOptions     = $this->buildUserOptions((int) ($model->assigned_to ?? 0));
        $proposalOptions = $this->buildProposalOptions($model->client_id);
        $selfUrl         = $this->selfEditUrl($model);

        $isCommercial   = $this->isClientCommercial($model->client_id);
        $linkedProposal = $this->resolveProposal($model->proposal_id);

        // AbstractJob::jobsiteAddress() creates the row on demand, so
        // an unsaved job is the only case with nothing to render. The
        // card starts collapsed until the address carries content.
        $jobsiteAddress    = $model->id ? $model->jobsiteAddress() : null;
        $jobsiteHasContent = $jobsiteAddress !== null
            && $jobsiteAddress->hasContent();

        // Tasks with batch-loaded file counts + due-date map
        $tasks          = $model->id ? JobTask::findByJob($model->id) : [];
        $taskIds        = array_map(fn($t) => $t->id, $tasks);
        $taskFileCounts = File::countByOwners(JobTask::class, $taskIds);
        $taskDueDates   = $this->buildTaskDueDateMap($tasks);

        $sidebar = new JobSidebarController($model);

        // Unpaid deposit warning
        $unpaidDeposit = null;
        if ($model->proposal_id) {
            $proposalInvoices = Invoice::findByProposal($model->proposal_id);
            foreach ($proposalInvoices as $inv) {
                if ($inv->isDeposit() && $inv->status !== Invoice::STATUS_PAID) {
                    $unpaidDeposit = $inv;
                    break;
                }
            }
        }

        return array_merge([
            'clientOptions'     => $clientOptions,
            'clientAddNew'      => $this->clientAddNewOptions($selfUrl),
            'contactOptions'    => $contactOptions,
            'userOptions'       => $userOptions,
            'proposalOptions'   => $proposalOptions,
            'proposalAddNew'    => $this->proposalAddNewOptions(
                $selfUrl,
                $model->client_id
            ),
            'proposalEmptyText' => $this->proposalPickerEmptyText(
                $model->client_id,
                $proposalOptions
            ),
            'tasks'             => $tasks,
            'taskFileCounts'    => $taskFileCounts,
            'taskDueDates'      => $taskDueDates,
            'costTracker'       => $this->buildCostTracker($model),
            'isCommercial'      => $isCommercial,
            'linkedProposal'    => $linkedProposal,
            'jobsiteAddress'    => $jobsiteAddress,
            'jobsiteHasContent' => $jobsiteHasContent,
            'jobsiteParentClass' => $model::class,
            'unpaidDeposit'     => $unpaidDeposit,
            'isLocked'          => $model->isReadOnly(),
        ], $sidebar->getData());
    }

    /**
     * Pre-format the cost tracker display values. proposedAmount
     * and invoicedAmount can legitimately be null when no
     * proposal/invoice is linked; the blade gates the row on
     * the matching "has" flag rather than re-checking null.
     *
     * profitLoss is passed through as raw float so the blade
     * can pick its own positive/negative class. The blade is
     * the right home for that ternary -- it's pure presentation.
     */
    private function buildCostTracker(AbstractModel $model): array
    {
        $proposed = $model->proposedAmount();
        $invoiced = $model->invoicedAmount();
        $pl       = $model->profitLoss();

        return [
            'hasProposed'             => $proposed !== null,
            'proposedAmountFormatted' => $proposed !== null
                ? FormatUtils::currency((float) $proposed)
                : '',
            'hasInvoiced'             => $invoiced !== null,
            'invoicedAmountFormatted' => $invoiced !== null
                ? FormatUtils::currency((float) $invoiced)
                : '',
            'hasProfitLoss'           => $pl !== null,
            'profitLoss'              => $pl,
            'profitLossFormatted'     => $pl !== null
                ? FormatUtils::currency((float) $pl)
                : '',
        ];
    }

    /**
     * Build a task_id => formatted-due-date map. Tasks
     * without a due_date map to an empty string.
     *
     * @param JobTask[] $tasks
     * @return array<int, string>
     */
    private function buildTaskDueDateMap(array $tasks): array
    {
        $map = [];
        foreach ($tasks as $t) {
            $map[(int) $t->id] = $t->due_date
                ? FormatUtils::date($t->due_date)
                : '';
        }
        return $map;
    }
}
