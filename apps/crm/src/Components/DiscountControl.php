<?php
// src/Components/DiscountControl.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Utils\DiscountUtils;
use TSSG\Works\Utils\FormatUtils;

/**
 * Unified discount control for the edit-mode totals grid.
 *
 * One green segmented toggle picks the discount source:
 *   promo   - the DiscountCodeApply widget
 *   percent - manual amount, discount_is_percent = 1
 *   flat    - manual amount, discount_is_percent = 0
 *
 * The three sources share the discount_code / discount_amount /
 * discount_is_percent columns, so the active mode is derived,
 * not stored: a code means promo, otherwise the is_percent flag
 * chooses percent or flat.
 *
 * Deposit invoices drop the promo source: the code already
 * discounted the proposal the deposit derives from, so a code on
 * the deposit would double-dip. Manual percent/flat stay.
 *
 * The whole control is collapsed behind an "Add a discount"
 * link (the field-toggle pattern) and only expands when clicked
 * or when the record already carries a discount.
 *
 * The percent/flat input is the shared <x-tssg.amount-field>, so
 * the in-field $ / % symbol, height, and clear button match the
 * proposal deposit exactly. discount-control.js drives the mode,
 * the conversion, and the promo coordination; totals-core paints
 * the resulting discount.
 */
class DiscountControl extends Component
{
    public mixed  $model;
    public string $targetType;
    public string $context;
    public string $publicToken;

    public function __construct(
        mixed  $model,
        string $targetType  = 'invoice',
        string $context     = 'admin',
        string $publicToken = ''
    ) {
        $this->model       = $model;
        $this->targetType  = $targetType;
        $this->context     = $context;
        $this->publicToken = $publicToken;
    }

    /**
     * Promo codes never land on deposit invoices; the proposal
     * discount already flowed into the deposit's derived amount.
     * Service plans drop them too: a plan's discount copies onto
     * the recurring source and every generated bill, which is not
     * what a one-time code means. Manual percent/flat stay, as a
     * deliberate ongoing discount on the agreement.
     *
     * Promo codes belong to Campaigns, so a license without them
     * has no codes to apply and the segment is not offered.
     */
    public function allowPromo(): bool
    {
        if (!Access::allows(Access::FEATURE_CAMPAIGNS)) {
            return false;
        }

        if ($this->model instanceof ServicePlan) {
            return false;
        }

        return !($this->model instanceof Invoice && $this->model->isDeposit());
    }

    /**
     * @return array<string, string> mode value => label
     */
    public function modeOptions(): array
    {
        $options = [
            'promo'   => 'Promo code',
            'percent' => 'Percent',
            'flat'    => 'Flat',
        ];

        if (!$this->allowPromo()) {
            unset($options['promo']);
        }

        return $options;
    }

    /**
     * Active mode derived from stored state.
     */
    public function mode(): string
    {
        if (
            $this->allowPromo()
            && !empty(trim((string) ($this->model->discount_code ?? '')))
        ) {
            return 'promo';
        }

        return ($this->model->discount_is_percent ?? false) ? 'percent' : 'flat';
    }

    public function isMode(string $value): bool
    {
        return $this->mode() === $value;
    }

    public function isPercent(): bool
    {
        return (bool) ($this->model->discount_is_percent ?? false);
    }

    /**
     * Whether the record already has a discount, so the control
     * renders expanded instead of collapsed behind the link.
     */
    public function hasDiscount(): bool
    {
        return !empty(trim((string) ($this->model->discount_code ?? '')))
            || (float) ($this->model->discount_amount ?? 0) > 0;
    }

    public function currency(): ?string
    {
        return method_exists($this->model, 'effectiveCurrency')
            ? $this->model->effectiveCurrency()
            : null;
    }

    /**
     * Effective discount for the initial manual-mode display.
     * Empty when there is no discount; the accounting parens are
     * painted by CSS. totals-core keeps this in sync afterward.
     */
    public function computedFormatted(): string
    {
        $amount = DiscountUtils::effective(
            (float) ($this->model->subtotal ?? 0),
            (float) ($this->model->discount_amount ?? 0),
            (bool)  ($this->model->discount_is_percent ?? false)
        );

        if ($amount <= 0) {
            return '';
        }

        return FormatUtils::currency($amount, $this->currency());
    }

    public function render(): string
    {
        return 'admin.components.discount-control';
    }
}
