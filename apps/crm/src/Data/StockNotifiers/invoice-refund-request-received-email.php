<?php
// src/Data/StockNotifiers/invoice-refund-request-received-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'We received your refund request for invoice {invoice_number}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>Thank you for letting us know. Your refund request for '
        . 'invoice {invoice_number} has been received and is under '
        . 'review. We will follow up with you once it has been '
        . 'decided.</p>'
        . NotifierHtml::table([
            'Invoice'          => '{invoice_number}',
            'Amount requested' => '{refund_amount}',
            'Reason given'     => '{refund_reason}',
        ], 'Amount requested')
        . NotifierHtml::button('{invoice_public_link}', 'View your invoice', 'teal')
        . NotifierHtml::note(
            'No further action is needed from you right now. If any '
            . 'detail above is not right, just reach out and we will '
            . 'be glad to help.'
        )
        . '<p>{signoff}</p>',
];
