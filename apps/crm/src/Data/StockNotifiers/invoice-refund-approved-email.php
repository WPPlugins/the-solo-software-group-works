<?php
// src/Data/StockNotifiers/invoice-refund-approved-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Refund approved for invoice {invoice_number}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>Your refund request for invoice {invoice_number} has been '
        . 'approved.</p>'
        . NotifierHtml::table([
            'Invoice'       => '{invoice_number}',
            'Refund amount' => '{refund_amount}',
        ], 'Refund amount')
        . NotifierHtml::button('{receipt_link}', 'View your receipt', 'refund')
        . NotifierHtml::note(
            'If you have any questions about this refund, just reach out '
            . 'and we will be glad to help.'
        )
        . '<p>{signoff}</p>',
];
