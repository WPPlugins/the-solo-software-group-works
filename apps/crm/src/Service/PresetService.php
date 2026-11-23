<?php
// src/Service/PresetService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\AbstractJob;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceLineItem;
use TSSG\Works\Crm\Model\ProposalLineItem;
use TSSG\Works\Crm\Model\JobTask;
use TSSG\Works\Crm\Model\Preset;
use TSSG\Works\Crm\Model\PresetLineItem;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Crm\Model\PresetTask;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Repository\PresetRepository;
use TSSG\Works\Crm\Repository\PresetLineItemRepository;
use TSSG\Works\Crm\Repository\PresetTaskRepository;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Crm\Repository\ProposalLineItemRepository;
use TSSG\Works\Crm\Repository\JobTaskRepository;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Apply presets to proposals, jobs, and invoices.
 *
 * Gap-fill semantics: copy preset fields into the target
 * only when the target's value is null/empty. Never
 * overwrite user content. On a proposal, a value still equal
 * to the site default seeded at creation also counts as empty
 * (a new draft is seeded before the preset bar can run), and
 * undo puts that default back. Line items and tasks are copied
 * only when the target has zero existing items (default),
 * or replaced/appended when the user confirms via modal.
 *
 * Title handling is snapshot-plus-template: the raw
 * title_template is copied so it re-resolves on client
 * changes until the user takes ownership (title_user_set).
 * If the template cannot fully resolve at apply time, the
 * title stays blank and re-tries on next relevant save.
 *
 * Apply returns the IDs of fields / line items / tasks it
 * created so the 5-second undo toast can roll the apply
 * back if the user asks.
 *
 * Snapshot copy: after apply, editing the preset never
 * affects records it was applied to.
 *
 * Downstream propagation: when a proposal with preset_id
 * converts to an invoice, the preset's Invoice and Common
 * fields gap-fill the new invoice automatically.
 *
 * Save as Preset: captures templatable fields from an
 * existing record into a new or existing preset, and writes
 * nothing to the record it reads.
 */
final class PresetService
{
    // -- Field groups for apply

    private const COMMON_FIELDS = [
        'personal_note',
        'terms_override',
        'tax_rate',
    ];

    /**
     * The Common fields that ride a proposal-to-invoice conversion.
     *
     * The personal note stays behind. It is a message written for
     * the proposal ("looking forward to working with you"), and a
     * preset that carries one would otherwise reprint it on every
     * invoice the proposal produces, which reads as the note
     * transferring. Duplicate and the addendum path blank it for
     * the same reason; the invoice gets its own note if the
     * operator wants one.
     */
    private const DOWNSTREAM_COMMON_FIELDS = [
        'terms_override',
        'tax_rate',
    ];

    private const PROPOSAL_FIELDS = [
        'expiry_reminder_days',
        'followup_days',
    ];

    // Cadence only. Auto-send is a per-invoice decision made with
    // the recurring config in front of you, not something a preset
    // should switch on behind a gap-fill.
    private const INVOICE_FIELDS = [
        'recurring_frequency',
    ];

    // -- Field maps for capture (record_field => preset_field)

    private const CAPTURE_FROM_PROPOSAL = [
        'personal_note'       => 'personal_note',
        'terms_override'      => 'terms_override',
        'tax_rate'            => 'tax_rate',
        'deposit_amount'      => 'deposit_amount',
        'deposit_is_percent'  => 'deposit_is_percent',
        'deposit_due'         => 'deposit_due',
        'expiry_reminder_days' => 'expiry_reminder_days',
        'followup_days'       => 'followup_days',
        // Plan cadences map onto the preset's job and invoice
        // columns; null on every other proposal type, so the
        // gap-fill capture skips them there.
        'service_frequency'     => 'frequency',
        'service_interval_days' => 'custom_interval_days',
        'billing_frequency'     => 'recurring_frequency',
        'billing_interval_days' => 'billing_interval_days',
        'billing_timing'        => 'billing_timing',
        'billing_method'        => 'billing_method',
        'setup_fee'             => 'setup_fee',
    ];

    private const CAPTURE_FROM_INVOICE = [
        'personal_note'       => 'personal_note',
        'terms_override'      => 'terms_override',
        'tax_rate'            => 'tax_rate',
        'recurring_frequency' => 'recurring_frequency',
        'due_date_preset'     => 'invoice_due_preset',
    ];

    private const CAPTURE_FROM_JOB = [
        'frequency'            => 'frequency',
        'custom_interval_days' => 'custom_interval_days',
        'service_time'         => 'service_time',
        'duration_hours'       => 'duration_hours',
    ];

    // ================================================================
    // APPLY
    // ================================================================

    /**
     * Apply a preset to a target record.
     *
     * @param AbstractModel $record       Target proposal, job, or invoice
     * @param Preset        $preset       Preset to apply
     * @param string        $conflictMode How to handle existing line items / tasks:
     *                                    'gap' = copy if empty (default),
     *                                    'replace' = delete existing then copy,
     *                                    'append'  = add after existing,
     *                                    'skip'    = never copy items
     * filled lists fields that were empty (undo blanks them);
     * reseeded lists proposal fields that still held their seeded
     * default (undo restores the default).
     *
     * @return array{filled: string[], reseeded: string[], line_item_ids: int[], task_ids: int[]}
     */
    public static function apply(
        AbstractModel $record,
        Preset $preset,
        string $conflictMode = 'gap'
    ): array {
        $filled      = [];
        $reseeded    = [];
        $lineItemIds = [];
        $taskIds     = [];

        // Universal: title template handling (atomic deferred resolve)
        self::applyTitleTemplate($record, $preset, $filled);

        // Universal (proposal + job): preset.description -> record.description
        if ($record instanceof AbstractProposal || $record instanceof AbstractJob) {
            self::applyDescription($record, $preset, $filled);
        }

        // Module-specific field sections
        if ($record instanceof AbstractProposal) {
            self::fillProposalFields($record, $preset, self::COMMON_FIELDS, $filled, $reseeded);
            self::fillProposalFields($record, $preset, self::PROPOSAL_FIELDS, $filled, $reseeded);
            if (!empty($record->depositModes())) {
                self::applyDepositFields($record, $preset, $filled);
            }
            if ($record instanceof ServicePlan) {
                self::applyServicePlanFields($record, $preset, $filled, $reseeded);
            }
            self::applyExpiryDays($record, $preset, $filled, $reseeded);
            $lineItemIds = self::applyProposalLineItems($record, $preset, $conflictMode);
        } elseif ($record instanceof Invoice) {
            self::fillFields($record, $preset, self::COMMON_FIELDS, $filled);
            self::fillFields($record, $preset, self::invoiceFieldsFor($record), $filled);

            self::applyInvoiceCustomInterval($record, $preset, $filled);

            // A frequency only recurs when the flag rides along;
            // undo clears both together.
            if (in_array('recurring_frequency', $filled, true)) {
                $record->is_recurring = 1;
                $filled[] = 'is_recurring';
            }

            self::applyInvoiceDueDatePreset($record, $preset, $filled);
            $lineItemIds = self::applyInvoiceLineItems($record, $preset, $conflictMode);
        } elseif ($record instanceof AbstractJob) {
            $taskIds = self::applyJobTasks($record, $preset, $conflictMode);
            self::applyServiceScheduleFields($record, $preset, $filled);
        }

        // A named rate rides with its percentage.
        if (in_array('tax_rate', array_merge($filled, $reseeded), true)) {
            self::carryRateName($record, $preset);
        }

        // Provenance: preset_id and raw title_template (always stored,
        // even if the template hasn't fully resolved yet)
        $record->preset_id      = $preset->id;
        $record->title_template = $preset->title_template ?: null;
        $record->save();

        // Usage tracking
        (new PresetRepository())->recordUsage((int) $preset->id);

        // Activity log
        self::logApply(
            $record,
            $preset,
            array_merge($filled, $reseeded),
            count($lineItemIds),
            count($taskIds)
        );

        return [
            'filled'        => $filled,
            'reseeded'      => $reseeded,
            'line_item_ids' => $lineItemIds,
            'task_ids'      => $taskIds,
        ];
    }

