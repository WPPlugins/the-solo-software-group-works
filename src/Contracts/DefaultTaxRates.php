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
 * with an empty ref and no components. Apps::provider() registers
 * it after every app's provider, so it serves only where no app
 * brings named rates. A client's exemption is the CRM's own flag
 * and stays where the invoice editor reads it, so rateForClient()
 * knows no override, and the Billing tab keeps its field, so
 * managedAt() answers null.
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
            'ref'        => '',
            'name'       => __('Sales tax', 'the-solo-software-group-works'),
            'percent'    => self::percent(),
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

    public function managedAt(): ?array
    {
        return null;
    }

    /**
     * The Billing percentage as a four-decimal string, read as text
     * so no float is made of it; anything that is not a percentage
     * between 0 and 100 reads as none.
     */
    private static function percent(): string
    {
        $raw = trim(Settings::string(SettingKeys::TAX_RATE, '0'));
        if (!preg_match('/^(\d{1,3})(?:\.(\d{1,4}))?\d*$/', $raw, $m) || (int) $m[1] > 100) {
            return '0.0000';
        }

        return (int) $m[1] . '.' . str_pad($m[2] ?? '', 4, '0');
    }
}
