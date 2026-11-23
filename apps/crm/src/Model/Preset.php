<?php
// src/Model/Preset.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\PresetRepository;
use TSSG\Works\Crm\Service\DocumentTax;
use TSSG\Works\Crm\Traits\NamesTaxRate;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;

/**
 * Preset model.
 *
 * Reusable field template for proposals, jobs, and invoices.
 * One record holds a title template plus five optional
 * sections: Common, Proposal, Job, Invoice, Service Plan.
 * Empty sections are skipped on apply.
 *
 * A service plan reads its work rhythm from the Job section's
 * frequency, its billing rhythm from the Invoice section's
 * recurring_frequency, and the rest of its agreement terms from
 * the plan columns (PLAN_FIELDS).
 *
 * Snapshot semantics: applying a preset is a one-time copy.
 * Editing a preset never mutates records built from it.
 */
class Preset extends AbstractModel
{
    use HasDateFilter;
    use NamesTaxRate;

    /** Tokens supported in v1 title templates */
    public const TOKENS = [
        '{client_name}',
        '{today}',
        '{month}',
        '{year}',
        '{service_title}',
    ];

    /**
     * Columns only a service plan reads. Any of them set marks
     * the preset as built for plans (isServicePlanPreset()).
     */
    public const PLAN_FIELDS = [
        'billing_interval_days', 'billing_timing', 'billing_method',
        'setup_fee', 'term_months',
    ];

    /** Longest term a preset can name, in months. */
    public const MAX_TERM_MONTHS = 120;

    /**
     * A page of presets' line figures, read once for the Library's
     * Lines and Total cells (seedLineFigures()).
     *
     * @var array<int, array{lines: int, total: string}|null>
     */
    private static array $seededLineFigures = [];

    // -- Display title uses 'name' field

    protected function displayTitleField(): string
    {
        return 'name';
    }

