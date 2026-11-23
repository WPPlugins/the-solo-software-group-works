<?php
// src/Model/AbstractJob.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\Traits\HasReferenceNumber;
use TSSG\Works\Model\Traits\HasTitleOwnership;
use TSSG\Works\Crm\Repository\AbstractJobRepository;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\JobTaskRepository;
use TSSG\Works\Service\CalendarReconciler;
use TSSG\Works\Service\ScheduleReconciler;
use TSSG\Works\Crm\Traits\HasAddresses;
use TSSG\Works\Crm\Traits\NamesClientContact;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;

/**
 * Abstract Job -- shared base for Project and Service.
 *
 * Single DB table with a type discriminator. Handles status
 * transitions, cost tracker helpers, and jobsite address
 * via HasAddresses (seeded on create).
 *
 * Status lifecycle (shared enum, read differently per type):
 *   Project: inactive -> active (start date arrives) -> complete
 *            (marked by the owner). Past the due date it stays
 *            active and reads overdue, never auto-flipping.
 *   Service: inactive <-> active, driven entirely by billing. Set
 *            up a stream and it is active; stop billing or reach
 *            the contract end and it is inactive. Services never
 *            use complete.
 *   draft is a separate flag (graduation), not a status value, and
 *   overrides the displayed label while set.
 */
abstract class AbstractJob extends AbstractModel
{
    use HasAddresses;
    use HasDateFilter;
    use HasTitleOwnership;
    use HasReferenceNumber;
    use NamesClientContact;

    protected static string $uploadDir = 'jobs';

    /**
     * A job's hard delete takes its visits' and tasks' calendar
     * rows (and a project's own). Never its meetings': their job
     * key is SET NULL, so a meeting outlives its job.
     */
    protected static ?string $calendarParentColumn = 'job_id';

    /** Concrete subclasses set this */
    public const TYPE = '';

    /**
     * owner_type on a job's address rows: a project's and a
     * service's alike, since both live in the jobs table.
     */
    public const ADDRESS_OWNER_TYPE = 'job';

