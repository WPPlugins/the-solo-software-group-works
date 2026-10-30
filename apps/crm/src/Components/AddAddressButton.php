<?php
// src/Components/AddAddressButton.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Data\Countries;
use TSSG\Works\Data\States;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Renders "Use a separate billing/shipping address" links for unassigned roles.
 *
 * Also renders a hidden <template> containing a complete non-primary address
 * block with placeholder IDs. JS clones this template instead of building
 * HTML strings, keeping address field markup in a single Blade partial.
 *
 * Receives $model (any model using HasAddresses).
 */
class AddAddressButton extends Component
{
    /** @var array<string, array{linkText: string, shortLabel: string}> */
    public array  $unassignedRoles;
    public string $statesJson;
    public string $defaultCountry;
    public array  $countries;
    public array  $defaultStates;

    private const LINK_TEXT = [
        'billing'  => 'Use a separate billing address',
        'shipping' => 'Use a separate shipping address',
        'jobsite'  => 'Add a jobsite address',
        'other'    => 'Add another address',
    ];

    private const SHORT_LABEL = [
        'billing'  => 'Billing',
        'shipping' => 'Shipping',
        'jobsite'  => 'Jobsite',
        'other'    => 'Other',
    ];

    public function __construct(object $model)
    {
        $available   = $model->availableAddressRoles();
        $primaryRole = $model->primaryAddressRole();

        $this->defaultCountry = Settings::string(SettingKeys::DEFAULT_COUNTRY, 'US');
        $this->countries      = Countries::all();
        $this->defaultStates  = States::all($this->defaultCountry);
        // Plain JSON; the template prints it with {{ }} inside a
        // double-quoted attribute, so the escaping happens at the
        // print and the browser decodes it before jQuery parses.
        $this->statesJson = (string) wp_json_encode(States::all());

        if (count($available) <= 1) {
            $this->unassignedRoles = [];
            return;
        }

        // Only count a role as "separately assigned" if a non-primary address holds it.
        $separatelyAssigned = [];
        foreach ($model->addresses() as $address) {
            if ($address->hasRole($primaryRole)) {
                continue;
            }
            foreach ($address->getRoles() as $role) {
                $separatelyAssigned[$role] = true;
            }
        }

        $this->unassignedRoles = [];
        foreach ($available as $role) {
            if ($role === $primaryRole || isset($separatelyAssigned[$role])) {
                continue;
            }

            $this->unassignedRoles[$role] = [
                'linkText'   => self::LINK_TEXT[$role]  ?? 'Add ' . ucfirst($role) . ' address',
                'shortLabel' => self::SHORT_LABEL[$role] ?? ucfirst($role),
            ];
        }
    }

    public function render(): string
    {
        return 'admin.components.add-address-button';
    }
}
