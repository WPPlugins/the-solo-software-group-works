<?php
// src/Repository/AddressRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Address;
use TSSG\Works\Repository\AbstractRepository;

/**
 * Repository for address records.
 *
 * Role lookups are done in PHP rather than SQL JSON functions.
 * MySQL JSON behavior varies across shared hosting, so loading
 * all addresses for a client and filtering in PHP is safer.
 * Clients never have more than a handful of addresses.
 */
final class AddressRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_addresses';
    protected ?string $modelClass = Address::class;

    // -- Client lookups

    /**
     * All non-deleted addresses for a client.
     *
     * @return Address[]
     */
    public function findByClientId(int $clientId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('client_id', $clientId)
                ->sortBy('created_at', 'ASC')
        );
    }

    /**
     * Find the address that currently holds a given role.
     * Filters in PHP to avoid SQL JSON functions.
     */
    public function findByRole(int $clientId, string $role): ?Address
    {
        foreach ($this->findByClientId($clientId) as $address) {
            if ($address->hasRole($role)) {
                return $address;
            }
        }

        return null;
    }

    // -- Secondary-owner lookups

    /**
     * All non-deleted addresses for a secondary owner.
     *
     * @return Address[]
     */
    public function findByOwner(int $ownerId, string $ownerType): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('owner_id', $ownerId)
                ->filter('owner_type', $ownerType)
                ->sortBy('created_at', 'ASC')
        );
    }

    /**
     * Single address for a secondary owner by role.
     */
    public function findByOwnerRole(int $ownerId, string $ownerType, string $role): ?Address
    {
        foreach ($this->findByOwner($ownerId, $ownerType) as $address) {
            if ($address->hasRole($role)) {
                return $address;
            }
        }

        return null;
    }

    /**
     * Every non-deleted address for a set of clients, one query
     * per export batch, mirroring findByClientId's scope. The
     * caller picks the primary-role one per client via
     * getRoles().
     *
     * @param int[] $clientIds
     * @return Address[]
     */
    public function forClients(array $clientIds): array
    {
        $clientIds = array_values(array_filter(array_map('intval', $clientIds)));
        if (empty($clientIds)) {
            return [];
        }

        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->wherePrepared(
                    'client_id IN (' . implode(',', array_fill(0, count($clientIds), '%d')) . ')',
                    ...$clientIds
                )
                ->sortBy('created_at', 'ASC')
        );
    }

    /**
     * Every non-deleted address for a set of secondary owners of one
     * type, mirroring findByOwner's scope: a calendar window's
     * jobsites, one query per owner type however many rows it holds.
     * The caller picks the role it needs per owner via hasRole(),
     * first by created_at as findByOwnerRole() does.
     *
     * @param int[] $ownerIds
     * @return Address[]
     */
    public function forOwners(array $ownerIds, string $ownerType): array
    {
        $ownerIds = array_values(array_filter(array_map('intval', $ownerIds)));
        if (empty($ownerIds)) {
            return [];
        }

        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('owner_type', $ownerType)
                ->wherePrepared(
                    'owner_id IN (' . implode(',', array_fill(0, count($ownerIds), '%d')) . ')',
                    ...$ownerIds
                )
                ->sortBy('created_at', 'ASC')
        );
    }

    /**
     * Delete every address a set of secondary owners of one type
     * held, trashed rows too: the owners themselves were hard
     * deleted (a pruned visit's jobsite override), so nothing could
     * restore or reach the rows again. Returns the count deleted.
     *
     * @param int[] $ownerIds
     */
    public function deleteForOwners(array $ownerIds, string $ownerType): int
    {
        $ownerIds = array_values(array_filter(array_map('intval', $ownerIds)));
        if (empty($ownerIds)) {
            return 0;
        }

        return $this->executeDelete(
            $this->query()
                ->filter('owner_type', $ownerType)
                ->wherePrepared(
                    'owner_id IN (' . implode(',', array_fill(0, count($ownerIds), '%d')) . ')',
                    ...$ownerIds
                )
        );
    }
}