    /**
     * Detect line item / task conflicts before apply.
     *
     * Returns an empty array if no conflicts, or a summary
     * of what conflicts exist. The handler uses this to
     * prompt the user for a conflict resolution mode before
     * proceeding with apply.
     */
    public static function detectConflicts(AbstractModel $record, Preset $preset): array
    {
        $conflicts = [];

        // Line items
        if ($record instanceof AbstractProposal) {
            $existing = (new ProposalLineItemRepository())->findByProposal((int) $record->id);
            $presetItems = (new PresetLineItemRepository())->findByPreset((int) $preset->id);

            if (!empty($existing) && !empty($presetItems)) {
                $conflicts['items'] = [
                    'existing_count' => count($existing),
                    'preset_count'   => count($presetItems),
                ];
            }
        } elseif ($record instanceof Invoice) {
            $existing = (new InvoiceLineItemRepository())->findByInvoice((int) $record->id);
            $presetItems = (new PresetLineItemRepository())->findByPreset((int) $preset->id);

            if (!empty($existing) && !empty($presetItems)) {
                $conflicts['items'] = [
                    'existing_count' => count($existing),
                    'preset_count'   => count($presetItems),
                ];
            }
        }

        // Tasks (project jobs only)
        if ($record instanceof AbstractJob && $record->type === 'project') {
            $existing = (new JobTaskRepository())->findByJob((int) $record->id);
            $presetTasks = (new PresetTaskRepository())->findByPreset((int) $preset->id);

            if (!empty($existing) && !empty($presetTasks)) {
                $conflicts['tasks'] = [
                    'existing_count' => count($existing),
                    'preset_count'   => count($presetTasks),
                ];
            }
        }

        return $conflicts;
    }

    // ================================================================
    // UNDO
    // ================================================================

    /**
     * Roll back a prior apply within the undo window.
     *
     * Nulls the filled fields, puts each reseeded field back to
     * its seeded default, hard-deletes the listed line items and
     * tasks, clears preset_id and title_template, resets
     * title_user_set so the model's default-title and re-resolve
     * hooks engage again on next save.
     *
     * Callers are responsible for validating that the IDs
     * actually originated from this record's last apply.
     *
     * @param int[]    $lineItemIds
     * @param int[]    $taskIds
     * @param string[] $reseeded
     */
    public static function undo(
        AbstractModel $record,
        array $filled,
        array $lineItemIds,
        array $taskIds,
        array $reseeded = []
    ): void {
        // Capture name before clearing preset_id
        $presetId = (int) ($record->preset_id ?? 0);
        $preset   = $presetId ? Preset::find($presetId) : null;
        $name     = $preset ? $preset->displayTitle() : 'Preset';

        // Null each filled field
        foreach ($filled as $field) {
            $record->$field = null;
        }

        // A replaced site default goes back to the default, not blank.
        foreach ($reseeded as $field) {
            $record->$field = $record instanceof AbstractProposal
                ? $record->seededDefault($field)
                : null;
        }

        // The rate's name leaves with the percentage the preset
        // brought; a default put back brings its own name.
        if (in_array('tax_rate', $reseeded, true)) {
            $record->tax_rate_ref = DocumentTax::forClient($record->client_id ? (int) $record->client_id : null)['ref'];
        } elseif (in_array('tax_rate', $filled, true)) {
            $record->tax_rate_ref = null;
        }

        // A plan's visit count follows its cadence and term. With
        // those rolled back, a count the operator never typed is
        // stale, and setAutoFields() only rewrites it when it can
        // compute a new one.
        if (
            $record instanceof ServicePlan
            && empty($record->visit_count_user_set)
            && array_intersect(
                ['service_frequency', 'service_interval_days', 'end_date'],
                array_merge($filled, $reseeded)
            )
        ) {
            $record->visit_count_estimate = null;
        }

        // Delete created line items (type-scoped, ownership-validated)
        if (!empty($lineItemIds)) {
            if ($record instanceof AbstractProposal) {
                $repo = new ProposalLineItemRepository();
                foreach ($lineItemIds as $id) {
                    $item = ProposalLineItem::find($id);
                    if ($item && (int) $item->proposal_id === (int) $record->id) {
                        $repo->hardDelete((int) $id);
                    }
                }
                ProposalService::recomputeTotals($record);
            } elseif ($record instanceof Invoice) {
                $repo = new InvoiceLineItemRepository();
                foreach ($lineItemIds as $id) {
                    $item = InvoiceLineItem::find($id);
                    if ($item && (int) $item->invoice_id === (int) $record->id) {
                        $repo->hardDelete((int) $id);
                    }
                }
                InvoiceService::recomputeTotals($record);
            }
        }

        // Delete created tasks. forceDelete() also cancels each
        // task's queued reminders and removes its files, which a
        // raw repository delete skipped.
        if (!empty($taskIds) && $record instanceof AbstractJob) {
            foreach ($taskIds as $id) {
                $task = JobTask::find($id);
                if ($task && (int) $task->job_id === (int) $record->id) {
                    $task->forceDelete();
                }
            }
        }

        // Clear provenance and re-arm title ownership
        $record->preset_id      = null;
        $record->title_template = null;
        $record->title_user_set = 0;
        $record->save();

        self::logUndo($record, $name);
    }

    // ================================================================
    // DOWNSTREAM PROPAGATION
    // ================================================================

    /**
     * Gap-fill an invoice from a preset after proposal conversion.
     *
     * Called by InvoiceCreationService::createFromProposal() when
     * the source proposal has a preset_id. Only fills empty fields
     * from the preset's Common and Invoice sections. Does not copy
     * line items (conversion already did that), title, tasks, or
     * the personal note (see DOWNSTREAM_COMMON_FIELDS).
     *
     * Does not bump use_count (this is automatic propagation,
     * not a manual apply).
     *
     * $carryCadence is false for an invoice raised by a service
     * plan: the plan owns its billing rhythm and sets the stream
     * itself at provisioning, so the preset's recurring column
     * (which a plan reads as its billing rhythm) must not also
     * land on the plan's one-time or held invoices.
     */
    public static function applyToDownstream(
        Invoice $invoice,
        Preset $preset,
        bool $carryCadence = true
    ): void {
        $filled = [];

        // Common + Invoice field sections (gap-fill only). Same
        // recurring gate as a manual apply: a deposit invoice or a
        // generated child must never inherit a cadence on the way
        // through conversion.
        self::fillFields($invoice, $preset, self::DOWNSTREAM_COMMON_FIELDS, $filled);
        if (in_array('tax_rate', $filled, true)) {
            self::carryRateName($invoice, $preset);
        }
        self::fillFields(
            $invoice,
            $preset,
            $carryCadence ? self::invoiceFieldsFor($invoice) : [],
            $filled
        );
        self::applyInvoiceCustomInterval($invoice, $preset, $filled);
        self::applyInvoiceDueDatePreset($invoice, $preset, $filled);

        // Provenance
        $invoice->preset_id      = $preset->id;
        $invoice->title_template = $preset->title_template ?: null;
        $invoice->save();

        // Activity log with carried-forward variant
        $name    = $preset->displayTitle();
        $summary = empty($filled) ? 'no gaps to fill' : implode(', ', $filled);
        $desc    = "Preset '{$name}' carried forward from proposal -- filled: {$summary}";

        ActivityLog::recordAdmin(
            $invoice,
            ActivityLog::ACTION_PRESET_APPLIED,
            $desc,
            ['links' => self::recordLinks($invoice)]
        );
    }

