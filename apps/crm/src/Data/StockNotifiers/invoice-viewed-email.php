<?php
// src/Data/StockNotifiers/invoice-viewed-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => '{client_full_label} viewed invoice {invoice_number}',
    'body_html' =>
        '<p>' . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' has opened invoice '
        . NotifierHtml::link('{invoice_admin_link}', '{invoice_number}')
        . '.</p>'
        . NotifierHtml::table([
            'Amount due' => '{invoice_balance}',
            'Due date'   => '{invoice_due_date}',
        ], 'Amount due')
        . NotifierHtml::button('{invoice_admin_link}', 'Open invoice in CRM', 'periwinkle')
        . NotifierHtml::note(
            'No action is needed. You will be notified when a payment is '
            . 'recorded against this invoice.'
        ),
];
