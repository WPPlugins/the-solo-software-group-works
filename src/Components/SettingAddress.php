<?php
// src/Components/SettingAddress.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Data\Countries;
use TSSG\Works\Data\States;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Company address block for the settings UI.
 *
 * Saves through settings-save.js and SettingsSaveHandler using
 * data-autosave-key attributes, the same pattern as every other
 * settings field.
 *
 * The country to state cascade and the searchable select from
 * address-validation.js work here too, because this component shares
 * the wrapper class (.address-component) and country select class
 * (.address-country-select) with the model address component.
 *
 * Props:
 *   $group  logical key prefix, e.g. 'company' reads company_street
 *   $label  section heading text, empty to omit the heading
 */
class SettingAddress extends Component
{
    public string $group;
    public string $label;
    public string $street;
    public string $street2;
    public string $city;
    public string $state;
    public string $zip;
    public string $country;
    public array  $countries;
    public array  $states;
    public string $defaultCountry;
    public string $statesJson;

    public function __construct(
        string $group = 'company',
        string $label = 'Address'
    ) {
        $this->group = $group;
        $this->label = $label;

        // Empty string means not set yet.
        $this->street  = Settings::string("{$group}_street",   '');
        $this->street2 = Settings::string("{$group}_street_2", '');
        $this->city    = Settings::string("{$group}_city",     '');
        $this->state   = Settings::string("{$group}_state",    '');
        $this->zip     = Settings::string("{$group}_zip",      '');

        $this->defaultCountry = Settings::string(SettingKeys::DEFAULT_COUNTRY, 'US');
        $this->country        = Settings::string("{$group}_country", $this->defaultCountry);

        $this->countries  = Countries::all();
        // Plain JSON; the template prints it with {{ }} inside a
        // double-quoted attribute, so the escaping happens at the
        // print and the browser decodes it before jQuery parses.
        $this->statesJson = (string) wp_json_encode(States::all());
        $this->states     = States::all($this->country);
    }

    public function render(): string
    {
        return 'admin.components.setting-address';
    }
}
