<?php
// src/Controllers/Admin/Client/ResidentialEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Client;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Crm\Controllers\Admin\Sidebar\ClientSidebarController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\ResidentialClient;

class ResidentialEditController extends AbstractEditController
{
    protected function modelClass(): string
    {
        return ResidentialClient::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.client.residential-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit Client';
    }

    protected function menuTitle(): string
    {
        return 'Add Individual Client';
    }

    protected function menuSlug(): string
    {
        return 'tssg-client-residential';
    }

    protected function listMenuSlug(): ?string
    {
        return 'tssg-clients-list';
    }

    /**
     * One icon action rides the header ahead of trash: drafts
     * get the contact-picker fill (ships hidden; client-import.js
     * reveals it where the Contact Picker API exists), promoted
     * clients get the vCard download. The file fill stays in the
     * sidebar actions panel.
     */
    protected function getHeaderActions(
        AbstractModel $model,
        bool $isDeleted
    ): array {
        $actions = parent::getHeaderActions($model, $isDeleted);

        if (!$isDeleted) {
            array_unshift(
                $actions,
                $model->isDraft()
                    ? ['type' => 'fill-contact']
                    : ['type' => 'vcard']
            );
        }

        return $actions;
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        if (!$model->hasAddresses()) {
            $model->address($model->primaryAddressRole());
        }

        $model->cleanBlankAddresses();
        $addresses = $model->addresses();
        $sidebar   = new ClientSidebarController($model);

        return array_merge(
            [
                'addresses'      => $addresses,
                'addressCount'   => count($addresses),
                'availableRoles' => $model->availableAddressRoles(),
            ],
            $sidebar->getData()
        );
    }
}
