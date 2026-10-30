<?php
// src/Data/StockNotifiers/email-marketing-optin-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

// Renamed from marketing-optin. With three consent notifiers an
// unqualified name no longer says which channel it governs. The
// public opt-in URL is unchanged: renaming that would break every
// link already sitting in an inbox.

return [
    'subject' => 'Confirm your subscription to {company_name}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>Thank you for being a customer of {company_name}. We would '
        . 'like to send you the occasional update, offer, and piece of '
        . 'news, and email rules require us to ask first.</p>'
        . NotifierHtml::button(
            '{marketing_optin_link}',
            'Confirm subscription',
            'primary'
        )
        . NotifierHtml::note(
            'Invoices, receipts, and appointment reminders reach you either '
            . 'way. This only covers marketing. You can unsubscribe from '
            . 'any marketing email later without affecting the rest.'
        )
        . '<p>{signoff}</p>',
];
