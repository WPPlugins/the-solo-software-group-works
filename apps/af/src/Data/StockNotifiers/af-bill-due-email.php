<?php
// src/Data/StockNotifiers/af-bill-due-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Due {bill_due_date}: bill {bill_number} from {bill_vendor}',
    'body_html' =>
        '<p>Bill '
        . NotifierHtml::link('{bill_admin_link}', '{bill_number}')
        . ' from {bill_vendor} is due on {bill_due_date}.</p>'
        . NotifierHtml::table([
            'Amount owed' => '{bill_balance}',
            'Bill total'  => '{bill_total}',
            'Due date'    => '{bill_due_date}',
        ], 'Amount owed')
        . NotifierHtml::button('{bill_admin_link}', 'Open bill in Books', 'secondary')
        . NotifierHtml::note(
            'This reminder goes out the number of days before the due '
            . 'date set under Settings, Accounting, and only while a '
            . 'balance is owed.'
        ),
];
