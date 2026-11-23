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
 *
 * A rate's ref is the stable key the CRM stores on documents, lines
 * and clients, empty on core's one unnamed rate. A percentage is a
 * four-decimal string, never a float, so 8.375 is charged as
 * written. A rate's name is the admin editor's alone: no public
 * template, stock notifier or merge tag asks this contract.
 */
interface TaxRates
{
    /**
     * Named rates with their components, for the editor's one
     * selector.
     *
     * @return list<array{id: int, ref: string, name: string, percent: string, components: list<array{agency: string, name: string, percent: string}>}>
     */
    public function rates(): array;

    /** The business default, or null when tax is off. */
    public function defaultRateId(): ?int;

    /** A client's own rate, or null for the default. */
    public function rateForClient(int $clientId): ?int;

    /**
     * Where the rates are kept when an app keeps them: the label
     * and the admin URL the Billing tab shows beside its percentage,
     * which it then draws read-only. Null from core's default, whose
     * one rate is the Billing tab's own field.
     *
     * @return array{label: string, url: string}|null
     */
    public function managedAt(): ?array;
}
