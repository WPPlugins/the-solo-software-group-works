<?php
// src/Handlers/ClientContactsHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Handlers\AbstractAjaxHandler;

/**
 * Returns contacts for a client. Used by proposal and invoice
 * edit pages to dynamically show the contact picker when a
 * commercial client is selected.
 */
final class ClientContactsHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_client_contacts';
    }

    protected static function actions(): array
    {
        return ['tssg_client_contacts' => 'handle'];
    }

    public static function handle(): array
    {
        $clientId = self::optionalInt('client_id');

        if (!$clientId) {
            return ['is_commercial' => false, 'contacts' => [], 'signer_name' => ''];
        }

        $client = CommercialClient::find($clientId);
        if (!$client) {
            // Residential (or unknown) client. The signatory is known, so
            // hand back the name the sign panel should prefill.
            $resolved = AbstractClient::resolveById($clientId);
            return [
                'is_commercial' => false,
                'contacts'      => [],
                'signer_name'   => $resolved ? $resolved->recipientName() : '',
            ];
        }

        $contacts  = method_exists($client, 'contacts') ? $client->contacts() : [];
        $options   = [];
        $primaryId = null;

        foreach ($contacts as $contact) {
            $name = trim(($contact->first_name ?? '') . ' ' . ($contact->last_name ?? '')) ?: 'Unnamed Contact';

            $options[] = [
                'id'         => $contact->id,
                'name'       => $name,
                'is_primary' => (bool) $contact->is_primary,
            ];

            if ($contact->is_primary) {
                $primaryId = $contact->id;
            }
        }

        return [
            'is_commercial' => true,
            'contacts'      => $options,
            'primary_id'    => $primaryId,
            'signer_name'   => '',
        ];
    }
}