    // ================================================================
    // SAVE AS PRESET (capture from record)
    // ================================================================

    /**
     * Create a new preset from an existing record.
     *
     * Captures all templatable fields, line items, and tasks
     * (project jobs only). Skips instance-specific data like
     * client_id, timestamps, status, references, signatures,
     * title_user_set, and preset_id.
     *
     * Reads the record and writes the preset alone (security
     * pass 5, D18). It once wrote the preset's id onto the record,
     * and that write was an edit: a sent proposal moved to Revised
     * and its client's link stopped taking a signature until it
     * was sent again.
     *
     * @return Preset The newly created preset (saved, non-draft)
     */
    public static function captureFromRecord(AbstractModel $record, string $name): Preset
    {
        $preset = new Preset();
        $preset->name       = $name;
        $preset->created_by = get_current_user_id() ?: null;
        $preset->draft      = 0;

        // Description (proposal + job only)
        if ($record instanceof AbstractProposal || $record instanceof AbstractJob) {
            $desc = trim((string) ($record->description ?? ''));
            if ($desc !== '') {
                $preset->description = $desc;
            }
        }

        // Module-specific field capture
        if ($record instanceof AbstractProposal) {
            self::captureFields($record, $preset, self::captureMapFor($record, self::CAPTURE_FROM_PROPOSAL));
            self::captureExpiryDays($record, $preset);
            self::dropNonRecurringBillingCapture($preset);

            $term = self::planTermMonths($record);
            if ($term !== null) {
                $preset->term_months = $term;
            }

            // Carry proposal's job_type to preset if set
            $jt = $record->job_type ?? null;
            if ($jt && in_array($jt, ['project', 'service'], true)) {
                $preset->job_type = $jt;
            }
        } elseif ($record instanceof Invoice) {
            self::captureFields($record, $preset, self::captureMapFor($record, self::CAPTURE_FROM_INVOICE));
        } elseif ($record instanceof AbstractJob) {
            self::captureFields($record, $preset, self::CAPTURE_FROM_JOB);
            $preset->job_type = $record->type ?? 'project';
        }

        $preset->save();

        // Copy line items
        if ($record instanceof AbstractProposal) {
            self::captureProposalLineItems($record, $preset);
        } elseif ($record instanceof Invoice) {
            self::captureInvoiceLineItems($record, $preset);
        }

        // Copy tasks (project jobs only)
        if ($record instanceof AbstractJob && ($record->type ?? '') === 'project') {
            self::captureJobTasks($record, $preset);
        }

        return $preset;
    }

    /**
     * Merge fields from a record into an existing preset.
     *
     * Gap-fill throughout: a field is filled only when the
     * preset has no value for it, and line items and tasks are
     * copied only when the preset carries none at all. A preset
     * that already has a line list is never added to, so merging
     * a second record cannot quietly double it. The record is read
     * and never written, as captureFromRecord() leaves it.
     *
     * @return array{fields_added: string[], items_added: int, tasks_added: int}
     */
    public static function mergeIntoPreset(AbstractModel $record, Preset $preset): array
    {
        $fieldsAdded = [];

        // Description (proposal + job only)
        if ($record instanceof AbstractProposal || $record instanceof AbstractJob) {
            $desc = trim((string) ($record->description ?? ''));
            if ($desc !== '' && self::isEmpty($preset->description ?? null)) {
                $preset->description = $desc;
                $fieldsAdded[] = 'description';
            }
        }

        // Module-specific field merge (gap-fill)
        if ($record instanceof AbstractProposal) {
            $fieldsAdded = array_merge(
                $fieldsAdded,
                self::mergeFields($record, $preset, self::captureMapFor($record, self::CAPTURE_FROM_PROPOSAL))
            );
            self::dropNonRecurringBillingCapture($preset);
            if (self::mergeExpiryDays($record, $preset)) {
                $fieldsAdded[] = 'expiry_days';
            }

            $term = self::planTermMonths($record);
            if ($term !== null && self::isEmpty($preset->term_months ?? null)) {
                $preset->term_months = $term;
                $fieldsAdded[] = 'term_months';
            }
            $jt = $record->job_type ?? null;
            if ($jt && in_array($jt, ['project', 'service'], true)
                && self::isEmpty($preset->job_type ?? null)) {
                $preset->job_type = $jt;
                $fieldsAdded[] = 'job_type';
            }
        } elseif ($record instanceof Invoice) {
            $fieldsAdded = array_merge(
                $fieldsAdded,
                self::mergeFields($record, $preset, self::captureMapFor($record, self::CAPTURE_FROM_INVOICE))
            );
        } elseif ($record instanceof AbstractJob) {
            $fieldsAdded = array_merge(
                $fieldsAdded,
                self::mergeFields($record, $preset, self::CAPTURE_FROM_JOB)
            );
            if (self::isEmpty($preset->job_type ?? null)) {
                $preset->job_type = $record->type ?? 'project';
                $fieldsAdded[] = 'job_type';
            }
        }

        $preset->save();

        // Line items: gap-fill only (skip if preset already has items)
        $itemsAdded = 0;
        $existingItems = (new PresetLineItemRepository())->findByPreset((int) $preset->id);
        if (empty($existingItems)) {
            if ($record instanceof AbstractProposal) {
                $itemsAdded = self::appendProposalLineItemsToPreset($record, $preset);
            } elseif ($record instanceof Invoice) {
                $itemsAdded = self::appendInvoiceLineItemsToPreset($record, $preset);
            }
        }

        // Tasks: gap-fill only (skip if preset already has tasks)
        $tasksAdded = 0;
        if ($record instanceof AbstractJob && ($record->type ?? '') === 'project') {
            $existingTasks = (new PresetTaskRepository())->findByPreset((int) $preset->id);
            if (empty($existingTasks)) {
                $tasksAdded = self::appendJobTasksToPreset($record, $preset);
            }
        }

        return [
            'fields_added' => $fieldsAdded,
            'items_added'  => $itemsAdded,
            'tasks_added'  => $tasksAdded,
        ];
    }

    // ================================================================
    // PRIVATE: Title template
    // ================================================================

    private static function applyTitleTemplate(
        AbstractModel $record,
        Preset $preset,
        array &$filled
    ): void {
        $template = trim((string) ($preset->title_template ?? ''));
        if ($template === '') {
            return;
        }

        $resolved = PresetTokenResolver::resolve($template, $record);
        if ($resolved === null) {
            // Deferred. title_template still gets stored by the caller,
            // and the model's client_id re-resolve hook will fire later.
            return;
        }

        $currentTitle = trim((string) ($record->title ?? ''));
        if ($currentTitle !== '' && !self::isAutoGeneratedDefault($record, $currentTitle)) {
            // User already picked a title -- leave it alone.
            return;
        }

        // Explicit opt-in: re-arm title ownership so the template can
        // own the title again. This is one of two paths that reset
        // the flag (the other is undo).
        $record->title_user_set = 0;

        if (method_exists($record, 'setTitleFromTemplate')) {
            $record->setTitleFromTemplate();
        }

        $record->title = $resolved;
        $filled[] = 'title';
    }

