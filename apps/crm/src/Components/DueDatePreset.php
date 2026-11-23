<?php
// src/Components/DueDatePreset.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Due date preset dropdown with auto-computed date.
 *
 * Renders a preset selector (Due on Receipt, Net 7/14/30/60,
 * Custom) alongside a date picker. The preset computes
 * due_date from issue_date + N days and shows it in the hint;
 * Custom shows the raw date picker. JS handles live
 * computation; controller resolves the initial preset from
 * the stored due_date.
 *
 * A due date before the issue date is kept, and a line under the
 * control says so (Invoice::dueBeforeIssue()). invoice.js keeps
 * the line in step as either date is saved.
 *
 * Usage:
 *   <x-tssg.due-date-preset
 *       :model="$model"
 *       :preset="$dueDatePreset"
 *   />
 */
class DueDatePreset extends Component
{
    public mixed $model;
    public string $preset;

    /**
     * Preset options with their day offsets.
     * 'receipt' = 0 days (due_date = issue_date).
     */
    public const PRESETS = [
        ''        => 'Select Due Date',
        'receipt' => 'Due on Receipt',
        '7'       => 'Net 7',
        '14'      => 'Net 14',
        '30'      => 'Net 30',
        '60'      => 'Net 60',
        'custom'  => 'Custom Date',
    ];

    public function __construct(
        mixed  $model,
        string $preset = ''
    ) {
        $this->model  = $model;
        $this->preset = $preset;
    }

    public static function defaultPreset(): string
    {
        return Settings::string(
            SettingKeys::DEFAULT_DUE_DATE_PRESET,
            '30'
        );
    }

    /**
     * Determine which preset matches a model's current state.
     * Stored preset wins; otherwise computed from issue/due diff.
     *
     * @return string Preset key
     */
    public static function resolvePreset(mixed $model): string
    {
        if (!empty($model->due_date_preset)) {
            return $model->due_date_preset;
        }

        if (!$model->due_date) {
            return '';
        }

        if (!$model->issue_date) {
            return 'custom';
        }

        $issue = new \DateTime($model->issue_date);
        $due   = new \DateTime($model->due_date);
        $diff  = (int) $issue->diff($due)->format('%r%a');

        if ($diff === 0) {
            return 'receipt';
        }

        if (in_array($diff, [7, 14, 30, 60], true)) {
            return (string) $diff;
        }

        return 'custom';
    }

    public function presets(): array
    {
        return self::PRESETS;
    }

    public function formattedDueDate(): string
    {
        if (!$this->model->due_date) {
            return '';
        }

        return gmdate('F j, Y', strtotime($this->model->due_date));
    }

    // -- State flags consumed by the blade

    public function hasDate(): bool
    {
        return !empty($this->model->due_date);
    }

    public function isCustom(): bool
    {
        return $this->preset === 'custom';
    }

    public function dueBeforeIssue(): bool
    {
        return method_exists($this->model, 'dueBeforeIssue') && $this->model->dueBeforeIssue();
    }

    public function render(): string
    {
        return 'admin.components.due-date-preset';
    }
}