    // -- Status constants

    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_ACTIVE   = 'active';
    public const STATUS_COMPLETE = 'complete';

    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'title', 'client_id', 'contact_id', 'assigned_to',
            'description', 'proposal_id'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'description'          => 'plaintext',
            'start_date'           => 'date',
            'due_date'             => 'date',
            'suppress_log_reminder' => 'bool',
            'estimated_cost'       => 'money',
            'actual_cost'          => 'money',
            'client_id'            => 'fk',
            'contact_id'           => 'fk',
            'proposal_id'          => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'title'       => ['max_length' => 255],
            'description' => ['max_length' => 50000],
            'status' => [
                'in' => fn() => array_keys(self::statuses()),
                'in_message' => 'Please select a valid status.',
            ],
            'start_date' => ['date' => true, 'date_message' => 'Please enter a valid start date.'],
            'due_date'   => ['date' => true, 'date_message' => 'Please enter a valid due date.'],
        ];
    }

    /**
     * The lead a job made from a proposal starts with: its preparer
     * while they still hold CRM access (validateAssignedTo()'s rule,
     * since a preparer can since have been made a Servicer), else
     * the user converting it when they hold it, else none. A
     * client's acceptance has no current user, so it lands on none,
     * which a job may have. The field quote's owner is chosen the
     * same way (FieldActionService::quoteOwnerId()).
     */
    public static function leadFromPreparer(int $preparedBy): ?int
    {
        if ($preparedBy > 0 && Access::isCrmUser($preparedBy)) {
            return $preparedBy;
        }

        $current = get_current_user_id();

        return $current > 0 && Access::isCrmUser($current) ? $current : null;
    }

    // -- Validators

    /**
     * A lead needs the core tier. Leads stay core because a lead
     * may move visits and a Servicer may not (owner decisions,
     * 2026-09-25), so the picker offers crmUserOptions() and this
     * guards the paths that take an id directly. TeamRoleHandler
     * can still leave a former CRM User sitting here as lead;
     * Access::canActOn() denies that account, and this refuses
     * new ones. Blank is allowed: a job may have no lead.
     */
    protected function validateAssignedTo(mixed $value): true|ValidationError
    {
        $id = (int) ($value ?? 0);

        if ($id <= 0) {
            return true;
        }

        if (!Access::isCrmUser($id)) {
            return ValidationError::validation(
                field:   'assigned_to',
                message: 'A lead needs CRM User access or higher. Servicers can be assigned visits, not services.',
            );
        }

        return true;
    }

    // -- HasReferenceNumber config

    protected function referencePrefix(): string
    {
        return match ($this->type) {
            'project' => 'PROJ',
            'service' => 'SERV',
            default   => 'JOB',
        };
    }

    // -- Model label (STI type-aware)

    public function modelLabel(): string
    {
        return $this->typeLabel();
    }

    // -- Lookup

    /**
     * STI factory: instantiate the correct subclass from a
     * raw DB row.
     */
    public static function fromRow(array $row): static
    {
        return match ($row['type'] ?? '') {
            Service::TYPE => new Service($row),
            default       => new Project($row),
        };
    }

    public static function resolveById(?int $id): ?self
    {
        if (!$id) {
            return null;
        }

        $repo = Project::repo();
        if (!$repo) {
            return null;
        }

        $row = $repo->findActiveRawById($id);
        return $row ? self::fromRow($row) : null;
    }

    // -- HasAddresses config

    public function availableAddressRoles(): array
    {
        return ['jobsite'];
    }

    public function primaryAddressRole(): string
    {
        return 'jobsite';
    }

    public function addressOwnerType(): string
    {
        return self::ADDRESS_OWNER_TYPE;
    }

    /**
     * Seed a blank jobsite address on first insert so the
     * blade can render the block immediately.
     */
    protected function afterCreate(): void
    {
        $this->address($this->primaryAddressRole());
    }

    // -- Display helpers

    public function typeLabel(): string
    {
        return match ($this->type) {
            Project::TYPE => 'Project',
            Service::TYPE => 'Service',
            default       => ucfirst($this->type ?? ''),
        };
    }

    /**
     * Resolve the assigned user's display name.
     */
    public function assignedName(): string
    {
        $id = (int) ($this->assigned_to ?? 0);
        return $id > 0 ? $this->resolveAdminName($id) : '';
    }

    // -- Status helpers

    public static function statuses(): array
    {
        return [
            self::STATUS_INACTIVE => 'Inactive',
            self::STATUS_ACTIVE   => 'Active',
            self::STATUS_COMPLETE => 'Complete',
        ];
    }

    /**
     * Only a project can be marked complete, and only while it is
     * active. Services never complete; their lifecycle is billing.
     */
    public function canComplete(): bool
    {
        return $this->type === 'project'
            && $this->status === self::STATUS_ACTIVE;
    }

    public function isReadOnly(): bool
    {
        return $this->status === self::STATUS_COMPLETE;
    }

    /**
     * Whether this job can create a change order on its
     * linked proposal.
     */
    public function canCreateChangeOrder(): bool
    {
        if ($this->isReadOnly() || !$this->proposal_id) {
            return false;
        }

        $proposal = AbstractProposal::resolveById(
            (int) $this->proposal_id
        );

        if (!$proposal) {
            return false;
        }

        return $proposal->status === AbstractProposal::STATUS_ACCEPTED;
    }

    // -- Cost tracker helpers

    /**
     * Profit/loss: invoiced amount minus actual cost.
     * Returns null if either value is missing.
     */
    public function profitLoss(): ?float
    {
        $invoiced = $this->invoicedAmount();
        $actual   = $this->actual_cost;

        if ($invoiced === null || $actual === null) {
            return null;
        }

        return (float) $invoiced - (float) $actual;
    }

    /**
     * Cost variance: actual vs estimated.
     */
    public function costVariance(): ?float
    {
        if ($this->estimated_cost === null || $this->actual_cost === null) {
            return null;
        }

        return (float) $this->actual_cost - (float) $this->estimated_cost;
    }

    /**
     * Read the linked proposal's total.
     */
    public function proposedAmount(): ?float
    {
        if (!$this->proposal_id) {
            return null;
        }

        $proposal = AbstractProposal::resolveById(
            (int) $this->proposal_id
        );

        return $proposal ? (float) $proposal->total : null;
    }

    /**
     * Invoiced amount for this job. Resolves via Invoice
     * model wrapper for services; returns null for projects
     * (invoices link through proposals, not directly).
     */
    public function invoicedAmount(): ?float
    {
        if (!$this->id || $this->type !== Service::TYPE) {
            return null;
        }

        $invoice = Invoice::findByService((int) $this->id);
        return $invoice ? (float) $invoice->total : null;
    }

    public function formattedEstimatedCost(): string
    {
        return $this->estimated_cost !== null
            ? FormatUtils::currency($this->estimated_cost)
            : '';
    }

    public function formattedActualCost(): string
    {
        return $this->actual_cost !== null
            ? FormatUtils::currency($this->actual_cost)
            : '';
    }

    // -- Save (task calendar re-declare)

    /** Tasks per page when a lead change re-addresses their reminders. */
    private const TASK_REMINDER_PAGE = 200;

    /**
     * A task's calendar row carries its job's lead and client, so
     * a save that moves either re-declares the job's tasks. A job
     * with more of them than CalendarReconciler::FANOUT_LIMIT goes
     * onto the rebuild cursor instead of running in the request.
     * A task's due reminder goes to the lead as well, so a lead
     * change also re-addresses the queued ones, in the request
     * whatever the count, since the cursor converges calendar rows
     * only. Service::save() runs through here too; its visits are
     * re-declared, and their reminders re-addressed, there.
     */
    public function save(): bool
    {
        $original = $this->original;

        $saved = parent::save();
        if (!$saved || (int) $this->id <= 0 || empty($original)) {
            return $saved;
        }

        $leadMoved   = (string) ($original['assigned_to'] ?? '') !== (string) ($this->assigned_to ?? '');
        $clientMoved = (string) ($original['client_id'] ?? '') !== (string) ($this->client_id ?? '');

        if ($leadMoved || $clientMoved) {
            CalendarReconciler::redeclareChildren(JobTask::class, 'job_id', (int) $this->id);
        }

        if ($leadMoved) {
            self::reconcileTaskReminders((int) $this->id);
        }

        return $saved;
    }

    /**
     * Converge the due reminders of a job's tasks after its lead
     * changed (JobTask::resolveTaskAdmin() reads the lead afresh),
     * a page of reminding tasks at a time: a job holds few, and
     * reconcileMany() reads their queue rows in one query a page.
     * Without it the calendar would show the task as the new lead's
     * while the queued reminder still went to the old one.
     */
    private static function reconcileTaskReminders(int $jobId): void
    {
        if (!class_exists(ScheduleReconciler::class)) {
            return;
        }

        $repo  = new JobTaskRepository();
        $after = 0;

        do {
            $tasks = $repo->findRemindingByJob($jobId, $after, self::TASK_REMINDER_PAGE);
            if ($tasks === []) {
                return;
            }

            try {
                ScheduleReconciler::reconcileMany($tasks);
            } catch (\Throwable $e) {
                Log::debug('[ScheduleReconciler] ' . $e->getMessage());
            }

            $after = (int) $tasks[count($tasks) - 1]->id;
        } while (count($tasks) === self::TASK_REMINDER_PAGE);
    }

    // -- afterSave (title ownership flag reset)

    protected function afterSave(): void
    {
        $this->resetTitleOwnershipFlag();
    }

    // -- Draft promotion

    protected function meetsMinimumCriteria(): bool
    {
        return !empty($this->client_id);
    }

    /**
     * Whether this job has any tasks. Project presets fill a task list,
     * so this gates the apply-preset bar for projects.
     */
    public function hasTasks(): bool
    {
        if (!$this->id) {
            return false;
        }

        return count((new JobTaskRepository())->findByJob((int) $this->id)) > 0;
    }

    /**
     * Apply-preset bar retirement. A project preset fills tasks, so the
     * bar retires once tasks exist. A service preset only fills scalar
     * fields (no child collection), so its bar retires once the service
     * has graduated from draft and carries real content.
     */
    public function hasPresetableContent(): bool
    {
        if ($this->type === 'project') {
            return $this->hasTasks();
        }

        return !$this->isDraft();
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        // A new job's lead defaults to whoever creates it, but leads
        // stay core: a job created during a Servicer's request (an
        // in-person signature in the field) lands with no lead.
        if (!$this->id && !$this->assigned_to) {
            $current = get_current_user_id();
            $this->assigned_to = Access::isCrmUser($current) ? $current : null;
        }

        if (!$this->type && static::TYPE) {
            $this->type = static::TYPE;
        }

        if (empty($this->status)) {
            $this->attributes['status'] = self::STATUS_INACTIVE;
        }

        $this->applyTitleOwnership();

        // Generate reference number on first real save
        if (!$this->reference_number && !$this->isDraft()) {
            $this->reference_number = $this->generateReferenceNumber();
        }

        // A project activates the day its start date arrives; the
        // daily cron flips future-dated ones when they come due.
        // Services ignore dates here -- their active state is set by
        // the billing layer, so they rest at inactive until then.
        if ($this->type === 'project'
            && !$this->isDraft()
            && $this->status === self::STATUS_INACTIVE
            && !empty($this->start_date)
            && strtotime($this->start_date) <= strtotime(current_time('Y-m-d'))
        ) {
            $this->attributes['status'] = self::STATUS_ACTIVE;
        }
    }

    // -- Service schedule helpers

    public function frequencyLabel(): string
    {
        if ($this->frequency === 'custom' && $this->custom_interval_days) {
            return "Every {$this->custom_interval_days} days";
        }

        return match ($this->frequency) {
            'daily'     => 'Daily',
            'weekly'    => 'Weekly',
            'biweekly'  => 'Bi-weekly',
            'monthly'   => 'Monthly',
            'quarterly' => 'Quarterly',
            'annually'  => 'Annually',
            default     => '',
        };
    }

    public function formattedServiceTime(): string
    {
        if (!$this->service_time) {
            return '';
        }

        return gmdate('g:i A', strtotime($this->service_time));
    }

    // -- Jobsite convenience

    public function jobsiteAddress(): ?Address
    {
        return $this->address('jobsite');
    }

    // -- Filters

    public static function getAvailableFilters(): array
    {
        return [
            'status', 'type',
            'created_at_range', 'updated_at_range',
        ];
    }

    public static function types(): array
    {
        return [
            'project' => 'Project',
            'service' => 'Service',
        ];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status'           => static::statuses(),
            'type'             => static::types(),
            'created_at_range' => static::getDateRangeOptions(),
            'updated_at_range' => static::getDateRangeOptions(),
            default            => [],
        };
    }

    /** Admin edit URL, forked to the project or service page. */
    public function adminEditUrl(): string
    {
        $type = (string) ($this->type ?? '');
        if (!$this->id || ($type !== 'project' && $type !== 'service')) {
            return '';
        }

        return admin_url('admin.php?page=tssg-job-' . $type . '&id=' . $this->id);
    }

    // -- Leaving the trash

    /**
     * A trashed job that an invoice bills stays in the trash (CRM_V2.md
     * 23). The invoice's key to a job is SET NULL and core's daily
     * cleanup purges a trashed record after the retention window, so
     * the job would have been cleared from every invoice that billed
     * it a month later: each reading as changed at its next save, its
     * posting out of step, and every report naming what the job
     * earned by a number. The refusal is the Trash view's, where a
     * delete is for good; a live job answers nothing here and is
     * trashed as any record is.
     */
    public function deleteRefusal(): ?string
    {
        if (!$this->isDeleted()) {
            return null;
        }

        $invoices = $this->invoicesBilling();
        if ($invoices === 0) {
            return null;
        }

        return $this->displayTitle() . ' is billed on ' . $invoices . ($invoices === 1 ? ' invoice' : ' invoices')
            . ', so it stays in the trash. Restore it to work on it again.';
    }

    /**
     * The same rule where no one is asked: the daily cleanup of the
     * trash (CleanupSoftDeletedRecords) and any other caller keep a
     * job an invoice bills.
     */
    public function forceDelete(): bool
    {
        return $this->invoicesBilling() === 0 && parent::forceDelete();
    }

    private function invoicesBilling(): int
    {
        return (new InvoiceRepository())->countBilling((int) $this->id, (int) ($this->proposal_id ?? 0));
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return AbstractJobRepository::class;
    }
}
