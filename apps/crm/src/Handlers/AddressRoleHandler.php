<?php
// src/Handlers/AddressRoleHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Assigns or removes a role from an address. On split
 * (assign=0), creates the new address row immediately and
 * returns its ID so JS can stamp it onto the injected block
 * for subsequent field saves.
 *
 * On a visit (its jobsite override) or a service (its jobsite,
 * which every visit without an override inherits) the change also
 * needs canActOn($parent, 'manage'): a manager or the service lead.
 */
final class AddressRoleHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_address_role';
    }
    
    protected static function actions(): array
    {
        return ['tssg_address_role' => 'handle'];
    }

    public static function handle(): array
    {
        $modelClass = self::requireModelClass();
        $modelId    = self::requireInt('model_id');
        $addressId  = self::requireInt('address_id');
        $role       = self::optionalKey('role');
        $assign     = self::optionalBool('assign', true);

        if (!$role) {
            throw new AjaxException('Missing role.');
        }

        $validRoles = ['primary', 'billing', 'shipping', 'jobsite', 'other'];
        if (!in_array($role, $validRoles, true)) {
            throw new AjaxException('Invalid role.');
        }

        $model = $modelClass::find($modelId);
        if (!$model) {
            throw new AjaxException('Model not found.', 404);
        }

        if ($model instanceof ServiceVisit && !Access::canActOn($model, 'manage')) {
            throw new AjaxException('Only a manager or the service lead can change this visit.', 403);
        }

        if ($model instanceof Service && !Access::canActOn($model, 'manage')) {
            throw new AjaxException("Only a manager or this service's lead can change that.", 403);
        }

        // Warm cache before any role operation
        $model->addresses();

        if ($assign) {
            $model->assignRole($addressId, $role);
            return ['merged' => true];
        }

        // Split: remove role from current, create new address row
        $model->removeRole($addressId, $role);
        $newAddress = $model->address($role);

        return ['new_address_id' => $newAddress->id];
    }
}