    /**
     * Rough detection of the auto-generated default titles from
     * AbstractProposal::generateDefaultTitle(), AbstractJob::
     * generateDefaultTitle(), and Invoice::generateDefaultTitle().
     */
    private static function isAutoGeneratedDefault(AbstractModel $record, string $title): bool
    {
        if (str_starts_with($title, 'Untitled ')) {
            return true;
        }

        $prefixes = ['Quote for ', 'Estimate for ', 'Custom Proposal for ',
                     'Service Plan for ',
                     'Project for ', 'Service for ',
                     'Invoice for ', 'Deposit Invoice for '];

        foreach ($prefixes as $p) {
            if (str_starts_with($title, $p)) {
                return true;
            }
        }

        return false;
    }

    // ================================================================
    // PRIVATE: Simple gap-fill
    // ================================================================

    /**
     * Copy a list of fields from preset to record where record is empty.
     */
    private static function fillFields(
        AbstractModel $record,
        Preset $preset,
        array $fields,
        array &$filled
    ): void {
        foreach ($fields as $field) {
            $presetVal = $preset->$field ?? null;
            if ($presetVal === null || $presetVal === '') {
                continue;
            }

            if (self::isEmpty($record->$field ?? null)) {
                $record->$field = $presetVal;
                $filled[] = $field;
            }
        }
    }

    /**
     * fillFields() for a proposal, where a value still equal to
     * the site default seeded at creation counts as empty: a new
     * draft is seeded with the default terms, tax rate, reminder,
     * and follow-up before the preset bar can run, so a plain
     * gap-fill would never let the preset's values land. A
     * replaced default is listed in $reseeded so undo puts the
     * default back rather than blanking the field.
     */
    private static function fillProposalFields(
        AbstractProposal $proposal,
        Preset $preset,
        array $fields,
        array &$filled,
        array &$reseeded
    ): void {
        foreach ($fields as $field) {
            $presetVal = $preset->$field ?? null;
            if ($presetVal === null || $presetVal === '') {
                continue;
            }

            if (self::isEmpty($proposal->$field ?? null)) {
                $proposal->$field = $presetVal;
                $filled[] = $field;
            } elseif (
                $proposal->holdsSeededDefault($field)
                && !self::isSiteDefaultValue($proposal, $field, $presetVal)
            ) {
                $proposal->$field = $presetVal;
                $reseeded[] = $field;
            }
        }
    }

    /**
     * Whether a preset value is itself one of the site's defaults,
     * so it holds nothing deliberate and must not displace the
     * target's own default: any type's default terms (a preset
     * saved before 1.0.10 copied whatever its record was seeded
     * with), the default tax rate or a zero one (the editor's
     * "skip tax"), or the default reminder or follow-up.
     */
    private static function isSiteDefaultValue(
        AbstractProposal $proposal,
        string $field,
        mixed $value
    ): bool {
        if ($field === 'terms_override') {
            $text = trim((string) $value);

            foreach ([
                SettingKeys::TERMS_QUOTE,
                SettingKeys::TERMS_ESTIMATE,
                SettingKeys::TERMS_CUSTOM,
                SettingKeys::TERMS_SERVICE_PLAN,
                SettingKeys::TERMS_GENERAL,
            ] as $key) {
                $terms = trim(Settings::string($key, ''));
                if ($terms !== '' && $terms === $text) {
                    return true;
                }
            }

            return false;
        }

        if ($field === 'tax_rate') {
            return (float) $value <= 0
                || abs((float) $value - (float) $proposal->seededDefault('tax_rate')) < 0.00005;
        }

        return (string) $value === (string) $proposal->seededDefault($field);
    }

    /**
     * Recurring config only lands on invoices that own their own
     * cadence. Deposits, generated children, and service one-off
     * invoices never become recurring sources; their empty
     * frequency must stay empty or gap-fill would seed a rogue
     * stream on first send. Service-linked sources already carry
     * a frequency, so gap-fill skips them naturally. A build that
     * does not carry recurring invoices takes none at all: nothing
     * there would generate the stream or turn it off.
     */
    private static function invoiceFieldsFor(Invoice $invoice): array
    {
        $blocked = $invoice->isDeposit()
            || $invoice->isRecurringChild()
            || (!empty($invoice->service_id) && !$invoice->isRecurring())
            || !Access::carries(Access::FEATURE_RECURRING);

        return $blocked ? [] : self::INVOICE_FIELDS;
    }

    /**
     * A custom recurring frequency needs its interval in days, or
     * the stream never advances (Invoice::shiftGenerationDate()).
     * Fill it from the preset's billing interval; with none here or
     * on the invoice, take the custom frequency back off.
     *
     * @param string[] $filled
     */
    private static function applyInvoiceCustomInterval(
        Invoice $invoice,
        Preset $preset,
        array &$filled
    ): void {
        if (
            !in_array('recurring_frequency', $filled, true)
            || ($invoice->recurring_frequency ?? '') !== 'custom'
            || (int) ($invoice->custom_interval_days ?? 0) >= 1
        ) {
            return;
        }

        $days = (int) ($preset->billing_interval_days ?? 0);

        if ($days >= 1 && $days <= 365) {
            $invoice->custom_interval_days = $days;
            $filled[] = 'custom_interval_days';
            return;
        }

        $invoice->recurring_frequency = null;
        $filled = array_values(array_diff($filled, ['recurring_frequency']));
    }

    private static function isEmpty(mixed $val): bool
    {
        if ($val === null) return true;
        if ($val === '')   return true;
        // Numeric zero is a valid user choice, leave alone
        return false;
    }

    // ================================================================
    // PRIVATE: Description (common to proposal + job)
    // ================================================================

    private static function applyDescription(
        AbstractModel $record,
        Preset $preset,
        array &$filled
    ): void {
        $val = trim((string) ($preset->description ?? ''));
        if ($val === '') {
            return;
        }

        if (self::isEmpty($record->description ?? null)) {
            $record->description = $val;
            $filled[] = 'description';
        }
    }

    // ================================================================
    // PRIVATE: Proposal specifics
    // ================================================================

    /**
     * Preset stores expiry_days; proposal table stores expiry_date.
     * Compute the date at apply time if proposal has no expiry set,
     * or only has the seeded default.
     */
    private static function applyExpiryDays(
        AbstractProposal $proposal,
        Preset $preset,
        array &$filled,
        array &$reseeded
    ): void {
        $days = (int) ($preset->expiry_days ?? 0);
        if ($days < 1) {
            return;
        }

        $date = current_datetime()->modify("+{$days} days")->format('Y-m-d');

        if (empty($proposal->expiry_date)) {
            $proposal->expiry_date = $date;
            $filled[] = 'expiry_date';
        } elseif ($proposal->holdsSeededDefault('expiry_date')) {
            $proposal->expiry_date = $date;
            $reseeded[] = 'expiry_date';
        }
    }

