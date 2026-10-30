<?php
// src/Components/DepositControl.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Deposit control for the proposal deposit section.
 *
 * One segmented toggle picks how the deposit is set:
 *   none    - no deposit; amount and due date collapse away
 *   flat    - fixed sum,   deposit_is_percent = 0
 *   percent - share of the total, deposit_is_percent = 1
 *
 * Percent is offered only where there is a total to take a share
 * of. A custom proposal is priced in its uploaded documents rather
 * than in line items, so it gets None and Flat.
 *
 * The mode is derived rather than stored, so it cannot disagree
 * with the columns every consumer already reads: an amount above
 * zero means there is a deposit, and the is_percent flag chooses
 * between the two live modes. That also gives "no deposit" an
 * explicit control instead of leaving it implied by an empty
 * amount field.
 *
 * The percent/flat input is the shared <x-tssg.amount-field>, so
 * the in-field symbol, height, and clear button match the discount
 * control exactly. deposit-control.js drives the mode, the
 * conversion between flat and percent, and the computed preview.
 *
 * Usage:
 *   <x-tssg.deposit-control :model="$model" />
 */
class DepositControl extends Component
{
    public mixed $model;

    public function __construct(mixed $model)
    {
        $this->model = $model;
    }

    /**
     * @return array<string, string> mode value => label
     */
    public function modeOptions(): array
    {
        $options = [
            'none' => 'None',
            'flat' => 'Flat ($)',
        ];

        if ($this->allowPercent()) {
            $options['percent'] = 'Percent (%)';
        }

        return $options;
    }

    /**
     * A percentage needs a running total, which only a line-item
     * document has.
     */
    public function allowPercent(): bool
    {
        return method_exists($this->model, 'requiresLineItems')
            && $this->model->requiresLineItems();
    }

    /**
     * Hint per mode, shown one at a time under the toggle. Keyed to
     * match modeOptions so the blade can pair them without knowing
     * what any given mode means.
     *
     * @return array<string, string>
     */
    public function modeHints(): array
    {
        $hints = [
            'none' => 'No deposit is collected. Add one to bill part of the '
                . 'total the moment the client accepts.',
            'flat' => 'A fixed sum, invoiced as soon as the client accepts.',
        ];

        if ($this->allowPercent()) {
            $hints['percent'] = 'A share of the proposal total, invoiced as '
                . 'soon as the client accepts.';
        }

        return $hints;
    }

    /**
     * Active mode derived from stored state.
     */
    public function mode(): string
    {
        if ((float) ($this->model->deposit_amount ?? 0) <= 0) {
            return 'none';
        }

        return ($this->model->deposit_is_percent ?? false) && $this->allowPercent()
            ? 'percent'
            : 'flat';
    }

    public function isMode(string $value): bool
    {
        return $this->mode() === $value;
    }

    public function hasDeposit(): bool
    {
        return $this->mode() !== 'none';
    }

    public function isPercent(): bool
    {
        return (bool) ($this->model->deposit_is_percent ?? false);
    }

    /**
     * @return array<string, string> due value => label
     */
    public function dueOptions(): array
    {
        return [
            'immediately' => 'Immediately on acceptance',
            'net3'        => 'Net 3 (3 days)',
            'net7'        => 'Net 7 (7 days)',
            'net14'       => 'Net 14 (14 days)',
        ];
    }

    /**
     * Due term restored when the admin turns a deposit back on,
     * since switching to No deposit clears the stored one. The
     * Billing default leads so the pair is never half-set.
     */
    public function defaultDue(): string
    {
        $due = Settings::string(SettingKeys::DEPOSIT_DEFAULT_DUE, '');

        return array_key_exists($due, $this->dueOptions())
            ? $due
            : 'immediately';
    }

    public function render(): string
    {
        return 'admin.components.deposit-control';
    }
}
