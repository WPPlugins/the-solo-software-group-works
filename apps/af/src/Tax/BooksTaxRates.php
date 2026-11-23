<?php
// src/Tax/BooksTaxRates.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Af\AfApp;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Model\TaxRate;
use TSSG\Works\Af\Repository\TaxRateRepository;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\DefaultTaxRates;
use TSSG\Works\Contracts\Party;
use TSSG\Works\Contracts\TaxRates;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * Books' side of core's TaxRates contract (modules/taxes.md 5): the
 * live rates with their parts in force today, for the CRM's invoice
 * editor, which reads them through Apps::provider() and never names
 * this class. A rate with no part in force today is left out of what
 * an invoice is offered. tax_enabled stays core's master gate: while
 * it is off the provider answers no rates and Books adds nothing. A
 * percentage is the four-decimal string the module holds, so 8.375
 * is charged as written. Nothing here is read by a public template:
 * a rate's name is a Books record's (SCOPE.md 9).
 *
 * Until Set up sales tax makes the first rate, Books keeps none and
 * answers as core's own provider does, the Billing tab's one unnamed
 * percentage: Apps::provider() hands the CRM this class as soon as
 * Books is installed, and a business that has not set up sales tax
 * must go on being taxed exactly as it was.
 */
final class BooksTaxRates implements TaxRates
{
    public function rates(): array
    {
        if (!self::enabled()) {
            return [];
        }
        if (!self::keepsRates()) {
            return (new DefaultTaxRates())->rates();
        }

        $today = current_time('Y-m-d');
        $rates = [];

        foreach ((new TaxRateRepository())->findLive() as $rate) {
            $parts = $rate->partsOn($today);
            if ($parts === []) {
                continue;
            }

            $components = [];
            foreach ($parts as $part) {
                $agency       = $part->agency();
                $components[] = [
                    'agency'  => $agency instanceof TaxAgency ? $agency->displayTitle() : '',
                    'name'    => trim((string) $part->name),
                    'percent' => $part->percent(),
                ];
            }

            $rates[] = [
                'id'         => (int) $rate->id,
                'ref'        => (string) $rate->ref,
                'name'       => $rate->displayTitle(),
                'percent'    => $rate->percentOn($today),
                'components' => $components,
            ];
        }

        return $rates;
    }

    public function defaultRateId(): ?int
    {
        if (!self::enabled()) {
            return null;
        }
        if (!self::keepsRates()) {
            return (new DefaultTaxRates())->defaultRateId();
        }

        $default = (new TaxRateRepository())->findDefault();

        return $default instanceof TaxRate && $default->partsOn(current_time('Y-m-d')) !== []
            ? (int) $default->id
            : null;
    }

    /**
     * A client's own rate: the key the CRM stores on the client
     * (tax_rate_ref), read through the Party contract and never the
     * CRM's table, resolved to a live rate in force today. A client
     * who names none, or one since archived or not in force, takes
     * the default.
     */
    public function rateForClient(int $clientId): ?int
    {
        if (!self::enabled() || !self::keepsRates() || $clientId <= 0) {
            return null;
        }

        $ref = trim((string) (Apps::provider(Party::class)?->find($clientId)?->taxRateRef ?? ''));
        if ($ref === '') {
            return null;
        }

        $rate = (new TaxRateRepository())->findByRef($ref);

        return $rate instanceof TaxRate && !$rate->isArchived() && $rate->partsOn(current_time('Y-m-d')) !== []
            ? (int) $rate->id
            : null;
    }

    /**
     * The Rates tab, once a rate exists: the Billing tab then draws
     * its percentage read-only with this note, since Books' default
     * rate writes it (TaxService::syncBillingRate()).
     */
    public function managedAt(): ?array
    {
        if (!self::keepsRates()) {
            return null;
        }

        return [
            'label' => 'Set by ' . AfApp::displayName() . '. Change it in Taxes > Rates.',
            'url'   => admin_url('admin.php?page=tssg-taxes&tab=rates'),
        ];
    }

    private static function enabled(): bool
    {
        return Settings::bool(SettingKeys::TAX_ENABLED, true);
    }

    /** Whether Books keeps a rate yet: one live rate, made by Set up sales tax or on the Rates tab. */
    private static function keepsRates(): bool
    {
        return (new TaxRateRepository())->countLive() > 0;
    }
}
