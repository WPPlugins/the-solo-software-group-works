<?php
// src/Traits/HasContacts.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Crm\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Crm\Repository\ContactRepository;

/**
 * Contact management for commercial clients.
 *
 * Contacts are people associated with a business: names, titles,
 * direct email/phone, and independent verification/consent status.
 *
 * One contact per client may be marked as primary. The repo sorts
 * primary first (is_primary DESC) so the primary contact always
 * appears at the top of the list on page load.
 *
 * Soft cap: 10 contacts per client (enforced by ContactHandler).
 */
trait HasContacts
{
    /** @var Contact[] Keyed by contact ID */
    private array $contactCache = [];

    /** Whether the contacts have been read, so a client with none is asked once. */
    private bool $contactsRead = false;

    private function contactRepo(): ContactRepository
    {
        return new ContactRepository();
    }

    /**
     * All non-deleted contacts for this client, keyed by ID.
     * Primary contact is always first.
     *
     * @return Contact[]
     */
    public function contacts(): array
    {
        if (!$this->id) {
            return [];
        }

        if ($this->contactsRead || !empty($this->contactCache)) {
            return $this->contactCache;
        }

        $this->knowContacts($this->contactRepo()->findByClientId($this->id));

        return $this->contactCache;
    }

    /**
     * Hands the client its contacts, read with other clients' in one
     * query (ContactRepository::forClients()), so a list of clients
     * asks once rather than a client at a time.
     *
     * @param Contact[] $contacts every contact of this client, primary first
     */
    public function knowContacts(array $contacts): void
    {
        $this->contactCache = [];

        foreach ($contacts as $contact) {
            $this->contactCache[$contact->id] = $contact;
        }

        $this->contactsRead = true;
    }

    /**
     * The primary contact, or null if none is set.
     */
    public function primaryContact(): ?Contact
    {
        foreach ($this->contacts() as $contact) {
            if ($contact->isPrimary()) {
                return $contact;
            }
        }

        return null;
    }

    public function hasContacts(): bool
    {
        return !empty($this->contacts());
    }

    public function contactCount(): int
    {
        return count($this->contacts());
    }

    /**
     * Remove blank non-primary contact rows.
     * Called by the commercial edit controller on page load,
     * mirroring cleanBlankAddresses().
     */
    public function cleanBlankContacts(): void
    {
        foreach ($this->contacts() as $id => $contact) {
            if ($contact->isPrimary()) {
                continue;
            }

            $hasContent = trim($contact->first_name ?? '') !== ''
                       || trim($contact->last_name  ?? '') !== ''
                       || trim($contact->title      ?? '') !== ''
                       || trim($contact->email      ?? '') !== ''
                       || trim($contact->phone      ?? '') !== ''
                       || trim($contact->fax        ?? '') !== '';

            if (!$hasContent) {
                $this->contactRepo()->softDelete($id);
                unset($this->contactCache[$id]);
            }
        }
    }

    /**
     * Set a contact as primary, clearing any existing primary.
     */
    public function setContactPrimary(int $contactId): bool
    {
        $result = $this->contactRepo()->setPrimary($this->id, $contactId);

        if ($result) {
            $this->clearContactCache();
        }

        return $result;
    }

    /**
     * Create a blank contact for this client.
     * First contact auto-becomes primary.
     */
    public function addContact(): Contact
    {
        $contact            = new Contact();
        $contact->client_id = $this->id;
        $contact->sort_order = $this->contactCount();

        if (!$this->hasContacts()) {
            $contact->is_primary = 1;
        }

        $this->contactRepo()->create($contact);

        $this->contactCache[$contact->id] = $contact;

        return $contact;
    }

    public function clearContactCache(): void
    {
        $this->contactCache = [];
        $this->contactsRead = false;
    }
}
