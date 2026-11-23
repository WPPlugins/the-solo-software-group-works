<?php
// src/Handlers/PresetActionHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\AbstractJob;
use TSSG\Works\Crm\Model\Quote;
use TSSG\Works\Crm\Model\Estimate;
use TSSG\Works\Crm\Model\CustomProposal;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Crm\Model\Project;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Preset;
use TSSG\Works\Crm\Service\PresetService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Preset lifecycle actions: apply to a record, undo a
 * recent apply, and save a record as a new/existing preset.
 *
 * Apply uses a two-phase conflict flow: first POST checks
 * for line item/task collisions, second POST carries the
 * user's chosen resolution mode (replace/append/skip).
 *
 * Undo accepts the field lists and ID arrays returned by apply
 * and rolls back: nulls filled fields, restores reseeded ones to
 * their site default, hard-deletes created children, clears
 * preset metadata.
 *
 * Save-as supports "new" (create from record) and "existing"
 * (merge into an existing preset via gap-fill + append).
 *
 * On a service, apply fills the cadence, time and duration and
 * undo clears them, and either reconciles its upcoming visits.
 * That is the manage the job page's autosave and the schedule
 * handler ask for (Access::canActOn()): a manager or the
 * service's lead. A new service's creator is its lead, so the
 * preset bar on a draft works as before. Save-as only reads.
 */
final class PresetActionHandler extends AbstractAjaxHandler
{
    private const ALLOWED_TARGETS = [
        Quote::class,
        Estimate::class,
        CustomProposal::class,
        ServicePlan::class,
        Project::class,
        Service::class,
        Invoice::class,
    ];

    private const ALLOWED_MODES = ['gap', 'replace', 'append', 'skip'];

    private const ALLOWED_UNDO_FIELDS = [
        'title', 'description', 'personal_note', 'terms_override',
        'tax_rate', 'deposit_amount', 'deposit_is_percent',
        'deposit_due', 'expiry_date', 'expiry_reminder_days',
        'followup_days',
        'recurring_frequency', 'is_recurring',
        'due_date', 'due_date_preset',
        'frequency', 'custom_interval_days', 'service_time',
        'duration_hours', 'contract_end',
        // Service plan columns a preset fills.
        'service_frequency', 'service_interval_days',
        'billing_frequency', 'billing_interval_days',
        'billing_timing', 'billing_method', 'setup_fee',
        'start_date', 'end_date',
    ];

    protected static function nonceAction(): string
    {
        return 'tssg_preset_action';
    }

    protected static function actions(): array
    {
        return [
            'tssg_preset_apply'    => 'handleApply',
            'tssg_preset_undo'     => 'handleUndo',
            'tssg_save_as_preset'  => 'handleSaveAs',
        ];
    }

    // -- Apply

    public static function handleApply(): array
    {
        $recordClass  = self::requireModelClass('record_class');
        $recordId     = self::optionalInt('record_id');
        $presetId     = self::optionalInt('preset_id');
        $conflictMode = self::optionalKey('conflict_mode', 'gap');

        if (!in_array($conflictMode, self::ALLOWED_MODES, true)) {
            $conflictMode = 'gap';
        }

        if (!$recordId || !$presetId) {
            throw new AjaxException('Missing record or preset ID.');
        }

        self::guardTarget($recordClass, 'Apply');

        $record = self::resolveRecord($recordClass, $recordId);
        if (!$record) {
            throw new AjaxException('Record not found.', 404);
        }

        self::guardSchedule($record);
        self::guardOpen($record);

        $preset = Preset::find($presetId);
        if (!$preset || $preset->deleted_at || $preset->draft) {
            throw new AjaxException('Preset not found.', 404);
        }

        if ($conflictMode === 'gap') {
            $conflicts = PresetService::detectConflicts($record, $preset);
            if (!empty($conflicts)) {
                return [
                    'conflict'    => true,
                    'conflicts'   => $conflicts,
                    'preset_id'   => $preset->id,
                    'preset_name' => $preset->displayTitle(),
                ];
            }
        }

        $result = PresetService::apply($record, $preset, $conflictMode);

        return [
            'message'       => 'Preset applied.',
            'preset_id'     => $preset->id,
            'preset_name'   => $preset->displayTitle(),
            'filled'        => $result['filled'],
            'reseeded'      => $result['reseeded'],
            'line_item_ids' => $result['line_item_ids'],
            'task_ids'      => $result['task_ids'],
        ];
    }

    // -- Undo

