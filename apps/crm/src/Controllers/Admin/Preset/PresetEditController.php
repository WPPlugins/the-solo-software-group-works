<?php
// src/Controllers/Admin/Preset/PresetEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Preset;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Preset;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Crm\Model\PresetLineItem;
use TSSG\Works\Crm\Model\PresetTask;
use TSSG\Works\Crm\Service\DocumentTax;
use TSSG\Works\Crm\Service\PresetService;

/**
 * Preset edit page.
 *
 * Single scrolling page with collapsible sections: Common,
 * Proposal, Job, Invoice, and Service Plan (only on a build that
 * carries service plans). Each section auto-expands when any of
 * its fields hold a value.
 */
class PresetEditController extends AbstractEditController
{
    protected function modelClass(): string
    {
        return Preset::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.preset.preset-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit Preset';
    }

    protected function menuTitle(): string
    {
        return 'New Preset';
    }

    protected function menuSlug(): string
    {
        return 'tssg-preset-edit';
    }

    protected function listMenuSlug(): ?string
    {
        return PresetListController::SLUG;
    }

    /** Back to the Presets tab of the Library, where the preset is listed. */
    protected function resolveBackUrl(AbstractModel $model): ?string
    {
        return admin_url('admin.php?page=' . PresetListController::SLUG . '&tab=presets');
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var Preset $model */

        if ($model->id) {
            PresetService::cleanEmptyLineItems($model->id);
            PresetService::cleanEmptyTasks($model->id);
        }

        if (!$model->job_type) {
            $model->job_type = 'project';
            if ($model->id && $model->isDraft()) {
                $model->save();
            }
        }

        $lineItems = $model->id ? PresetLineItem::findByPreset($model->id) : [];
        $tasks     = $model->id ? PresetTask::findByPreset($model->id) : [];
        $rates     = DocumentTax::namedRates();

        return [
            'lineItems'       => $lineItems,
            'tasks'           => $tasks,
            // The named rates a preset may name, and each one's
            // percentage for preset.js to show beside the choice.
            'taxRateOptions'  => array_column($rates, 'label', 'ref'),
            'taxRatePercents' => (string) wp_json_encode(array_map(
                [DocumentTax::class, 'plain'],
                array_column($rates, 'percent', 'ref')
            )),
            'sectionExpanded' => $this->resolveSectionExpansion($model, $tasks),
            'depositDueOptions' => [
                'immediately' => 'Immediately on acceptance',
                'net7'        => 'Net 7 (7 days)',
                'net14'       => 'Net 14 (14 days)',
                'net30'       => 'Net 30 (30 days)',
            ],
            'frequencyOptions' => ['' => '-- Select --'] + Service::frequencies(),
            'duePresetOptions' => [
                ''         => '-- Select --',
                'receipt'  => 'On receipt',
                '7'        => 'Net 7',
                '14'       => 'Net 14',
                '30'       => 'Net 30',
                '60'       => 'Net 60',
                '90'       => 'Net 90',
            ],
            'recurringFrequencyOptions' => ['' => '-- Select --'] + Invoice::frequencies(),
            'showPlanSection'      => Access::carries(Access::FEATURE_SERVICE_PLANS),
            // Recurring invoices and services are paid modules: a build
            // without them offers neither a recurring frequency nor a
            // service job type for a preset to carry.
            'showRecurring'        => Access::carries(Access::FEATURE_RECURRING),
            'showServices'         => Access::carries(Access::FEATURE_SERVICES),
            // A leading blank is the way back to "not set" once a
            // segment has been picked; a toggle cannot be unpicked.
            'billingTimingOptions' => ['' => 'Default'] + ServicePlan::billingTimings(),
            'billingMethodOptions' => ['' => 'Default'] + ServicePlan::billingMethods(),
            'maxTermMonths'        => Preset::MAX_TERM_MONTHS,
        ];
    }

    /**
     * Decide which sections auto-expand on page load.
     * A section expands if any of its fields hold a value.
     */
    private function resolveSectionExpansion(
        Preset $model,
        array $tasks
    ): array {
        // The lines are a section of their own above Common Fields,
        // so they no longer open it.
        $hasCommon = $this->anyFilled($model, [
            'personal_note', 'terms_override', 'description', 'tax_rate',
        ]);

        $hasProposal = $this->anyFilled($model, [
            'deposit_amount', 'deposit_is_percent', 'deposit_due',
            'expiry_days', 'expiry_reminder_days',
            'followup_days',
        ]);

        $hasJob = $this->anyFilled($model, [
            'frequency', 'custom_interval_days', 'service_time',
            'duration_hours',
        ]) || !empty($tasks);

        $hasInvoice = $this->anyFilled($model, [
            'invoice_due_preset', 'recurring_frequency',
        ]);

        $hasPlan = $this->anyFilled($model, Preset::PLAN_FIELDS);

        return [
            'common'   => $hasCommon,
            'proposal' => $hasProposal,
            'job'      => $hasJob,
            'invoice'  => $hasInvoice,
            'plan'     => $hasPlan,
        ];
    }

    /**
     * Returns true if any field on the model holds a non-empty
     * value. Treats 0 as filled (real value for tax_rate).
     */
    private function anyFilled(Preset $model, array $fields): bool
    {
        foreach ($fields as $field) {
            $value = $model->{$field} ?? null;
            if ($value !== null && $value !== '') {
                return true;
            }
        }
        return false;
    }
}
