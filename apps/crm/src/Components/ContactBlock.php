<?php
// src/Components/ContactBlock.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Crm\Model\Contact;

/**
 * Collapsible contact card for a commercial client.
 *
 * Shows name, title, email, phone, and fax with autosave fields.
 * The primary contact is expanded by default. Every contact,
 * including the primary, can be removed: deleting the primary
 * promotes the next contact, and the company email/phone remain
 * as the outbound fallback when no contacts are left.
 *
 * Verification and consent status rows are gated on the contact
 * having a name. A nameless half-entered contact has no identity to
 * verify yet, and sending a verification email before there is even
 * a name to greet is premature. hasIdentity() drives this and is
 * passed to contact-status as its draft flag.
 */
class ContactBlock extends Component
{
    public Contact $contact;
    public string  $blockId;
    public string  $label;
    public bool    $isPrimary;
    public bool    $canDelete;
    public bool    $collapsed;

    public function __construct(
        Contact $contact,
        bool    $collapsed = true
    ) {
        $this->contact   = $contact;
        $this->isPrimary = $contact->isPrimary();
        $this->collapsed = $this->isPrimary ? false : $collapsed;
        $this->canDelete = true;

        $this->blockId = 'contact-block-' . $contact->id;

        // Label: "Primary Contact" or contact name or "Contact"
        if ($this->isPrimary) {
            $this->label = 'Primary Contact';
        } else {
            $name = $contact->fullName();
            $this->label = ($name !== 'Unnamed Contact') ? $name : 'Contact';
        }
    }

    /**
     * Whether the contact has enough identity to show status rows
     * and receive a verification or opt-in send. A name is the floor.
     */
    public function hasIdentity(): bool
    {
        return trim(
            ($this->contact->first_name ?? '') . ' '
            . ($this->contact->last_name ?? '')
        ) !== '';
    }

    public function render(): string
    {
        return 'admin.components.contact-block';
    }
}
