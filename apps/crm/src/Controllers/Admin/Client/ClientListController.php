<?php
// src/Controllers/Admin/Client/ClientListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Client;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Crm\Model\ResidentialClient;
use TSSG\Works\Crm\Model\ClientActivityLog;
use TSSG\Works\Crm\Repository\ContactRepository;
use TSSG\Works\Utils\Pagination\PaginatedResult;

/**
 * Clients list controller.
 *
 * Shows all clients (residential and commercial) in a unified
 * list. The Add New dropdown gives the user a choice between
 * Individual (ResidentialClient) and Business (CommercialClient).
 *
 * A send to clients picks them in the send picker on the page Send was
 * pressed on (Sending\ClientsAudience, MAIL.md Part 25), never here:
 * the list's selection mode and its send bar went with decision 112.
 */
class ClientListController extends AbstractListController
{
    /**
     * The list's filters, filter => request parameter. The send
     * picker offers the same ones (Sending\ClientsAudience), so a
     * filter added here is a filter there.
     */
    public const FILTERS = [
        'search'           => 'search',
        'status'           => 'status',
        'type'             => 'type',
        'currency'         => 'currency',
        'sms_consent_tier' => 'sms_consent_tier',
        'marketing_optin'  => 'marketing_optin',
        'has_email'        => 'has_email',
        'has_phone'        => 'has_phone',
        'created_at_range' => 'created_at_range',
    ];

    protected function modelClass(): string
    {
        return ResidentialClient::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.client.client-list';
    }

    protected function pageTitle(): string
    {
        return 'Clients';
    }

    protected function menuTitle(): string
    {
        return 'All Clients';
    }

    protected function menuSlug(): string
    {
        return 'tssg-clients-list';
    }

    protected function getSupportedFilters(): array
    {
        return self::FILTERS;
    }

    protected function getListActions(): array
    {
        return [
            [
                'id'    => 'tssg-import-open',
                'label' => 'Import',
                'icon'  => 'dashicons-upload',
                'cap'   => Access::CAP_ADMIN,
            ],
            [
                'id'    => 'tssg-export-open',
                'label' => 'Export',
                'icon'  => 'dashicons-download',
                'cap'   => Access::CAP_ADMIN,
            ],
        ];
    }

    /**
     * Type and status print their labels as badges and the dates
     * format, as the other module lists do (LISTS.md); sorting stays
     * on the stored columns. Email and Phone are the client's own, and
     * where it has none, its primary contact's
     * (AbstractClient::listedEmail()).
     */
    protected function getColumns(): array
    {
        return [
            ['key' => 'title',      'label' => 'Name'],
            ['key' => 'type',       'label' => 'Type',    'callback' => 'typeLabel',   'render' => 'badge'],
            ['key' => 'email',      'label' => 'Email',   'callback' => 'listedEmail'],
            ['key' => 'phone',      'label' => 'Phone',   'callback' => 'listedPhone', 'format' => 'phone'],
            ['key' => 'status',     'label' => 'Status',  'callback' => 'statusLabel', 'render' => 'badge'],
            ['key' => 'created_at', 'label' => 'Created', 'format'   => 'date'],
            ['key' => 'updated_at', 'label' => 'Updated', 'format'   => 'date'],
        ];
    }

    protected function getEditSlugPrefix(): string
    {
        return 'tssg-client';
    }

    protected function getAddNewOptions(): array
    {
        return [
            [
                'label' => 'Individual',
                'slug'  => 'tssg-client-residential',
            ],
            [
                'label' => 'Business',
                'slug'  => 'tssg-client-commercial',
            ],
        ];
    }

    protected function activityPill(): ?array
    {
        return [
            'label' => 'Client Activity',
            'slug'  => 'tssg-client-activity',
        ];
    }

    protected function afterDataLoaded(
        PaginatedResult $result,
        array $viewData
    ): array {
        return ['canImportExport' => Access::can(Access::CAP_ADMIN)];
    }

    protected function activityLogClass(): ?string
    {
        return ClientActivityLog::class;
    }

    /**
     * The page's businesses missing an email or a phone of their own
     * have their contacts read in one query, so the Email and Phone
     * cells ask nothing a row at a time.
     */
    protected function primeRelatedCaches(PaginatedResult $result): void
    {
        parent::primeRelatedCaches($result);

        $businesses = array_filter(
            $result->items,
            static fn ($client): bool => $client instanceof CommercialClient
                && (trim((string) ($client->email ?? '')) === '' || trim((string) ($client->phone ?? '')) === '')
        );

        if ($businesses === []) {
            return;
        }

        $contacts = (new ContactRepository())->forClients(array_map(static fn (CommercialClient $client): int => (int) $client->id, $businesses));

        foreach ($businesses as $business) {
            $business->knowContacts($contacts[(int) $business->id] ?? []);
        }
    }
}
