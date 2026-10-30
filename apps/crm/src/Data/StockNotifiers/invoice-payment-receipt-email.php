<?php
// src/Data/StockNotifiers/invoice-payment-receipt-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Payment received - receipt {receipt_number}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>Thank you. Your payment has been received and applied to '
        . 'invoice {invoice_number}.</p>'
        . NotifierHtml::table([
            'Receipt'           => '{receipt_number}',
            'Invoice'           => '{invoice_number}',
            'Amount paid'       => '{payment_amount}',
            'Method'            => '{payment_method}',
            'Remaining balance' => '{invoice_balance}',
        ], 'Amount paid')
        . NotifierHtml::button('{receipt_link}', 'View your receipt', 'teal')
        . NotifierHtml::note(
            'Your receipt stays available at the link above. If you have '
            . 'any questions about this payment, just reach out and we '
            . 'will be glad to help.'
        )
        . '<p>{signoff}</p>',
];