    public static function handleUndo(): array
    {
        $recordClass = self::requireModelClass('record_class');
        $recordId    = self::optionalInt('record_id');

        if (!$recordId) {
            throw new AjaxException('Missing record ID.');
        }

        self::guardTarget($recordClass, 'Undo');

        $record = self::resolveRecord($recordClass, $recordId);
        if (!$record) {
            throw new AjaxException('Record not found.', 404);
        }

        self::guardSchedule($record);
        self::guardOpen($record);

        $filled   = self::allowedUndoFields('filled');
        $reseeded = self::allowedUndoFields('reseeded');

        $lineItemIds = self::optionalIds('line_item_ids');
        $taskIds     = self::optionalIds('task_ids');

        PresetService::undo($record, $filled, $lineItemIds, $taskIds, $reseeded);

        return ['message' => 'Apply undone.'];
    }

    // -- Save As

    public static function handleSaveAs(): array
    {
        $recordClass = self::requireModelClass('record_class');
        $recordId    = self::optionalInt('record_id');
        $mode        = self::optionalKey('mode', 'new');
        $presetName  = self::optionalString('preset_name');
        $presetId    = self::optionalInt('preset_id');

        if (!$recordId) {
            throw new AjaxException('Missing record ID.');
        }

        self::guardTarget($recordClass, 'Save-as-preset');

        $record = self::resolveRecord($recordClass, $recordId);
        if (!$record) {
            throw new AjaxException('Record not found.', 404);
        }

        return $mode === 'existing'
            ? self::saveAsExisting($record, $presetId)
            : self::saveAsNew($record, $presetName);
    }

    private static function saveAsNew(AbstractModel $record, string $name): array
    {
        if ($name === '') {
            $name = 'Preset from ' . ($record->displayTitle() ?? 'Record');
        }

        $preset = PresetService::captureFromRecord($record, $name);

        return [
            'message'   => 'Preset created.',
            'preset_id' => $preset->id,
            'edit_url'  => admin_url('admin.php?page=tssg-preset-edit&id=' . $preset->id),
        ];
    }

    private static function saveAsExisting(AbstractModel $record, int $presetId): array
    {
        if (!$presetId) {
            throw new AjaxException('Please select a preset.');
        }

        $preset = Preset::find($presetId);
        if (!$preset || $preset->deleted_at) {
            throw new AjaxException('Preset not found.', 404);
        }

        $result = PresetService::mergeIntoPreset($record, $preset);

        $parts = [];
        if (!empty($result['fields_added'])) {
            $parts[] = count($result['fields_added']) . ' fields';
        }
        if ($result['items_added'] > 0) {
            $parts[] = $result['items_added'] . ' line items';
        }
        if ($result['tasks_added'] > 0) {
            $parts[] = $result['tasks_added'] . ' tasks';
        }

        $summary = empty($parts)
            ? 'No new data to add (all fields already set).'
            : 'Added: ' . implode(', ', $parts) . '.';

        return [
            'message'   => $summary,
            'preset_id' => $preset->id,
            'edit_url'  => admin_url('admin.php?page=tssg-preset-edit&id=' . $preset->id),
        ];
    }

    // -- Shared helpers

    /**
     * A posted field list narrowed to the fields undo may touch.
     *
     * @return string[]
     */
    private static function allowedUndoFields(string $key): array
    {
        return array_values(array_filter(
            self::optionalKeyList($key),
            fn($f) => in_array($f, self::ALLOWED_UNDO_FIELDS, true)
        ));
    }

    private static function guardTarget(string $class, string $label): void
    {
        if (!in_array($class, self::ALLOWED_TARGETS, true)) {
            throw new AjaxException("{$label} is not supported for this record type.");
        }
    }

    /**
     * Checked on the loaded record, not the posted class:
     * resolveById() hands back a Service for a service's id
     * whatever job type was posted.
     */
    private static function guardSchedule(AbstractModel $record): void
    {
        if ($record instanceof Service && !Access::canActOn($record, 'manage')) {
            throw new AjaxException("Only a manager or this service's lead can change its schedule.", 403);
        }
    }

    /**
     * A closed document takes no preset and gives none back: apply
     * and undo write its fields past validateField() and delete its
     * lines for good, so the lock the editor's autosave asks is asked
     * here, in the same words. Until pass 5 of the security review
     * an undo posted at a paid invoice removed the lines it named
     * and moved the total under the payment.
     */
    private static function guardOpen(AbstractModel $record): void
    {
        if ($record instanceof Invoice && $record->isTerminal()) {
            throw new AjaxException('This invoice is ' . strtolower($record->statusLabel()) . ' and cannot be edited.');
        }

        if ($record instanceof AbstractProposal && $record->isLocked()) {
            throw new AjaxException('This proposal is locked and cannot be edited.');
        }
    }

    private static function resolveRecord(string $class, int $id): ?AbstractModel
    {
        if (is_subclass_of($class, AbstractProposal::class)
            || $class === AbstractProposal::class) {
            return AbstractProposal::resolveById($id);
        }

        if (is_subclass_of($class, AbstractJob::class)
            || $class === AbstractJob::class) {
            return AbstractJob::resolveById($id);
        }

        return $class::find($id);
    }
}
