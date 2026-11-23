<?php
// src/Components/SettingAmountField.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Amount input row for settings pages: the settings-flavored
 * sibling of AmountField. Renders the tssg-amount-field markup
 * (in-field $ / % symbol) as a form-table row with the input
 * carrying data-autosave-key.
 *
 * Fixed mode: pass mode="percent" or mode="flat" and omit
 * percentField; the symbol stays put. Toggle-driven: pass
 * percentField with the autosave key of the driving toggle and
 * setting-reveal.js swaps the symbol on change (percent,
 * percentage, or 1 show %, anything else shows $).
 *
 * hidden=true server-renders the row display:none so
 * reveal-wired rows do not flash before setting-reveal.js runs.
 * Extra attributes land on the <tr> (e.g. reveal wiring on a
 * wrapping tbody is preferred, but row-level classes pass here).
 *
 * managedAt is for a value another screen keeps (the tax rate
 * while an app keeps named rates, TaxRates::managedAt()): the
 * input is drawn read-only with no autosave wiring, and the
 * keeper's label, linked to where the value is changed, takes
 * the description's place.
 *
 * Usage:
 *   <x-tssg.setting-amount-field
 *       setting-key="tax_rate"
 *       label="Tax Rate"
 *       :value="$billingSettings['tax_rate']"
 *       mode="percent"
 *       description="Default tax rate applied to new documents." />
 */
class SettingAmountField extends Component
{
    public string  $settingKey;
    public string  $label;
    public mixed   $value;
    public string  $mode;
    public ?string $percentField;
    public ?string $description;
    public string  $placeholder;
    public bool    $hidden;

    /** @var array{label: string, url: string}|null */
    public ?array  $managedAt;

    public function __construct(
        string  $settingKey,
        string  $label,
        mixed   $value        = '',
        string  $mode         = 'flat',
        ?string $percentField = null,
        ?string $description  = null,
        string  $placeholder  = '0.00',
        bool    $hidden       = false,
        ?array  $managedAt    = null
    ) {
        $this->settingKey   = $settingKey;
        $this->label        = $label;
        $this->value        = $value;
        $this->mode         = $mode === 'percent' ? 'percent' : 'flat';
        $this->percentField = $percentField;
        $this->description  = $description;
        $this->placeholder  = $placeholder;
        $this->hidden       = $hidden;
        $this->managedAt    = $managedAt;
    }

    /**
     * Blank out a stored zero so the placeholder shows instead
     * of a hard 0.
     */
    public function displayValue(): string
    {
        if ((float) ($this->value ?? 0) == 0.0) {
            return '';
        }

        return (string) $this->value;
    }

    public function render(): string
    {
        return 'admin.components.setting-amount-field';
    }
}
