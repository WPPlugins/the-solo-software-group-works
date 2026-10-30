<?php
// src/Data/StockNotifiers/deposit-paid-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Deposit received on invoice {invoice_number}',
    'body_html' =>
        '<p>' . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' has paid the deposit on invoice '
        . NotifierHtml::link('{invoice_admin_link}', '{invoice_number}')
        . '.</p>'
        . NotifierHtml::table([
            'Deposit paid'      => '{deposit_amount}',
            'Invoice total'     => '{invoice_total}',
            'Remaining balance' => '{invoice_balance}',
        ], 'Deposit paid')
        . NotifierHtml::button('{invoice_admin_link}', 'Open invoice in CRM', 'money'),
];
