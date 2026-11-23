<?php
// src/Components/BalanceSummary.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Crm\Service\DocumentTax;
use TSSG\Works\Data\Currencies;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\DiscountUtils;
use TSSG\Works\Utils\FormatUtils;

/**
 * Shared totals grid for invoices and proposals.
 *
 * Renders an optional currency override, subtotal, the unified
 * discount control, an optional tax row, total, and optionally
 * payment-aware rows (amount paid, deposit applied, credits
 * applied, refunded, balance due).
 *
 * Two modes:
 *   edit - interactive controls (admin edit pages)
 *   view - read-only computed values (public pages, documents, previews)
 *
 * Edit mode delegates the discount_code / discount_amount /
 * discount_is_percent surface to <x-tssg.discount-control>, a
 * single segmented toggle covering promo code, percent, and
 * flat. The promo widget lives inside that control.
 *
 * All money formats through the record's effective currency so
 * a per-document override renders in the correct symbol.
 *
 * Two global settings gate optional rows:
 *   multi_currency_enabled - shows the currency override
 *   tax_enabled            - shows the tax row
 *
 * The tax row is one rate for the document (CRM_V2.md, section 11).
 * Where an app keeps named rates (TaxRates, through DocumentTax) the
 * row leads with a select, each rate by name with its percentage and
 * then Other, which shows the percentage field; with core's one
 * unnamed rate the row is the percentage field alone, as in 1.x. A
 * rate's name is this editor's and never a public document's, so
 * view mode prints the amount and no name.
 *
 * Usage (invoice edit):
 *   <x-tssg.balance-summary :model="$model" :show-payments="true"
 *       promo-target-type="invoice"
 *       :amount-refunded="$amountRefunded" :applied-credits="$appliedCredits" />
 *
 * Usage (proposal edit):
 *   <x-tssg.balance-summary :model="$model" promo-target-type="proposal" />
 *
 * Usage (public document):
 *   <x-tssg.balance-summary :model="$model" mode="view" :show-payments="true" />
 */
class BalanceSummary extends Component
{
    public mixed   $model;
    public string  $mode;
    public bool    $showPayments;
    public string  $promoTargetType;
    public string  $promoContext;
    public string  $promoPublicToken;
    public float   $amountRefunded;
    public float   $reopeningRefunds;
    public array   $creditOnAccount;
    public array   $appliedCredits;

    /** @var list<array{ref: string, label: string, percent: string}>|null read once per render */
    private ?array $namedRates = null;

    public function __construct(
        mixed  $model,
        string $mode             = 'edit',
        bool   $showPayments     = false,
        string $promoTargetType  = 'invoice',
        string $promoContext     = 'admin',
        string $promoPublicToken = '',
        float  $amountRefunded   = 0.0,
        float  $reopeningRefunds = 0.0,
        array  $appliedCredits   = [],
        array  $creditOnAccount  = []
    ) {
        $this->model            = $model;
        $this->mode             = $mode;
        $this->showPayments     = $showPayments;
        $this->promoTargetType  = $promoTargetType;
        $this->promoContext     = $promoContext;
        $this->promoPublicToken = $promoPublicToken;
        $this->amountRefunded   = $amountRefunded;
        $this->reopeningRefunds = $reopeningRefunds;
        $this->appliedCredits   = $appliedCredits;
        $this->creditOnAccount  = $creditOnAccount;
    }

    public function isEdit(): bool
    {
        return $this->mode === 'edit';
    }

    /**
     * Resolved currency code for the record. Falls back to the
     * company preference, then USD, via HasCurrency.
     */
    public function currencyCode(): ?string
    {
        return method_exists($this->model, 'effectiveCurrency')
            ? $this->model->effectiveCurrency()
            : null;
    }

    public function currencySymbol(): string
    {
        return FormatUtils::currencySymbol($this->currencyCode());
    }

    public function fmt(float|int|null $value): string
    {
        return FormatUtils::currency($value ?? 0, $this->currencyCode());
    }

    // -- Optional row gates

    public function multiCurrencyEnabled(): bool
    {
        return Settings::bool(SettingKeys::MULTI_CURRENCY_ENABLED, false);
    }

    public function taxEnabled(): bool
    {
        return DocumentTax::isEnabled();
    }

    // -- Tax rate selector (edit mode)

    /**
     * The named rates on offer, each with its percentage as the
     * field shows it; none with core's one unnamed rate.
     *
     * @return list<array{ref: string, label: string, percent: string}>
     */
    public function namedRates(): array
    {
        if ($this->namedRates !== null) {
            return $this->namedRates;
        }

        $this->namedRates = [];
        foreach (DocumentTax::namedRates() as $rate) {
            $this->namedRates[] = [
                'ref'     => $rate['ref'],
                'label'   => $rate['label'],
                'percent' => DocumentTax::plain($rate['percent']),
            ];
        }

        return $this->namedRates;
    }

    public function hasNamedRates(): bool
    {
        return $this->namedRates() !== [];
    }

    /**
     * The named rate the record holds, when it is one on offer; ''
     * is Other: a typed percentage, or a rate no longer offered,
     * whose percentage the field then shows.
     */
    public function selectedRateRef(): string
    {
        $ref = trim((string) ($this->model->tax_rate_ref ?? ''));

        foreach ($this->namedRates() as $rate) {
            if ($rate['ref'] === $ref) {
                return $ref;
            }
        }

        return '';
    }

    // -- Currency override field

    public function currencyOptions(): array
    {
        return Currencies::all();
    }

    public function currencyHeader(): string
    {
        return 'Use default -- ('
            . Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD')
            . ') --';
    }

    /**
     * Compute the effective discount for view mode display.
     */
    public function computedDiscount(): float
    {
        return DiscountUtils::effective(
            (float) ($this->model->subtotal ?? 0),
            (float) ($this->model->discount_amount ?? 0),
            (bool)  ($this->model->discount_is_percent ?? false)
        );
    }

    /**
     * Whether payment rows have any values to show.
     */
    public function hasPaymentData(): bool
    {
        return (float) ($this->model->amount_paid ?? 0) > 0
            || (float) ($this->model->deposit_applied ?? 0) > 0;
    }

    /**
     * Whether credit note data has values to show.
     */
    public function hasCreditsData(): bool
    {
        return (float) ($this->model->credits_applied ?? 0) > 0;
    }

    public function render(): string
    {
        return 'admin.components.balance-summary';
    }
}
