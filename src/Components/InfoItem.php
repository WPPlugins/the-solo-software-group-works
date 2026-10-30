<?php
// src/Components/InfoItem.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Utils\FormatUtils;

/**
 * Single label + value pair inside an info grid.
 *
 * Supports text, badge, date, code, and currency display types.
 * Automatically hides when value is null or empty string.
 * Date type calls FormatUtils::date() so templates never need
 * raw gmdate() + strtotime() calls.
 *
 * Currency type accepts an optional ISO code so a record with a
 * currency override renders in the correct symbol. A valueId
 * gives the value element a stable hook for live updates (e.g.
 * totals repaint after a discount or currency change).
 *
 * Usage:
 *   <x-tssg.info-item label="Status" type="badge"
 *       badge-class="tssg-badge-active" value="Active" />
 *   <x-tssg.info-item label="Created" type="date"
 *       :value="$model->created_at" />
 *   <x-tssg.info-item label="Total" type="currency"
 *       :value="$model->total" :currency="$model->effectiveCurrency()"
 *       value-id="tssg-info-total" />
 *   <x-tssg.info-item label="Slug" type="code"
 *       :value="$model->slug" :full-width="true" />
 *   <x-tssg.info-item label="Client" :value="$name"
 *       :link="$clientEditUrl" />
 *
 * A non-empty link wraps the rendered value in an anchor. An
 * empty link renders the value plain, so callers can pass a
 * possibly-empty URL without branching in the template.
 */
class InfoItem extends Component
{
    public string  $label;
    public mixed   $value;
    public string  $type;
    public string  $badgeClass;
    public bool    $fullWidth;
    public bool    $dangerIf;
    public ?string $currency;
    public string  $valueId;
    public string  $link;

    public function __construct(
        string  $label,
        mixed   $value      = null,
        string  $type       = 'text',
        string  $badgeClass = '',
        bool    $fullWidth  = false,
        bool    $dangerIf   = false,
        ?string $currency   = null,
        string  $valueId    = '',
        string  $link       = ''
    ) {
        $this->label      = $label;
        $this->value      = $value;
        $this->type       = $type;
        $this->badgeClass = $badgeClass;
        $this->fullWidth  = $fullWidth;
        $this->dangerIf   = $dangerIf;
        $this->currency   = $currency;
        $this->valueId    = $valueId;
        $this->link       = $link;
    }

    /**
     * Whether this item should render.
     * Null or empty string values are hidden automatically.
     */
    public function shouldRender(): bool
    {
        return $this->value !== null && $this->value !== '';
    }

    public function hasLink(): bool
    {
        return trim($this->link) !== '';
    }

    /**
     * Formatted display value for date type.
     */
    public function formattedDate(string $format = 'M j, Y'): string
    {
        return FormatUtils::date($this->value, $format);
    }

    /**
     * Formatted display value for currency type. Uses the
     * provided code when set, otherwise the settings default.
     */
    public function formattedCurrency(): string
    {
        return FormatUtils::currency($this->value, $this->currency);
    }

    public function render(): string
    {
        return 'admin.components.info-item';
    }
}
