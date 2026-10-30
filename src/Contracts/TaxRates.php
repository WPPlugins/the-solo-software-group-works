<?php
// src/Contracts/TaxRates.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

/**
 * The named sales tax rates the invoice editor offers. The
 * direction is the reverse of BillingSource: the CRM consumes it,
 * Books provides it once installed (its agencies, components and
 * filing periods), and core carries DefaultTaxRates over the one
 * business rate the CRM stores, so an invoice on a site without
 * Books is taxed exactly as in 1.x. Apps::provider() returns the
 * first provider in app order and core's default last, so Books'
 * replaces the default by being present.
 */
interface TaxRates
{
    /**
     * Named rates with their components, for the editor's one
     * selector.
     *
     * @return list<array{id: int, name: string, percent: float, components: list<array{agency: string, percent: float}>}>
     */
    public function rates(): array;

    /** The business default, or null when tax is off. */
    public function defaultRateId(): ?int;

    /** A client's override, or null for the default. */
    public function rateForClient(int $clientId): ?int;
}