    /**
     * Deposit fields with default-aware overwrite: values still
     * matching the seeded Settings > Billing deposit defaults
     * count as empty, so a preset can replace them. A trio that
     * differs from the seed is a deliberate edit and only
     * gap-fills like any other field.
     */
    /**
     * Gap-fill a service plan from the preset: its work rhythm
     * (the Job section's frequency), its billing rhythm (the
     * Invoice section's recurring frequency), and the plan columns
     * (billing interval, timing, method, setup fee, term). The
     * recurring flag coupling the invoice arm applies does not
     * belong here: a plan's recurring flag lives on the source
     * provisioned at acceptance, not on the proposal.
     */
    private static function applyServicePlanFields(
        ServicePlan $plan,
        Preset $preset,
        array &$filled,
        array &$reseeded
    ): void {
        $values = self::planValuesFrom($preset, $plan);

        // Metered bills visits already done, so it only runs in
        // arrears (ServicePlan::setAutoFields() forces it). A timing
        // the operator already set to advance is their choice, so
        // metered does not land over it.
        if (($values['billing_method'] ?? '') === ServicePlan::METHOD_METERED) {
            $timing = (string) ($plan->billing_timing ?? '');

            if ($timing === ServicePlan::TIMING_ADVANCE) {
                unset($values['billing_method']);
            } else {
                $values['billing_timing'] = ServicePlan::TIMING_ARREARS;
            }
        }

        foreach ($values as $planField => $value) {
            if (self::isEmpty($plan->$planField ?? null)) {
                $plan->$planField = $value;
                $filled[] = $planField;
            }
        }

        self::applyTermMonths($plan, $preset, $filled, $reseeded);
    }

    /**
     * The preset's plan values, keyed by the plan column each one
     * fills, keeping only values a plan accepts. A preset written
     * by SQL or the assistant skips the editor's validation, and
     * an unknown cadence copied onto a plan leaves it with no
     * visit grid or no billing stream. A custom rhythm with no
     * interval (on the preset or already on the plan) is dropped
     * for the same reason: no grid, or a stream that never
     * advances.
     *
     * @return array<string, mixed>
     */
    private static function planValuesFrom(Preset $preset, ?ServicePlan $plan = null): array
    {
        $values = [];

        $workInterval = (int) ($preset->custom_interval_days ?? 0);
        if ($workInterval >= 1 && $workInterval <= 365) {
            $values['service_interval_days'] = $workInterval;
        }

        $billingInterval = (int) ($preset->billing_interval_days ?? 0);
        if ($billingInterval >= 1 && $billingInterval <= 365) {
            $values['billing_interval_days'] = $billingInterval;
        }

        $work = (string) ($preset->frequency ?? '');
        if (
            $work !== ''
            && array_key_exists($work, ServicePlan::serviceFrequencies())
            && ($work !== 'custom' || self::hasInterval($values, $plan, 'service_interval_days'))
        ) {
            $values['service_frequency'] = $work;
        }

        $billing = (string) ($preset->recurring_frequency ?? '');
        if (
            $billing !== ''
            && array_key_exists($billing, ServicePlan::billingFrequencies())
            && ($billing !== 'custom' || self::hasInterval($values, $plan, 'billing_interval_days'))
        ) {
            $values['billing_frequency'] = $billing;
        }

        $timing = (string) ($preset->billing_timing ?? '');
        if ($timing !== '' && array_key_exists($timing, ServicePlan::billingTimings())) {
            $values['billing_timing'] = $timing;
        }

        $method = (string) ($preset->billing_method ?? '');
        if ($method !== '' && array_key_exists($method, ServicePlan::billingMethods())) {
            $values['billing_method'] = $method;
        }

        $fee = (float) ($preset->setup_fee ?? 0);
        if ($fee > 0) {
            $values['setup_fee'] = round($fee, 2);
        }

        return $values;
    }

    /**
     * Whether a custom rhythm has its interval: from the preset
     * (already in $values) or already on the plan.
     *
     * @param array<string, mixed> $values
     */
    private static function hasInterval(array $values, ?ServicePlan $plan, string $field): bool
    {
        if (isset($values[$field])) {
            return true;
        }

        $current = (int) ($plan->$field ?? 0);

        return $current >= 1 && $current <= 365;
    }

    /**
     * Set the plan's end date from the preset's term, counted from
     * its start date. A plan with no start (one the assistant
     * created) starts today. A new draft is seeded with its
     * creation date as the end, and that seed, or any end on or
     * before the start, still counts as unset; an end date the
     * operator chose is left alone. The term ends the day before
     * the same date N months on (Apr 1 + 7 months = Oct 31). A
     * start date that month lacks (Jan 31 + 1 month) ends on the
     * last day of that month instead.
     */
    private static function applyTermMonths(
        ServicePlan $plan,
        Preset $preset,
        array &$filled,
        array &$reseeded
    ): void {
        $months = (int) ($preset->term_months ?? 0);
        if ($months < 1 || $months > Preset::MAX_TERM_MONTHS) {
            return;
        }

        if (empty($plan->start_date)) {
            $plan->start_date = current_time('Y-m-d');
            $filled[] = 'start_date';
        }

        $start = strtotime((string) $plan->start_date);
        if (!$start) {
            return;
        }

        $current = (string) ($plan->end_date ?? '');
        if (
            $current !== ''
            && strtotime($current) > $start
            && !$plan->holdsSeededDefault('end_date')
        ) {
            return;
        }

        $day  = (int) gmdate('j', $start);
        $date = new \DateTime(gmdate('Y-m-01', $start));
        $date->modify('+' . $months . ' months');

        $lastDay = (int) $date->format('t');
        $date->setDate((int) $date->format('Y'), (int) $date->format('n'), min($day, $lastDay));

        if ($day <= $lastDay) {
            $date->modify('-1 day');
        }

        $plan->end_date = $date->format('Y-m-d');

        if ($current === '') {
            $filled[] = 'end_date';
        } else {
            $reseeded[] = 'end_date';
        }
    }

    /**
     * A plan's term in whole months, for a preset captured from
     * it: start through end, rounded to the nearest month. Null for
     * any other record, or a plan whose end is not after its start
     * (a fresh draft's same-day seed).
     */
    private static function planTermMonths(AbstractProposal $proposal): ?int
    {
        if (
            !$proposal instanceof ServicePlan
            || empty($proposal->start_date)
            || empty($proposal->end_date)
        ) {
            return null;
        }

        $start = new \DateTime((string) $proposal->start_date);
        $after = (new \DateTime((string) $proposal->end_date))->modify('+1 day');

        if ($after <= $start) {
            return null;
        }

        $diff   = $start->diff($after);
        $months = $diff->y * 12 + $diff->m + ($diff->d >= 15 ? 1 : 0);

        return ($months >= 1 && $months <= Preset::MAX_TERM_MONTHS) ? $months : null;
    }

    /**
     * A plan's one_time billing (prepay the term) has no invoice
     * frequency, so it never lands on a preset's recurring column
     * where an invoice apply would choke on it.
     */
    private static function dropNonRecurringBillingCapture(Preset $preset): void
    {
        if (($preset->recurring_frequency ?? '') === ServicePlan::BILLING_ONE_TIME) {
            $preset->recurring_frequency = null;
        }
    }

    private static function applyDepositFields(
        AbstractProposal $proposal,
        Preset $preset,
        array &$filled
    ): void {
        $seeded = self::depositMatchesSeededDefaults($proposal);

        foreach (['deposit_amount', 'deposit_is_percent', 'deposit_due'] as $field) {
            $presetVal = $preset->$field ?? null;
            if ($presetVal === null || $presetVal === '') {
                continue;
            }

            if ($seeded || self::isEmpty($proposal->$field ?? null)) {
                $proposal->$field = $presetVal;
                $filled[] = $field;
            }
        }
    }

