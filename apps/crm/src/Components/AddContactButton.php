<?php
// src/Components/AddContactButton.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Renders an "Add Contact" link below the contacts repeater.
 *
 * Shows only for commercial clients with fewer than MAX contacts.
 * JS handles the AJAX call and DOM injection.
 */
class AddContactButton extends Component
{
    public int  $clientId;
    public int  $contactCount;
    public bool $canAdd;

    private const MAX_CONTACTS = 10;

    public function __construct(object $model, int $contactCount = 0)
    {
        $this->clientId     = $model->id;
        $this->contactCount = $contactCount;
        $this->canAdd       = $contactCount < self::MAX_CONTACTS;
    }

    public function render(): string
    {
        return 'admin.components.add-contact-button';
    }
}