    public function modelLabel(): string
    {
        return 'Preset';
    }

    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'name', 'admin_note', 'is_priority', 'title_template',
            'description', 'personal_note', 'terms_override',
            'tax_rate', 'tax_rate_ref', 'deposit_amount', 'deposit_is_percent',
            'deposit_due', 'expiry_days', 'expiry_reminder_days',
            'followup_days', 'job_type', 'frequency',
            'custom_interval_days', 'service_time', 'duration_hours',
            'invoice_due_preset', 'recurring_frequency',
            'billing_interval_days', 'billing_timing', 'billing_method',
            'setup_fee', 'term_months',
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'name'               => 'text',
            'admin_note'         => 'plaintext',
            'description'        => 'plaintext',
            'title_template'     => 'text',
            'personal_note'      => 'plaintext',
            'terms_override'     => 'html',
            'is_priority'        => 'bool',
            'deposit_is_percent' => 'nullable_bool',
            'deposit_amount'     => 'money',
            'created_by'         => 'fk',
            'expiry_days'        => 'positive_int',
            'expiry_reminder_days' => 'positive_int',
            'followup_days'      => 'positive_int',
            'custom_interval_days' => 'positive_int',
            'billing_interval_days' => 'positive_int',
            'billing_timing'     => 'text',
            'billing_method'     => 'text',
            'setup_fee'          => 'money',
            'term_months'        => 'positive_int',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'name'           => ['max_length' => 150],
            'admin_note'     => ['max_length' => 500],
            'title_template' => ['max_length' => 255],
            'tax_rate' => [
                'min_value' => 0,
                'max_value' => 100,
                'range_message' => 'Tax rate must be between 0 and 100 (e.g. 8.25 for 8.25%).',
            ],
            'job_type' => [
                'in' => fn() => ['project', 'service'],
                'in_message' => 'Job type must be project or service.',
            ],
            'frequency' => [
                'in' => fn() => array_keys(Service::frequencies()),
                'in_message' => 'Please select a valid frequency.',
            ],
            'custom_interval_days' => [
                'min_value' => 1,
                'max_value' => 365,
                'range_message' => 'Custom interval must be between 1 and 365 days.',
            ],
            // Copied onto a service, so it holds the service's range.
            'duration_hours' => [
                'min_value' => ServiceVisit::MIN_DURATION_HOURS,
                'max_value' => ServiceVisit::MAX_DURATION_HOURS,
                'range_message' => 'Duration must be between 15 minutes and 24 hours.',
            ],
            'recurring_frequency' => [
                'in' => fn() => array_keys(Invoice::frequencies()),
                'in_message' => 'Please select a valid recurring frequency.',
            ],
            'billing_interval_days' => [
                'min_value' => 1,
                'max_value' => 365,
                'range_message' => 'Billing interval must be between 1 and 365 days.',
            ],
            'billing_timing' => [
                'in' => fn() => array_keys(ServicePlan::billingTimings()),
                'in_message' => 'Please select a valid billing timing.',
            ],
            'billing_method' => [
                'in' => fn() => array_keys(ServicePlan::billingMethods()),
                'in_message' => 'Please select a valid billing method.',
            ],
            'setup_fee' => [
                'min_value' => 0,
                'range_message' => 'Setup fee cannot be negative.',
            ],
            'term_months' => [
                'min_value' => 1,
                'max_value' => self::MAX_TERM_MONTHS,
                'range_message' => 'Term must be between 1 and ' . self::MAX_TERM_MONTHS . ' months.',
            ],
        ];
    }

    // -- Display helpers

    public function isPriority(): bool
    {
        return (bool) ($this->is_priority ?? false);
    }

    /**
     * Built for service plans: it sets a plan-only value a plan
     * would actually take (a setup fee above zero, a term, a
     * billing timing or method), or it carries both rhythms (work
     * and billing), which only a plan reads together. A billing
     * interval alone does not count: a custom recurring invoice
     * uses it too.
     */
    public function isServicePlanPreset(): bool
    {
        $term = (int) ($this->term_months ?? 0);

        return (float) ($this->setup_fee ?? 0) > 0
            || ($term >= 1 && $term <= self::MAX_TERM_MONTHS)
            || array_key_exists((string) ($this->billing_timing ?? ''), ServicePlan::billingTimings())
            || array_key_exists((string) ($this->billing_method ?? ''), ServicePlan::billingMethods())
            || (!empty($this->frequency) && !empty($this->recurring_frequency));
    }

    /** Sets a work rhythm or a billing rhythm. */
    public function carriesCadence(): bool
    {
        return !empty($this->frequency) || !empty($this->recurring_frequency);
    }

    public function lineItems(): array
    {
        if (!$this->id) {
            return [];
        }

        return PresetLineItem::repo()
            ?->findByPreset($this->id) ?? [];
    }

    public function tasks(): array
    {
        if (!$this->id) {
            return [];
        }

        return PresetTask::repo()
            ?->findByPreset($this->id) ?? [];
    }

    // -- The Library's Lines and Total cells

    /**
     * Seed a page of rows in one grouped read; a preset with no line
     * is seeded null so its row draws without asking again.
     *
     * @param array<int, array{lines: int, total: string}> $figures preset id => its figures
     * @param int[] $ids every id on the page
     */
    public static function seedLineFigures(array $figures, array $ids = []): void
    {
        foreach ($ids as $id) {
            self::$seededLineFigures[(int) $id] = null;
        }
        foreach ($figures as $id => $row) {
            self::$seededLineFigures[(int) $id] = $row;
        }
    }

    /** @return array{lines: int, total: string}|null the preset's line figures, or null for a preset with no line */
    private function lineFigures(): ?array
    {
        $id = (int) $this->id;
        if ($id <= 0) {
            return null;
        }

        if (!array_key_exists($id, self::$seededLineFigures)) {
            self::$seededLineFigures[$id] = PresetLineItem::repo()?->figuresByPresets([$id])[$id] ?? null;
        }

        return self::$seededLineFigures[$id];
    }

    /** '3 lines', '1 line', or 'None' for a preset that fills fields alone. */
    public function linesLabel(): string
    {
        $lines = (int) ($this->lineFigures()['lines'] ?? 0);

        return match ($lines) {
            0       => 'None',
            1       => '1 line',
            default => $lines . ' lines',
        };
    }

    /** What the preset's lines come to before tax, or '' for a preset with none. */
    public function linesTotalLabel(): string
    {
        $figures = $this->lineFigures();

        return $figures === null ? '' : FormatUtils::currency((float) $figures['total']);
    }

    public function lastUsedLabel(): string
    {
        if (!$this->last_used_at) {
            return 'Never';
        }

        // Both ends on the site's clock, the one last_used_at is
        // written on; against time() the answer ran off by the
        // site's offset.
        return human_time_diff(strtotime($this->last_used_at), strtotime(current_time('mysql')))
            . ' ago';
    }

    public function creatorName(): string
    {
        $id = (int) ($this->created_by ?? 0);
        return $id > 0 ? $this->resolveAdminName($id) : '';
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->id && !$this->created_by) {
            $this->created_by = get_current_user_id() ?: null;
        }

        // A named rate brings its percentage and a typed percentage
        // drops the name, as on a document (DocumentTax).
        DocumentTax::reconcile($this, true);
    }

    // -- Draft promotion (presets have no draft tab; always promote)

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Sanitizer overrides (domain-specific)

    protected function sanitizeServiceTime(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return $v === '' ? null : $v;
    }

    protected function sanitizeDurationHours(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $clean = preg_replace('/[^\d.]/', '', (string) $value);
        return $clean === '' ? null : round((float) $clean, 2);
    }

    // -- Filter metadata

    public static function getAvailableFilters(): array
    {
        return [
            'created_at_range',
            'updated_at_range',
        ];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'created_at_range' => static::getDateRangeOptions(),
            'updated_at_range' => static::getDateRangeOptions(),
            default            => [],
        };
    }

    //** Admin edit URL for this preset. */
    public function adminEditUrl(): string
    {
        if (!$this->id) {
            return '';
        }

        return admin_url('admin.php?page=tssg-preset-edit&id=' . $this->id);
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return PresetRepository::class;
    }
}
