<?php
// src/Data/StockNotifiers/invoice-ready-review-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Review and send invoice {invoice_number}',
    'body_html' =>
        '<p>' . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' accepted {proposal_title}. Invoice '
        . NotifierHtml::link('{invoice_admin_link}', '{invoice_number}')
        . ' is ready and is being held for your review.</p>'
        . NotifierHtml::table([
            'Invoice' => '{invoice_number}',
            'Total'   => '{invoice_total}',
        ], 'Total')
        . NotifierHtml::button('{invoice_admin_link}', 'Review and send', 'primary')
        . NotifierHtml::note(
            'Next step for the work itself: '
            . NotifierHtml::link('{job_cta_link}', '{job_cta_label}') . '.'
        ),
];
