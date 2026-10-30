<?php
// src/Data/StockNotifiers/invoice-paid-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Paid in full: invoice {invoice_number}',
    'body_html' =>
        '<p>' . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' has paid invoice '
        . NotifierHtml::link('{invoice_admin_link}', '{invoice_number}')
        . ' in full.</p>'
        . NotifierHtml::table([
            'Amount paid'   => '{payment_amount}',
            'Method'        => '{payment_method}',
            'Invoice total' => '{invoice_total}',
        ], 'Amount paid')
        . NotifierHtml::button('{invoice_admin_link}', 'Open invoice in CRM', 'periwinkle'),
];
