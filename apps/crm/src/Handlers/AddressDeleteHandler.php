<?php
// src/Handlers/AddressDeleteHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Soft-deletes a non-primary address and reassigns its
 * roles back to primary. Called by the trash button in
 * add-address.js after modal confirmation.
 *
 * On a visit (its jobsite override) or a service (its jobsite,
 * which every visit without an override inherits) the delete also
 * needs canActOn($parent, 'manage'): a manager or the service lead.
 */
final class AddressDeleteHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_address_delete';
    }
  
    protected static function actions(): array
    {
        return ['tssg_address_delete' => 'handle'];
    }

    public static function handle(): array
    {
        $modelClass = self::requireModelClass();
        $modelId    = self::requireInt('model_id');
        $addressId  = self::requireInt('address_id');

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

        // Warm cache before any role or delete operations
        $model->addresses();

        $address = $model->addresses()[$addressId] ?? null;
        if (!$address) {
            throw new AjaxException('Address not found.', 404);
        }

        if ($address->hasRole($model->primaryAddressRole())) {
            throw new AjaxException('Cannot delete the primary address.');
        }

        if ($model->isLastAddress($addressId)) {
            throw new AjaxException('Cannot delete the only address.');
        }

        // Reassign roles back to primary address
        $primaryAddress = $model->primaryAddress();
        if ($primaryAddress) {
            foreach ($address->getRoles() as $role) {
                if ($role === $model->primaryAddressRole()) {
                    continue;
                }
                $primaryAddress->addRole($role);
            }
            $primaryAddress->save();
        }

        $address->delete();
        $model->clearAddressCache();

        return ['address_id' => $addressId];
    }
}
