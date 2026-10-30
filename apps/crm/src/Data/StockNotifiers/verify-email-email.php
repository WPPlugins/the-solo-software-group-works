<?php
// src/Data/StockNotifiers/verify-email-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Please verify your email',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>Please confirm your email address so we can send you '
        . 'invoices, receipts, and updates about your work.</p>'
        . NotifierHtml::button('{verify_link}', 'Verify email', 'primary')
        . NotifierHtml::note(
            'If this reached you by mistake, or you did not ask to be '
            . 'added, ignore this email and nothing will happen.'
        )
        . '<p>{signoff}</p>',
];
