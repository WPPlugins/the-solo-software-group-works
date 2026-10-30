<?php
// src/Handlers/AddressSaveHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\Address;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\HandlesSaveSequence;

/**
 * Autosaves a single field on an Address record. The
 * address is resolved through the parent model's
 * HasAddresses::address($type), which creates the row
 * on first save.
 *
 * POST: parent_class, parent_id, address_type, field,
 *       value, nonce.
 *
 * copyFromClient fills the address from the parent's client in
 * one write. It is an explicit one-time copy, not a link: the two
 * rows are independent afterwards, so correcting the client
 * record never silently rewrites a jobsite that work was already
 * scheduled against. It returns the values it wrote so the caller
 * can show them without a page reload.
 *
 * A ServiceVisit or Service parent also needs canActOn($parent,
 * 'manage'): a manager or the service lead. A visit is a scoped
 * record whose every write is manage (CALENDAR.md Part 5), its
 * jobsite override included, and a service's jobsite is what
 * every visit without an override inherits, so a write there moves
 * other servicers' visits too. The check runs on the parent,
 * before address() can create a row. The tier stays core, and a
 * project's jobsite stays open to it.
 */
final class AddressSaveHandler extends AbstractAjaxHandler
{
    use HandlesSaveSequence;

    /** Fields a copy or a clear touches. Roles and ownership never move. */
    private const ADDRESS_FIELDS = [
        'street', 'street_2', 'city', 'state', 'zip', 'country',
    ];

    protected static function nonceAction(): string
    {
        return 'tssg_address_save';
    }

    protected static function actions(): array
    {
        return [
            'tssg_autosave_address'     => 'process',
            'tssg_address_clear'        => 'clear',
            'tssg_address_copy_client'  => 'copyFromClient',
        ];
    }

    public static function process(): array
    {
        $field = self::optionalKey('field');
        if ($field === '') {
            self::throwGlobal('Missing field name.');
        }

        $address = self::resolveTargetAddress(self::resolveParent());
        $value   = self::postedFieldValue($address, $field);

        $result = self::runSaveSequence($address, $field, $value);

        return self::mergeWarning([
            'message'      => 'Saved.',
            'field'        => $field,
            'address_type' => self::resolveAddressType(),
        ], $result);
    }

    /**
     * Fill the resolved address from the parent's client primary
     * address in a single write. Refuses when the parent has no
     * client or the client has no usable address, so the button
     * either does the whole job or reports why it cannot.
     */
    public static function copyFromClient(): array
    {
        $parent  = self::resolveParent();
        $address = self::resolveTargetAddress($parent);
        $source  = self::resolveClientAddress($parent);

        foreach (self::ADDRESS_FIELDS as $field) {
            $address->$field = $source->$field;
        }

        if (!$address->save()) {
            self::throwGlobal('Could not save the copied address.');
        }

        // Echoed back from the saved row rather than the source, so
        // the caller paints exactly what is now on disk.
        $fields = [];
        foreach (self::ADDRESS_FIELDS as $field) {
            $fields[$field] = (string) ($address->$field ?? '');
        }

        return [
            'message'      => 'Address copied from the client.',
            'address_type' => self::resolveAddressType(),
            'address_id'   => (int) $address->id,
            'fields'       => $fields,
        ];
    }

    /**
     * Clear every field on the resolved address in a single write.
     * A reset that posted each field separately would race and
     * leave stale values behind.
     */
    public static function clear(): array
    {
        $defaultCountry = strtoupper(self::optionalString('default_country'));

        $address = self::resolveTargetAddress(self::resolveParent());

        foreach (self::ADDRESS_FIELDS as $field) {
            $address->$field = null;
        }
        $address->country = $defaultCountry !== '' ? $defaultCountry : null;

        $address->save();

        return [
            'message'      => 'Cleared.',
            'address_type' => self::resolveAddressType(),
        ];
    }

    // -- Request resolution

    /** The parent model named in the request. */
    private static function resolveParent(): object
    {
        $parentClass = self::requireModelClass('parent_class');
        $parentId    = static::requireInt('parent_id');

        $parent = $parentClass::find($parentId);
        if (!$parent) {
            self::throwGlobal('Parent record not found.', 404);
        }

        if (!method_exists($parent, 'address')) {
            self::throwGlobal('Parent model does not support addresses.');
        }

        if ($parent instanceof ServiceVisit && !Access::canActOn($parent, 'manage')) {
            self::throwGlobal('Only a manager or the service lead can change this visit.', 403);
        }

        if ($parent instanceof Service && !Access::canActOn($parent, 'manage')) {
            self::throwGlobal("Only a manager or this service's lead can change that.", 403);
        }

        return $parent;
    }

    private static function resolveAddressType(): string
    {
        $addressType = self::optionalKey('address_type');
        if ($addressType === '') {
            self::throwGlobal('Missing address type.');
        }

        return $addressType;
    }

    /**
     * The address the request targets, created on demand through
     * the parent's HasAddresses::address().
     */
    private static function resolveTargetAddress(object $parent): Address
    {
        return $parent->address(self::resolveAddressType());
    }

    /**
     * The client primary address a copy reads from. Throws rather
     * than returning null so every refusal reaches the operator as
     * the reason the copy could not proceed.
     */
    private static function resolveClientAddress(object $parent): Address
    {
        $clientId = (int) ($parent->client_id ?? 0);
        if ($clientId <= 0) {
            self::throwGlobal('Assign a client first.');
        }

        $client = AbstractClient::resolveById($clientId);
        if (!$client) {
            self::throwGlobal('Client record not found.', 404);
        }

        $source = $client->addressOrNull('primary');
        if (!$source || !$source->hasStreet()) {
            self::throwGlobal('That client has no address on file yet.');
        }

        return $source;
    }
}
