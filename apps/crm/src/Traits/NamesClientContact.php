<?php
// src/Traits/NamesClientContact.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Utils\ValidationError;

/**
 * The contact_id field of a record that names an Attention contact:
 * a proposal, an invoice, a job or a service. The contact is one of
 * the record's own client's, as the picker offers it
 * (Contact::ofClient()); blank is no contact, and the client's
 * primary contact is then the recipient.
 */
trait NamesClientContact
{
    protected function validateContactId(mixed $value): true|ValidationError
    {
        if ($value === null || $value === '' || (int) $value === 0) {
            return true;
        }

        return Contact::ofClient($value, $this->client_id) !== null
            ? true
            : ValidationError::validation(field: 'contact_id', message: 'Choose one of this client\'s contacts.');
    }
}
