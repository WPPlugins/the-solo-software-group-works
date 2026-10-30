<?php
// src/Data/StockNotifiers/invoice-refund-denied-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Update on your refund request for invoice {invoice_number}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>Thank you for your patience. We have reviewed your refund '
        . 'request for invoice {invoice_number} and are not able to '
        . 'approve it.</p>'
        . NotifierHtml::table([
            'Invoice' => '{invoice_number}',
            'Reason'  => '{refund_reason}',
        ])
        . NotifierHtml::button('{invoice_public_link}', 'View your invoice', 'primary')
        . NotifierHtml::note(
            'If you would like to talk this through, just reach out and '
            . 'we will be glad to help.'
        )
        . '<p>{signoff}</p>',
];
