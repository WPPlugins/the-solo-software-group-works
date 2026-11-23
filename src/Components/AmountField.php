<?php
// src/Components/AmountField.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Currency / percent amount input with an in-field symbol.
 *
 * Shows a leading "$" in flat mode or a trailing "%" in percent
 * mode. The active symbol normally follows a toggle named in
 * percent-field, swapped live by amount-field.js.
 *
 * Pass fixed="percent" (or "flat") to lock the symbol with no
 * toggle - used by the tax rate input, which is always a percent.
 * In fixed mode percent-field is ignored.
 *
 * Usage:
 *   <x-tssg.amount-field :model="$invoice"
 *       name="deposit_amount"
 *       percent-field="deposit_is_percent"
 *       label="Deposit Amount" />
 *
 *   <x-tssg.amount-field :model="$invoice"
 *       name="tax_rate"
 *       fixed="percent"
 *       label="" />
 *
 * Custom markup (not <x-tssg.field>) so the symbols sit inside
 * .field-input-wrap with the auto-injected clear button.
 */
class AmountField extends Component
{
    public mixed   $model;
    public string  $name;
    public string  $percentField;
    public string  $label;
    public bool    $required;
    public ?string $hint;
    public string  $placeholder;
    public ?string $fixed;

    public function __construct(
        mixed   $model,
        string  $name,
        string  $percentField = '',
        ?string $label        = null,
        bool    $required     = false,
        ?string $hint         = null,
        string  $placeholder  = '0.00',
        ?string $fixed        = null
    ) {
        $this->model        = $model;
        $this->name         = $name;
        $this->percentField = $percentField;
        $this->label        = $label ?? ucfirst(str_replace('_', ' ', $name));
        $this->required     = $required;
        $this->hint         = $hint;
        $this->placeholder  = $placeholder;
        $this->fixed        = $fixed;
    }

    public function isFixed(): bool
    {
        return $this->fixed === 'percent' || $this->fixed === 'flat';
    }

    /**
     * Initial symbol mode. Fixed mode wins; otherwise read the
     * toggle, accepting both boolean (1/0) and string
     * ('percent'/'flat') representations.
     */
    public function dataType(): string
    {
        if ($this->isFixed()) {
            return $this->fixed;
        }

        $value = (string) ($this->model->{$this->percentField} ?? '');

        return in_array($value, ['1', 'percent'], true) ? 'percent' : 'flat';
    }

    public function inputId(): string
    {
        return 'tssg-amount-' . $this->name;
    }

    /**
     * A stored zero renders blank so the field shows its
     * placeholder and accepts input without backspacing, matching
     * how an unset line-item rate renders. An empty string is
     * saved back as 0, so nothing is lost.
     */
    public function value(): string
    {
        $raw = $this->model->{$this->name} ?? '';

        if ($raw === '' || (float) $raw == 0.0) {
            return '';
        }

        // A percentage is stored to four decimals; the zeros past
        // the second are dropped, so 9.0000 reads 9.00 and 8.3750
        // reads 8.375.
        if ($this->dataType() === 'percent') {
            return (string) preg_replace('/(\.\d{2}\d*?)0+$/', '$1', (string) $raw);
        }

        return (string) $raw;
    }

    public function render(): string
    {
        return 'admin.components.amount-field';
    }
}
