<?php
// src/Traits/HasAddresses.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Crm\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Address;
use TSSG\Works\Crm\Repository\AddressRepository;

/**
 * Role-based address resolution for any model.
 *
 * Supports two ownership modes controlled by addressOwnerType():
 *   - 'client' (default): uses client_id column, backward compatible
 *     with the original client-only design. Primary is auto-seeded
 *     via afterCreate() on first INSERT.
 *   - Any other value (e.g. 'job'): uses owner_id + owner_type columns
 *     for polymorphic ownership. No auto-seeding by default.
 *
 * Role rules:
 *   Primary gets all available roles by default (acts as billing/shipping
 *   until explicitly split). Any other role gets a single-role address.
 *
 * Blank non-primary addresses are cleaned up automatically by
 * the client edit controllers' afterModelLoaded() hook
 * (AbstractEditController's load path) via cleanBlankAddresses().
 */
trait HasAddresses
{
    /** @var Address[] Keyed by address ID */
    private array $addressCache = [];

    /** @var Address[] Keyed by role name */
    private array $roleCache = [];

    // Model config -- override in concrete models

    public function availableAddressRoles(): array
    {
        return ['primary'];
    }

    public function primaryAddressRole(): string
    {
        return 'primary';
    }

    /**
     * Ownership mode. Override to use polymorphic owner columns.
     *   - 'client': legacy mode, uses client_id (default)
     *   - anything else: uses owner_id + owner_type
     */
    public function addressOwnerType(): string
    {
        return 'client';
    }

    private function addressRepo(): AddressRepository
    {
        return new AddressRepository();
    }

    // Lifecycle

    /**
     * Seeds the primary address immediately after the parent model is
     * first inserted. Called by AbstractModel::save() via afterCreate().
     *
     * Only runs for client-mode ownership. Polymorphic models (jobs)
     * override afterCreate() to skip seeding since their addresses
     * are created on demand.
     */
    protected function afterCreate(): void
    {
        if ($this->addressOwnerType() === 'client') {
            $this->createAddress($this->primaryAddressRole());
        }
    }

    // Primary API

    /**
     * Load or create an address for a role. Always returns a persisted Address.
     * Use only in save handlers -- creates a DB row if one doesn't exist.
     */
    public function address(string $role): Address
    {
        if (isset($this->roleCache[$role])) {
            return $this->roleCache[$role];
        }

        $address = $this->findAddressByRole($role);

        if ($address) {
            $this->roleCache[$role]           = $address;
            $this->addressCache[$address->id] = $address;
            return $address;
        }

        $address                          = $this->createAddress($role);
        $this->roleCache[$role]           = $address;
        $this->addressCache[$address->id] = $address;

        return $address;
    }

    /**
     * Load address for a role without creating one.
     * Use in components and display -- never writes to the DB.
     */
    public function addressOrNull(string $role): ?Address
    {
        if (isset($this->roleCache[$role])) {
            return $this->roleCache[$role];
        }

        $address = $this->findAddressByRole($role);

        if ($address) {
            $this->roleCache[$role]           = $address;
            $this->addressCache[$address->id] = $address;
        }

        return $address;
    }

    /**
     * All non-deleted addresses for this model, keyed by ID. Cached per instance.
     *
     * @return Address[]
     */
    public function addresses(): array
    {
        if (!empty($this->addressCache)) {
            return $this->addressCache;
        }

        $rows = $this->loadAllAddresses();

        foreach ($rows as $address) {
            $this->addressCache[$address->id] = $address;

            foreach ($address->getRoles() as $role) {
                if (!isset($this->roleCache[$role])) {
                    $this->roleCache[$role] = $address;
                }
            }
        }

        return $this->addressCache;
    }

    public function hasAddresses(): bool
    {
        return !empty($this->addresses());
    }

