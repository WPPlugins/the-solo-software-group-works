<?php
// src/Model/Traits/HasCurrency.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\DiscountUtils;
use TSSG\Works\Utils\FormatUtils;

/**
 * Currency resolution and formatted display for document
 * models that carry a per-record currency column with
 * global default fallback.
 *
 * Used by: Invoice, AbstractProposal.
 *
 * AbstractClient has its own currency resolution with a
 * country-based fallback chain and does not use this trait.
 */
trait HasCurrency
{
    /**
     * Effective currency code: per-record override, then
     * global DEFAULT_CURRENCY setting, then USD.
     */
    public function effectiveCurrency(): string
    {
        if (!empty($this->currency)) {
            return strtoupper($this->currency);
        }

        return Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD');
    }

    public function formattedTotal(): string
    {
        return FormatUtils::currency($this->total, $this->effectiveCurrency());
    }

    /**
     * Computed effective discount in the document's own
     * currency. Resolves percent codes against the subtotal
     * so callers get a usable dollar amount.
     */
    public function effectiveDiscount(): float
    {
        return DiscountUtils::effective(
            (float) ($this->subtotal ?? 0),
            (float) ($this->discount_amount ?? 0),
            (bool) $this->discount_is_percent
        );
    }

    public function formattedDiscount(): string
    {
        return FormatUtils::currency(
            $this->effectiveDiscount(),
            $this->effectiveCurrency()
        );
    }
}
