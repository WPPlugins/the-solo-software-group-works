<?php
// src/Contracts/DefaultTaxRates.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * Core's TaxRates: the one business rate the Billing tab stores
 * (SettingKeys::TAX_ENABLED, TAX_RATE), as a single unnamed rate
 * with no components. Apps::provider() registers it after every
 * app's provider, so it serves only where no app brings named
 * rates. A client's exemption is the CRM's own flag and stays
 * where the invoice editor reads it today, so rateForClient()
 * knows no override.
 */
final class DefaultTaxRates implements TaxRates
{
    private const RATE_ID = 1;

    public function rates(): array
    {
        if (!Settings::bool(SettingKeys::TAX_ENABLED, true)) {
            return [];
        }

        return [[
            'id'         => self::RATE_ID,
            'name'       => __('Sales tax', 'the-solo-software-group-works'),
            'percent'    => Settings::float(SettingKeys::TAX_RATE),
            'components' => [],
        ]];
    }

    public function defaultRateId(): ?int
    {
        return Settings::bool(SettingKeys::TAX_ENABLED, true) ? self::RATE_ID : null;
    }

    public function rateForClient(int $clientId): ?int
    {
        return null;
    }
}
