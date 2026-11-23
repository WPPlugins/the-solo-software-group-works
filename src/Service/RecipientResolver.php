<?php
// src/Service/RecipientResolver.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\Contact;

/**
 * Who a client-facing notice is addressed to.
 *
 * A record that names an Attention contact means it: that person
 * is the one expecting the message, not whoever happens to be the
 * client's primary contact. The cascade is selected contact, then
 * primary contact, then the client record itself, and each step
 * requires an email before it counts.
 *
 * Proposals, invoices, jobs, and meetings all carry a contact_id
 * and all resolve it the same way, so the rule lives here rather
 * than once per module.
 */
final class RecipientResolver
{
    /**
     * The recipient for a record belonging to $client that names
     * $contactId. Returns the client when no contact resolves,
     * which for a commercial client still routes through its own
     * primary-contact cascade.
     */
    public static function forContact(?object $client, mixed $contactId): ?object
    {
        $contact = self::namedContact($contactId, $client);
        if ($contact) {
            return $contact;
        }

        $primary = self::primaryContact($client);
        if ($primary) {
            return $primary;
        }

        return $client;
    }

    /**
     * The recipient for a record whose client is known only by id.
     * Null when the client no longer exists, which callers treat as
     * nothing to send.
     */
    public static function forClientId(mixed $clientId, mixed $contactId): ?object
    {
        $clientId = (int) $clientId;
        if ($clientId <= 0) {
            return null;
        }

        return self::forContact(
            AbstractClient::resolveById($clientId),
            $contactId
        );
    }

    /**
     * The named contact, when it is the client's own and can receive
     * email. A contact of another client, or one taken off the
     * client, is no recipient of this client's record
     * (Contact::ofClient(); security pass 5, R8a F5).
     */
    private static function namedContact(mixed $contactId, ?object $client): ?Contact
    {
        $contact = Contact::ofClient($contactId, $client->id ?? 0);

        return ($contact && !empty($contact->email)) ? $contact : null;
    }

    /** The client's primary contact, when it can receive email. */
    private static function primaryContact(?object $client): ?object
    {
        if (!$client || !method_exists($client, 'contacts')) {
            return null;
        }

        foreach ($client->contacts() as $contact) {
            if ($contact->is_primary && !empty($contact->email)) {
                return $contact;
            }
        }

        return null;
    }
}
