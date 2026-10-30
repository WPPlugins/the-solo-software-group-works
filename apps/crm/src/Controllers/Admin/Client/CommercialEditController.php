<?php
// src/Controllers/Admin/Client/CommercialEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Client;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Crm\Controllers\Admin\Sidebar\ClientSidebarController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Crm\Model\CompanyRelation;

class CommercialEditController extends AbstractEditController
{
    protected function modelClass(): string
    {
        return CommercialClient::class;
    }

    protected function menuSlug(): string
    {
        return 'tssg-client-commercial';
    }

    protected function menuTitle(): string
    {
        return 'Business Client';
    }

    protected function pageTitle(): string
    {
        return 'Business Client';
    }

    protected function viewPath(): string
    {
        return 'admin.modules.client.commercial-edit';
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

        $model->cleanBlankContacts();
        $contacts     = $model->contacts();
        $contactCount = count($contacts);

        // Hydrate related titles to avoid N+1 in blade
        $rawRelations      = $model->relations();
        $hydratedRelations = [];

        foreach ($rawRelations as $rel) {
            $related = CommercialClient::find($rel->related_client_id);
            $hydratedRelations[] = [
                'id'            => $rel->id,
                'related_id'    => $rel->related_client_id,
                'related_title' => $related->title ?? 'Unknown',
                'type'          => $rel->relation_type,
                'type_label'    => $rel->typeLabel(),
            ];
        }

        $sidebar = new ClientSidebarController($model);

        return array_merge(
            [
                'addresses'      => $addresses,
                'addressCount'   => count($addresses),
                'availableRoles' => $model->availableAddressRoles(),
                'contacts'       => $contacts,
                'contactCount'   => $contactCount,
                'relations'      => $hydratedRelations,
                'relationTypes'  => CompanyRelation::relationTypes(),
            ],
            $sidebar->getData()
        );
    }
}
