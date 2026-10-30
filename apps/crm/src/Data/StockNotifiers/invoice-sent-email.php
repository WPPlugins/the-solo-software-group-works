<?php
// src/Data/StockNotifiers/invoice-sent-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Invoice {invoice_number} from {company_name}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>Thank you for your business. Your invoice from '
        . '{company_name} is ready, and the details are below.</p>'
        . NotifierHtml::table([
            'Invoice'    => '{invoice_number}',
            'Amount due' => '{invoice_balance}',
            'Due date'   => '{invoice_due_date}',
        ], 'Amount due')
        . NotifierHtml::button('{payment_link}', 'Pay invoice', 'money')
        . NotifierHtml::note(
            'The button above opens your invoice, where you can review '
            . 'the full details and pay online. If you have any questions, '
            . 'just reach out and we will be glad to help.'
        )
        . '<p>{signoff}</p>',
];
