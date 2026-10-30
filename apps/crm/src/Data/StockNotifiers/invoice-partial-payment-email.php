<?php
// src/Data/StockNotifiers/invoice-partial-payment-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Partial payment on invoice {invoice_number}',
    'body_html' =>
        '<p>' . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' has made a payment on invoice '
        . NotifierHtml::link('{invoice_admin_link}', '{invoice_number}')
        . '.</p>'
        . NotifierHtml::table([
            'Amount received'   => '{payment_amount}',
            'Method'            => '{payment_method}',
            'Remaining balance' => '{invoice_balance}',
        ], 'Remaining balance')
        . NotifierHtml::button('{invoice_admin_link}', 'Open invoice in CRM', 'periwinkle'),
];
