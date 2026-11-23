<?php
// src/Model/Address.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Data\Countries;
use TSSG\Works\Data\States;
use TSSG\Works\Crm\Repository\AddressRepository;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;

/**
 * Address model for any client or owner that needs physical
 * addresses.
 *
 * Roles: the `roles` column is a JSON array in the DB.
 * One address can serve multiple roles at once. The `type`
 * column is deprecated -- roles[] is the sole source.
 */
final class Address extends AbstractModel implements RowScoped
{
    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'street', 'street_2', 'city', 'state', 'zip', 'country'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'street'   => 'text',
            'street_2' => 'text',
            'city'     => 'text',
            'zip'      => 'text',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'street'   => ['max_length' => 255],
            'street_2' => ['max_length' => 255],
            'city'     => ['max_length' => 100],
            'zip'      => ['max_length' => 20],
        ];
    }

    /**
     * After load, decode JSON roles into a PHP array and
     * sync $original for accurate dirty-checking.
     */
    protected function load(int|array $data): bool
    {
        $result = parent::load($data);

        if (!$result) {
            return false;
        }

        $this->attributes['roles'] = $this->decodeRoles(
            $this->attributes['roles'] ?? null
        );
        $this->original['roles'] = $this->attributes['roles'];

        return true;
    }

    /**
     * Re-encode roles as JSON for DB writes.
     */
    public function toArray(): array
    {
        $data          = parent::toArray();
        $data['roles'] = wp_json_encode(
            array_values($this->getRoles())
        );
        return $data;
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Role methods

    /**
     * All roles this address currently serves. Decodes JSON
     * on the fly if needed.
     *
     * @return string[]
     */
    public function getRoles(): array
    {
        $raw = $this->attributes['roles'] ?? [];

        if (is_string($raw)) {
            $this->attributes['roles'] = $this->decodeRoles($raw);
            return $this->attributes['roles'];
        }

        return is_array($raw) ? $raw : [];
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->getRoles(), true);
    }

    public function addRole(string $role): void
    {
        $roles = $this->getRoles();
        if (!in_array($role, $roles, true)) {
            $roles[] = $role;
            $this->attributes['roles'] = $roles;
        }
    }

    public function removeRole(string $role): void
    {
        $this->attributes['roles'] = array_values(
            array_filter(
                $this->getRoles(),
                fn($r) => $r !== $role
            )
        );
    }

    // -- Display helpers

    /**
     * One line, no country. Used where the country is noise: visit
     * reminders and any display inside the operator's own region.
     * A row holding nothing but a default country renders empty
     * rather than a lone "US".
     */
    public function singleLine(): string
    {
        $street = implode(', ', array_filter([
            $this->street   ?: null,
            $this->street_2 ?: null,
        ])) ?: null;

        $cityStateZip = trim(implode(' ', array_filter([
            $this->city,
            $this->state,
            $this->zip,
        ]))) ?: null;

        return implode(', ', array_filter([$street, $cityStateZip]));
    }

    /** One line including the country. */
    public function getFullAddress(): string
    {
        return implode(', ', array_filter([
            $this->singleLine() ?: null,
            $this->country ?: null,
        ]));
    }

    /**
     * Whether the row carries a real street. The test for "is this
     * an address worth sending", since a seeded row starts with
     * only a default country.
     */
    public function hasStreet(): bool
    {
        return trim((string) $this->street) !== '';
    }

    /**
     * Whether the row carries anything an operator typed. Country
     * alone does not count -- it defaults on every seeded row. The
     * test for "is this worth keeping and worth showing expanded".
     */
    public function hasContent(): bool
    {
        return !empty($this->street)
            || !empty($this->city)
            || !empty($this->state)
            || !empty($this->zip);
    }

    public function isPrimary():  bool { return $this->hasRole('primary');  }
    public function isBilling():  bool { return $this->hasRole('billing');  }
    public function isShipping(): bool { return $this->hasRole('shipping'); }
    public function isJobsite():  bool { return $this->hasRole('jobsite');  }

    // -- Row scope

    /**
     * Who may act on this address (Access::canActOn()). Two kinds
     * of address are scoped. A visit's override answers as its
     * visit; once the visit is gone (a hard delete leaves the
     * address row behind), only managers reach it. A service's
     * jobsite is what every visit without an override inherits
     * (reminders, map links, feed locations, other servicers'
     * visits included), so any write to it is the service's manage.
     * A service holds no address but its jobsite
     * (availableAddressRoles()), so every row it owns counts.
     * Service::find() is type-scoped, so a project's jobsite stays
     * unscoped like a client's address, and it finds a trashed
     * service, which stays scoped. Every write is manage, so the
     * generic model paths (ModelSaveHandler, ListHandler) cannot
     * move a visit the Address handlers would refuse.
     */
    public function canActOn(string $ability, int $userId): bool
    {
        $ownerType = (string) ($this->owner_type ?? '');
        $ownerId   = (int) ($this->owner_id ?? 0);

        if ($ownerType === ServiceVisit::ADDRESS_OWNER_TYPE) {
            $visit = ServiceVisit::find($ownerId);

            if (!$visit) {
                return Access::canViewAllSchedules($userId);
            }

            return $visit->canActOn($ability === 'view' ? 'view' : 'manage', $userId);
        }

        if ($ownerType === AbstractJob::ADDRESS_OWNER_TYPE && $ability !== 'view') {
            $service = Service::find($ownerId);

            if ($service instanceof Service) {
                return $service->canActOn('manage', $userId);
            }
        }

        return true;
    }

    // -- Validators (complex, non-declarative)

    protected function validateState(mixed $value): true|ValidationError
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        $v = trim((string) $value);

        if (strlen($v) > 100) {
            return ValidationError::validation(
                field: 'state',
                message: 'State / Province may not exceed 100 characters.',
            );
        }

        $known = States::all($this->country ?? 'US');
        if (!empty($known) && !array_key_exists(strtoupper($v), $known)) {
            return ValidationError::warning(
                'state',
                'State code not recognized for the selected country -- saved anyway.'
            );
        }

        return true;
    }

    protected function validateZip(mixed $value): true|ValidationError
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        $v = trim((string) $value);

        if (strlen($v) > 20) {
            return ValidationError::validation(
                field: 'zip',
                message: 'Postal code may not exceed 20 characters.',
            );
        }

        if (($this->country ?? 'US') === 'US'
            && !preg_match('/^\d{5}(-\d{4})?$/', $v)
        ) {
            return ValidationError::warning(
                'zip',
                "Postal code doesn't look like a US ZIP code -- saved anyway."
            );
        }

        return true;
    }

    protected function validateCountry(mixed $value): true|ValidationError
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        if (!array_key_exists(
            strtoupper(trim((string) $value)),
            Countries::all()
        )) {
            return ValidationError::validation(
                field: 'country',
                message: 'Please select a valid country.',
            );
        }

        return true;
    }

    // -- Sanitizer overrides (domain-specific)

    protected function sanitizeState(mixed $value): ?string
    {
        $v = trim(sanitize_text_field((string) ($value ?? '')));
        if ($v === '') {
            return null;
        }

        $known = States::all($this->country ?? 'US');
        return !empty($known) ? strtoupper($v) : $v;
    }

    protected function sanitizeCountry(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return $v === '' ? null : strtoupper($v);
    }

    // -- Internal

    /**
     * Decode a raw roles value into a clean string[].
     */
    private function decodeRoles(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_filter($raw, 'is_string'));
        }

        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return array_values(
                    array_filter($decoded, 'is_string')
                );
            }
        }

        return [];
    }

    protected static function repositoryClass(): string
    {
        return AddressRepository::class;
    }
}