    /**
     * Remove blank non-primary address rows.
     * Called from afterModelLoaded() on the client edit
     * controllers, so an edit page never opens on a row the
     * user abandoned empty.
     */
    public function cleanBlankAddresses(): void
    {
        $primaryRole = $this->primaryAddressRole();

        foreach ($this->addresses() as $id => $address) {
            if ($address->hasRole($primaryRole)) {
                continue;
            }

            if (!$address->hasContent()) {
                $this->addressRepo()->softDelete($id);
                unset($this->addressCache[$id]);
                foreach ($address->getRoles() as $role) {
                    unset($this->roleCache[$role]);
                }
            }
        }
    }

    /**
     * True when the primary address is missing or has no content.
     * Drives the empty-state "Add an address" link in the edit blades.
     */
    public function primaryAddressBlank(): bool
    {
        $primary = $this->addressOrNull($this->primaryAddressRole());

        return $primary === null || !$primary->hasContent();
    }

    // Role management

    /**
     * Assign a role to an address, removing it from the current holder first.
     * Requires addresses() to have been called to warm the cache.
     */
    public function assignRole(int $addressId, string $role): void
    {
        $current = $this->addressOrNull($role);
        if ($current && $current->id !== $addressId) {
            $current->removeRole($role);
            $this->addressRepo()->update($current);
        }

        $target = $this->addressCache[$addressId] ?? null;
        if ($target) {
            $target->addRole($role);
            $this->addressRepo()->update($target);
        }

        $this->clearAddressCache();
    }

    /**
     * Remove a role from an address.
     * Requires addresses() to have been called to warm the cache.
     */
    public function removeRole(int $addressId, string $role): void
    {
        $address = $this->addressCache[$addressId] ?? null;
        if ($address) {
            $address->removeRole($role);
            $this->addressRepo()->update($address);
            $this->clearAddressCache();
        }
    }

    public function isLastAddress(int $addressId): bool
    {
        return count($this->addresses()) === 1
            && isset($this->addressCache[$addressId]);
    }

    // Convenience wrappers

    public function primaryAddress(): ?Address  { return $this->addressOrNull('primary');  }
    public function billingAddress(): ?Address  { return $this->addressOrNull('billing');  }
    public function shippingAddress(): ?Address { return $this->addressOrNull('shipping'); }
    public function jobsiteAddress(): ?Address  { return $this->addressOrNull('jobsite');  }

    public function clearAddressCache(?string $role = null): void
    {
        if ($role !== null) {
            unset($this->roleCache[$role]);
        } else {
            $this->addressCache = [];
            $this->roleCache    = [];
        }
    }

    // Internal -- ownership-aware queries

    /**
     * Find an address by role using the correct ownership lookup.
     */
    private function findAddressByRole(string $role): ?Address
    {
        $repo = $this->addressRepo();

        if ($this->addressOwnerType() === 'client') {
            return $repo->findByRole($this->id, $role);
        }

        return $repo->findByOwnerRole($this->id, $this->addressOwnerType(), $role);
    }

    /**
     * Load all addresses using the correct ownership lookup.
     *
     * @return Address[]
     */
    private function loadAllAddresses(): array
    {
        $repo = $this->addressRepo();

        if ($this->addressOwnerType() === 'client') {
            return $repo->findByClientId($this->id);
        }

        return $repo->findByOwner($this->id, $this->addressOwnerType());
    }

    /**
     * Create and persist a new address for the given role.
     * Sets ownership columns based on addressOwnerType().
     */
    private function createAddress(string $role): Address
    {
        $isPrimary = ($role === $this->primaryAddressRole());
        $roles     = $isPrimary ? $this->availableAddressRoles() : [$role];

        $address        = new Address();
        $address->roles = $roles;
        $address->country = \TSSG\Works\Settings\Settings::string(
            \TSSG\Works\Settings\SettingKeys::DEFAULT_COUNTRY, 'US'
        );

        if ($this->addressOwnerType() === 'client') {
            $address->client_id = $this->id;
        } else {
            $address->owner_id   = $this->id;
            $address->owner_type = $this->addressOwnerType();
        }

        $this->addressRepo()->create($address);

        return $address;
    }
}