    /**
     * Whether the proposal's deposit trio still equals the
     * seeded Settings defaults. All three must match.
     */
    private static function depositMatchesSeededDefaults(AbstractProposal $proposal): bool
    {
        $type = Settings::string(SettingKeys::DEPOSIT_DEFAULT_TYPE, 'none');
        if ($type === 'none') {
            return false;
        }

        $amount = Settings::float(SettingKeys::DEPOSIT_DEFAULT_AMOUNT);
        if ($amount <= 0) {
            return false;
        }

        $due = Settings::string(SettingKeys::DEPOSIT_DEFAULT_DUE, 'immediately');

        return abs((float) ($proposal->deposit_amount ?? 0) - $amount) < 0.005
            && (int) ($proposal->deposit_is_percent ?? 0) === ($type === 'percent' ? 1 : 0)
            && (string) ($proposal->deposit_due ?? '') === $due;
    }

    /**
     * Copy preset line items into a proposal.
     *
     * @return int[] IDs of newly created proposal line items
     */
    private static function applyProposalLineItems(
        AbstractProposal $proposal,
        Preset $preset,
        string $mode = 'gap'
    ): array {
        $propRepo    = new ProposalLineItemRepository();
        $existing    = $propRepo->findByProposal((int) $proposal->id);
        $presetItems = (new PresetLineItemRepository())->findByPreset((int) $preset->id);

        if (empty($presetItems)) {
            return [];
        }

        // Resolve mode against existing items
        if (!empty($existing)) {
            if ($mode === 'gap' || $mode === 'skip') {
                return [];
            }
            if ($mode === 'replace') {
                foreach ($existing as $item) {
                    $propRepo->hardDelete((int) $item->id);
                }
            }
        }

        $createdIds = [];
        $sort = ($mode === 'append' && !empty($existing))
            ? self::maxSortOrder($existing) + 1
            : 0;

        foreach ($presetItems as $pItem) {
            $item = new ProposalLineItem();
            $item->proposal_id       = $proposal->id;
            $item->title             = $pItem->title;
            $item->description       = $pItem->description;
            $item->quantity          = $pItem->quantity;
            $item->rate              = $pItem->rate;
            $item->use_quantity_rate = $pItem->use_quantity_rate ? 1 : 0;
            $item->amount            = $pItem->computeAmount();
            $item->rate_basis        = self::lineBasisFor($proposal, $pItem->rate_basis ?: 'flat');
            $item->sort_order        = $sort++;
            $item->copyTaxFrom($pItem);

            if ($item->save()) {
                $createdIds[] = (int) $item->id;
            }
        }

        if (!empty($createdIds)) {
            ProposalService::recomputeTotals($proposal);
        }

        return $createdIds;
    }

    /**
     * A plan line never carries the flat basis: every plan line
     * bills each cycle, so a preset's flat line lands as the
     * per-period charge it acts as (ProposalLineItem::planRateBases()).
     * Every other proposal keeps the preset's basis.
     */
    private static function lineBasisFor(AbstractProposal $proposal, string $basis): string
    {
        return ($proposal instanceof ServicePlan && $basis === 'flat')
            ? 'per_period'
            : $basis;
    }

    // ================================================================
    // PRIVATE: Invoice specifics
    // ================================================================

    /**
     * Preset's invoice_due_preset maps to invoice.due_date_preset,
     * and due_date is computed via the standard preset -> days math
     * only when the invoice has no due date.
     */
    private static function applyInvoiceDueDatePreset(
        Invoice $invoice,
        Preset $preset,
        array &$filled
    ): void {
        $preval = trim((string) ($preset->invoice_due_preset ?? ''));
        if ($preval === '') {
            return;
        }

        if (self::isEmpty($invoice->due_date_preset ?? null)) {
            $invoice->due_date_preset = $preval;
            $filled[] = 'due_date_preset';
        }

        if (self::isEmpty($invoice->due_date ?? null) && $invoice->issue_date) {
            $due = InvoiceCreationService::computeDueDate($invoice->issue_date, $preval);
            if ($due) {
                $invoice->due_date = $due;
                $filled[] = 'due_date';
            }
        }
    }

    /**
     * Copy preset line items into an invoice.
     *
     * @return int[] IDs of newly created invoice line items
     */
    private static function applyInvoiceLineItems(
        Invoice $invoice,
        Preset $preset,
        string $mode = 'gap'
    ): array {
        $invRepo     = new InvoiceLineItemRepository();
        $existing    = $invRepo->findByInvoice((int) $invoice->id);
        $presetItems = (new PresetLineItemRepository())->findByPreset((int) $preset->id);

        if (empty($presetItems)) {
            return [];
        }

        if (!empty($existing)) {
            if ($mode === 'gap' || $mode === 'skip') {
                return [];
            }
            if ($mode === 'replace') {
                foreach ($existing as $item) {
                    $invRepo->hardDelete((int) $item->id);
                }
            }
        }

        $createdIds = [];
        $sort = ($mode === 'append' && !empty($existing))
            ? self::maxSortOrder($existing) + 1
            : 0;

        foreach ($presetItems as $pItem) {
            $item = new InvoiceLineItem();
            $item->invoice_id        = $invoice->id;
            $item->title             = $pItem->title;
            $item->description       = $pItem->description;
            $item->quantity          = $pItem->quantity;
            $item->rate              = $pItem->rate;
            $item->use_quantity_rate = $pItem->use_quantity_rate ? 1 : 0;
            $item->amount            = $pItem->computeAmount();
            $item->rate_basis        = $pItem->rate_basis ?: 'flat';
            $item->sort_order        = $sort++;
            $item->copyTaxFrom($pItem);

            if ($item->save()) {
                $createdIds[] = (int) $item->id;
            }
        }

        if (!empty($createdIds)) {
            InvoiceService::recomputeTotals($invoice);
            $fresh = Invoice::find($invoice->id);
            if ($fresh) {
                $invoice->total       = $fresh->total;
                $invoice->subtotal    = $fresh->subtotal;
                $invoice->tax_amount  = $fresh->tax_amount;
                $invoice->balance_due = $fresh->balance_due;
            }
        }

        return $createdIds;
    }

    // ================================================================
    // PRIVATE: Job specifics
    // ================================================================

    /**
     * Apply the Service-only fields only when target is a Service.
     * Project target silently skips these fields.
     *
     * A duration the Service validator rejects is dropped rather
     * than copied, the way planValuesFrom() drops an invalid
     * cadence: a preset written by SQL or the assistant skips the
     * editor's bounds, and every visit inherits the duration.
     */
    private static function applyServiceScheduleFields(
        AbstractJob $job,
        Preset $preset,
        array &$filled
    ): void {
        if ($job->type !== 'service') {
            return;
        }

        $fields = ['frequency', 'custom_interval_days', 'service_time',
                   'duration_hours'];

        foreach ($fields as $field) {
            $presetVal = $preset->$field ?? null;
            if ($presetVal === null || $presetVal === '') {
                continue;
            }

            if (!self::isEmpty($job->$field ?? null)) {
                continue;
            }

            if ($field === 'duration_hours') {
                $presetVal = $job->sanitizeField('duration_hours', $presetVal);

                if ($presetVal === null || $job->validateField('duration_hours', $presetVal) !== true) {
                    continue;
                }
            }

            $job->$field = $presetVal;
            $filled[] = $field;
        }
    }

