<?php
// src/Data/StockNotifiers/invoice-overdue-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Past due: invoice {invoice_number}',
    'body_html' =>
        '<p>Invoice '
        . NotifierHtml::link('{invoice_admin_link}', '{invoice_number}')
        . ' for '
        . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' has passed its due date.</p>'
        . NotifierHtml::table([
            'Amount due' => '{invoice_balance}',
            'Due date'   => '{invoice_due_date}',
        ], 'Amount due')
        . NotifierHtml::button('{invoice_admin_link}', 'Open invoice in CRM', 'secondary')
        . NotifierHtml::note(
            'Client reminders follow the overdue schedule set in '
            . 'Settings, and stop as soon as the balance is cleared.'
        ),
];
