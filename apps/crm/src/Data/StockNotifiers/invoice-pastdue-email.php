<?php
// src/Data/StockNotifiers/invoice-pastdue-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Invoice {invoice_number} is past due',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>This is a courteous reminder that invoice '
        . '{invoice_number} has passed its due date.</p>'
        . NotifierHtml::table([
            'Invoice'    => '{invoice_number}',
            'Amount due' => '{invoice_balance}',
            'Due date'   => '{invoice_due_date}',
        ], 'Amount due')
        . NotifierHtml::button('{payment_link}', 'Pay invoice', 'money')
        . NotifierHtml::note(
            'If your payment is already on its way, please disregard this '
            . 'notice. If anything about this invoice needs attention, '
            . 'just reach out and we will be glad to help.'
        )
        . '<p>{signoff}</p>',
];