    /**
     * Copy preset tasks into JobTask rows for project jobs.
     *
     * @return int[] IDs of newly created JobTask rows
     */
    private static function applyJobTasks(
        AbstractJob $job,
        Preset $preset,
        string $mode = 'gap'
    ): array {
        if ($job->type !== 'project') {
            return [];
        }

        $jobTaskRepo = new JobTaskRepository();
        $existing    = $jobTaskRepo->findByJob((int) $job->id);
        $presetTasks = (new PresetTaskRepository())->findByPreset((int) $preset->id);

        if (empty($presetTasks)) {
            return [];
        }

        if (!empty($existing)) {
            if ($mode === 'gap' || $mode === 'skip') {
                return [];
            }
            // Through the model, as undo() does, so the replaced
            // tasks' queued reminders and files go with them.
            if ($mode === 'replace') {
                foreach ($existing as $task) {
                    $task->forceDelete();
                }
            }
        }

        $createdIds = [];
        $sort = ($mode === 'append' && !empty($existing))
            ? self::maxSortOrder($existing) + 1
            : 0;

        foreach ($presetTasks as $pTask) {
            $task = new JobTask();
            $task->job_id      = $job->id;
            $task->title       = $pTask->title;
            $task->description = $pTask->description;
            $task->sort_order  = $sort++;

            if ($task->save()) {
                $createdIds[] = (int) $task->id;
            }
        }

        return $createdIds;
    }

    // ================================================================
    // PRIVATE: Capture helpers (Save as Preset)
    // ================================================================

    /**
     * Copy fields from record to preset using a mapping array.
     */
    private static function captureFields(
        AbstractModel $record,
        Preset $preset,
        array $fieldMap
    ): void {
        foreach ($fieldMap as $recordField => $presetField) {
            $val = $record->$recordField ?? null;
            if ($val !== null && $val !== '') {
                $preset->$presetField = $val;
            }
        }

        if (isset($fieldMap['tax_rate'])) {
            self::carryRateName($preset, $record);
        }
    }

    /**
     * A named rate rides with its percentage (CRM_V2.md, section
     * 11): wherever a tax_rate moves between a preset and a record,
     * the rate's key moves with it, and a percentage that names no
     * rate clears the key it lands on. The model then keeps the two
     * in step (DocumentTax::reconcile()).
     */
    private static function carryRateName(AbstractModel $to, AbstractModel $from): void
    {
        $to->tax_rate_ref = trim((string) ($from->tax_rate_ref ?? '')) ?: null;
    }

    /**
     * A capture map without the fields that hold no deliberate
     * value: a proposal field still equal to its seeded site
     * default, and a zero tax rate (the editor's "skip tax"). A
     * preset that copied the default of the day would otherwise
     * push it onto later records over their own defaults: a
     * quote's terms onto a plan, or terms the site has since
     * changed.
     *
     * @param  array<string, string> $map record field => preset field
     * @return array<string, string>
     */
    private static function captureMapFor(AbstractModel $record, array $map): array
    {
        foreach (array_keys($map) as $field) {
            $seeded = $record instanceof AbstractProposal && $record->holdsSeededDefault($field);
            $noTax  = $field === 'tax_rate' && (float) ($record->tax_rate ?? 0) <= 0;

            if ($seeded || $noTax) {
                unset($map[$field]);
            }
        }

        return $map;
    }

    /**
     * Convert proposal.expiry_date to preset.expiry_days
     * relative to the proposal's created_at date.
     */
    private static function captureExpiryDays(
        AbstractProposal $proposal,
        Preset $preset
    ): void {
        $expiryDate = $proposal->expiry_date ?? null;
        $createdAt  = $proposal->created_at ?? null;

        if (!$expiryDate || !$createdAt) {
            return;
        }

        $created = strtotime($createdAt);
        $expiry  = strtotime($expiryDate);
        if (!$created || !$expiry || $expiry <= $created) {
            return;
        }

        $days = (int) round(($expiry - $created) / 86400);
        if ($days > 0) {
            $preset->expiry_days = $days;
        }
    }

    /**
     * Copy proposal line items to preset line items.
     */
    private static function captureProposalLineItems(
        AbstractProposal $proposal,
        Preset $preset
    ): void {
        $items = (new ProposalLineItemRepository())->findByProposal((int) $proposal->id);
        $sort  = 0;

        foreach ($items as $src) {
            if (self::isBlankLineItem($src)) {
                continue;
            }

            $pItem = new PresetLineItem();
            $pItem->preset_id        = $preset->id;
            $pItem->title            = $src->title;
            $pItem->description      = $src->description;
            $pItem->quantity         = $src->quantity;
            $pItem->rate             = $src->rate;
            $pItem->use_quantity_rate = $src->use_quantity_rate ? 1 : 0;
            $pItem->amount           = $src->computeAmount();
            $pItem->rate_basis       = $src->rate_basis ?: 'flat';
            $pItem->sort_order       = $sort++;
            $pItem->copyTaxFrom($src);
            $pItem->save();
        }
    }

    /**
     * Copy invoice line items to preset line items.
     */
    private static function captureInvoiceLineItems(
        Invoice $invoice,
        Preset $preset
    ): void {
        $items = (new InvoiceLineItemRepository())->findByInvoice((int) $invoice->id);
        $sort  = 0;

        foreach ($items as $src) {
            if (self::isBlankLineItem($src)) {
                continue;
            }

            $pItem = new PresetLineItem();
            $pItem->preset_id        = $preset->id;
            $pItem->title            = $src->title;
            $pItem->description      = $src->description;
            $pItem->quantity         = $src->quantity;
            $pItem->rate             = $src->rate;
            $pItem->use_quantity_rate = $src->use_quantity_rate ? 1 : 0;
            $pItem->amount           = $src->computeAmount();
            $pItem->rate_basis       = $src->rate_basis ?: 'flat';
            $pItem->sort_order       = $sort++;
            $pItem->copyTaxFrom($src);
            $pItem->save();
        }
    }

    /**
     * Copy job tasks to preset tasks.
     */
    private static function captureJobTasks(AbstractJob $job, Preset $preset): void
    {
        $tasks = (new JobTaskRepository())->findByJob((int) $job->id);
        $sort  = 0;

        foreach ($tasks as $src) {
            $pTask = new PresetTask();
            $pTask->preset_id   = $preset->id;
            $pTask->title       = $src->title;
            $pTask->description = $src->description;
            $pTask->sort_order  = $sort++;
            $pTask->save();
        }
    }

    // ================================================================
    // PRIVATE: Merge helpers (Add to Existing Preset)
    // ================================================================

    /**
     * Gap-fill preset fields from a record's field map.
     *
     * @return string[] Preset field names that were filled
     */
    private static function mergeFields(
        AbstractModel $record,
        Preset $preset,
        array $fieldMap
    ): array {
        $added = [];

        foreach ($fieldMap as $recordField => $presetField) {
            $val = $record->$recordField ?? null;
            if ($val === null || $val === '') {
                continue;
            }

            if (self::isEmpty($preset->$presetField ?? null)) {
                $preset->$presetField = $val;
                $added[] = $presetField;
            }
        }

        if (in_array('tax_rate', $added, true)) {
            self::carryRateName($preset, $record);
        }

        return $added;
    }

