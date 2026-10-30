<?php
// src/Components/AddressBlock.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Crm\Model\Address;
use TSSG\Works\Data\Countries;
use TSSG\Works\Data\States;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Collapsible address form for one address record.
 *
 * Always receives a persisted Address (id is never null).
 * Primary is seeded at client creation so there is no ghost state.
 *
 * Label is always "Primary Address", "Billing Address", etc. --
 * role name is what matters to an admin scanning a list of blocks.
 *
 * addressType is derived from the roles array, not the deprecated type column.
 * Primary blocks start expanded. Non-primary blocks start collapsed.
 *
 * Pills appear on the primary block only, one per non-primary available role.
 * Active pill = primary currently holds that role (no separate address for it).
 *
 * A caller that can fill this address from a related record passes
 * prefillLabel plus the owning model, which renders a one-time copy
 * button above the fields. Blank label means no button, so the
 * feature costs nothing for the blocks that have no source to copy
 * from.
 */
class AddressBlock extends Component
{
    public Address $address;
    public string  $blockId;
    public string  $label;
    public string  $addressType;
    public bool    $isPrimary;
    public bool    $canDelete;
    public bool    $showReset;
    public bool    $collapsed;

    public string $prefillLabel;
    public string $prefillParentClass;
    public int    $prefillParentId;

    /** @var array<string, bool> role => active */
    public array   $pillRoles;

    public array   $countries;
    public array   $states;
    public string  $statesJson;
    public string  $defaultCountry;

    public function __construct(
        Address $address,
        array   $availableRoles     = ['primary', 'billing', 'shipping'],
        int     $totalAddresses     = 1,
        bool    $collapsed          = true,
        string  $prefillLabel       = '',
        string  $prefillParentClass = '',
        int     $prefillParentId    = 0
    ) {
        $this->address   = $address;
        $this->isPrimary = $address->hasRole('primary');
        $this->collapsed = $this->isPrimary ? false : $collapsed;
        $this->blockId   = 'address-block-' . $address->id;

        // Derive address type from roles[], not the deprecated type column
        if ($this->isPrimary) {
            $this->addressType = 'primary';
        } else {
            $nonPrimary        = array_values(array_diff($address->getRoles(), ['primary']));
            $this->addressType = $nonPrimary[0] ?? 'primary';
        }

        $this->label     = ucfirst($this->addressType) . ' Address';
        $this->canDelete = !$this->isPrimary && $totalAddresses > 1;
        $this->showReset = $this->isPrimary;

        $this->prefillLabel       = $prefillLabel;
        $this->prefillParentClass = $prefillParentClass;
        $this->prefillParentId    = $prefillParentId;

        // Pills on primary block only -- active when primary currently holds the role
        if ($this->isPrimary) {
            $this->pillRoles = [];
            foreach (array_diff($availableRoles, ['primary']) as $role) {
                $this->pillRoles[$role] = $address->hasRole($role);
            }
        } else {
            $this->pillRoles = [];
        }

        $this->defaultCountry = Settings::string(SettingKeys::DEFAULT_COUNTRY, 'US');
        $this->countries      = Countries::all();
        // Plain JSON; the template prints it with {{ }} inside a
        // double-quoted attribute, so the escaping happens at the
        // print and the browser decodes it before jQuery parses.
        $this->statesJson = (string) wp_json_encode(States::all());
        $this->states         = States::all($address->country ?? $this->defaultCountry);
    }

    /**
     * Whether the copy button renders: a label to show and an
     * owning record to copy against.
     */
    public function showPrefill(): bool
    {
        return $this->prefillLabel !== ''
            && $this->prefillParentClass !== ''
            && $this->prefillParentId > 0;
    }

    public function render(): string
    {
        return 'admin.components.address-block';
    }
}
