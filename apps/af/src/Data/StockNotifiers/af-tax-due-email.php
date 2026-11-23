<?php
// src/Data/StockNotifiers/af-tax-due-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Due {tax_due_date}: sales tax for {tax_agency}, {tax_period}',
    'body_html' =>
        '<p>The sales tax return for {tax_agency}, '
        . NotifierHtml::link('{tax_admin_link}', '{tax_period}')
        . ', is due on {tax_due_date}.</p>'
        . NotifierHtml::table([
            'Net due'  => '{tax_net_due}',
            'Agency'   => '{tax_agency}',
            'Period'   => '{tax_period}',
            'Due date' => '{tax_due_date}',
        ], 'Net due')
        . NotifierHtml::button('{tax_admin_link}', 'Open period in Books', 'secondary')
        . NotifierHtml::note(
            'Books files nothing. File and pay on the agency\'s own '
            . 'site, then mark the period filed in Books. This reminder '
            . 'goes out the number of days before the due date set '
            . 'under Settings, Taxes, and only while the period is not '
            . 'paid.'
        ),
];