    /**
     * Merge expiry_days from proposal into preset (gap-fill).
     */
    private static function mergeExpiryDays(
        AbstractProposal $proposal,
        Preset $preset
    ): bool {
        if (!self::isEmpty($preset->expiry_days ?? null)) {
            return false;
        }

        $expiryDate = $proposal->expiry_date ?? null;
        $createdAt  = $proposal->created_at ?? null;

        if (!$expiryDate || !$createdAt) {
            return false;
        }

        $created = strtotime($createdAt);
        $expiry  = strtotime($expiryDate);
        if (!$created || !$expiry || $expiry <= $created) {
            return false;
        }

        $days = (int) round(($expiry - $created) / 86400);
        if ($days > 0) {
            $preset->expiry_days = $days;
            return true;
        }

        return false;
    }

    /**
     * Append proposal line items to preset (always appends, never gap-fills).
     */
    private static function appendProposalLineItemsToPreset(
        AbstractProposal $proposal,
        Preset $preset
    ): int {
        $items    = (new ProposalLineItemRepository())->findByProposal((int) $proposal->id);
        $existing = (new PresetLineItemRepository())->findByPreset((int) $preset->id);
        $sort     = empty($existing) ? 0 : self::maxSortOrder($existing) + 1;
        $count    = 0;

        foreach ($items as $src) {
            if (self::isBlankLineItem($src)) {
                continue;
            }

            $pItem = new PresetLineItem();
            $pItem->preset_id        = $preset->id;
            $pItem->title            = $src->title;
            $pItem->description      = $src->description;
            $pItem->quantity         = $src->quantity;
            $pItem->rate             = $src->rate;
            $pItem->use_quantity_rate = $src->use_quantity_rate ? 1 : 0;
            $pItem->amount           = $src->computeAmount();
            $pItem->rate_basis       = $src->rate_basis ?: 'flat';
            $pItem->sort_order       = $sort++;
            $pItem->copyTaxFrom($src);

            if ($pItem->save()) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Append invoice line items to preset (always appends).
     */
    private static function appendInvoiceLineItemsToPreset(
        Invoice $invoice,
        Preset $preset
    ): int {
        $items    = (new InvoiceLineItemRepository())->findByInvoice((int) $invoice->id);
        $existing = (new PresetLineItemRepository())->findByPreset((int) $preset->id);
        $sort     = empty($existing) ? 0 : self::maxSortOrder($existing) + 1;
        $count    = 0;

        foreach ($items as $src) {
            if (self::isBlankLineItem($src)) {
                continue;
            }

            $pItem = new PresetLineItem();
            $pItem->preset_id        = $preset->id;
            $pItem->title            = $src->title;
            $pItem->description      = $src->description;
            $pItem->quantity         = $src->quantity;
            $pItem->rate             = $src->rate;
            $pItem->use_quantity_rate = $src->use_quantity_rate ? 1 : 0;
            $pItem->amount           = $src->computeAmount();
            $pItem->rate_basis       = $src->rate_basis ?: 'flat';
            $pItem->sort_order       = $sort++;
            $pItem->copyTaxFrom($src);

            if ($pItem->save()) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Append job tasks to preset tasks (always appends).
     */
    private static function appendJobTasksToPreset(
        AbstractJob $job,
        Preset $preset
    ): int {
        $tasks    = (new JobTaskRepository())->findByJob((int) $job->id);
        $existing = (new PresetTaskRepository())->findByPreset((int) $preset->id);
        $sort     = empty($existing) ? 0 : self::maxSortOrder($existing) + 1;
        $count    = 0;

        foreach ($tasks as $src) {
            $pTask = new PresetTask();
            $pTask->preset_id   = $preset->id;
            $pTask->title       = $src->title;
            $pTask->description = $src->description;
            $pTask->sort_order  = $sort++;

            if ($pTask->save()) {
                $count++;
            }
        }

        return $count;
    }
    
    public static function cleanEmptyLineItems(int $presetId): void
    {
        foreach (PresetLineItem::findByPreset($presetId) as $item) {
            if (
                empty(trim($item->title ?? ''))
                && empty(trim($item->description ?? ''))
                && (float) ($item->amount ?? 0) == 0
                && (float) ($item->rate ?? 0) == 0
                && (float) ($item->quantity ?? 0) == 0
            ) {
                $item->forceDelete();
            }
        }
    }

    public static function cleanEmptyTasks(int $presetId): void
    {
        foreach (PresetTask::findByPreset($presetId) as $task) {
            if (
                empty(trim($task->title ?? ''))
                && empty(trim($task->description ?? ''))
            ) {
                $task->forceDelete();
            }
        }
    }

    // ================================================================
    // PRIVATE: Utility
    // ================================================================

    /**
     * Get the highest sort_order from a collection of models.
     */
    private static function maxSortOrder(array $items): int
    {
        $max = 0;
        foreach ($items as $item) {
            $order = (int) ($item->sort_order ?? 0);
            if ($order > $max) {
                $max = $order;
            }
        }
        return $max;
    }

    /**
     * Detect blank/placeholder line items that shouldn't be captured.
     */
    private static function isBlankLineItem(AbstractModel $item): bool
    {
        return empty(trim($item->title ?? ''))
            && empty(trim($item->description ?? ''))
            && (float) ($item->amount ?? 0) == 0
            && (float) ($item->rate ?? 0) == 0;
    }

    // ================================================================
    // PRIVATE: Activity log
    // ================================================================

    private static function logApply(
        AbstractModel $record,
        Preset $preset,
        array $filled,
        int $lineItemCount,
        int $taskCount
    ): void {
        $parts = [];
        if (!empty($filled)) {
            $parts[] = implode(', ', $filled);
        }
        if ($lineItemCount > 0) {
            $parts[] = $lineItemCount . ' line items';
        }
        if ($taskCount > 0) {
            $parts[] = $taskCount . ' tasks';
        }

        $summary = empty($parts) ? 'no gaps to fill' : implode(', ', $parts);
        $name    = $preset->displayTitle();
        $desc    = "Applied preset '{$name}' -- filled: {$summary}";

        ActivityLog::recordAdmin(
            $record,
            ActivityLog::ACTION_PRESET_APPLIED,
            $desc,
            ['links' => self::recordLinks($record)]
        );
    }

    private static function logUndo(AbstractModel $record, string $presetName): void
    {
        ActivityLog::recordAdmin(
            $record,
            ActivityLog::ACTION_PRESET_UNDONE,
            "Undid preset '{$presetName}' application",
            ['links' => self::recordLinks($record)]
        );
    }

    /**
     * Build activity log links for any supported target type.
     */
    private static function recordLinks(AbstractModel $record): array
    {
        $client = isset($record->client_id) && $record->client_id
            ? AbstractClient::resolveById((int) $record->client_id)
            : null;

        if ($record instanceof AbstractProposal) {
            return ProposalService::proposalAndClientLinks($record, $client);
        }

        if ($record instanceof Invoice) {
            return InvoiceService::invoiceAndClientLinks($record, $client);
        }

        // Job (AbstractJob)
        $links = [];
        $ref   = $record->reference_number ?? (string) $record->id;
        $links[] = ActivityLog::link(
            'job',
            (int) $record->id,
            (string) $ref,
            ['job_type' => $record->type ?? 'project']
        );
        if ($client && $client->id) {
            $links[] = ActivityLog::link(
                'client',
                (int) $client->id,
                $client->title ?? 'Unknown',
                ['client_type' => $client->type ?? 'residential']
            );
        }
        return $links;
    }
}
