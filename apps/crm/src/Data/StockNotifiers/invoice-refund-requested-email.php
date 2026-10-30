<?php
// src/Data/StockNotifiers/invoice-refund-requested-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Refund requested on invoice {invoice_number}',
    'body_html' =>
        '<p>' . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' has requested a refund on invoice '
        . NotifierHtml::link('{invoice_admin_link}', '{invoice_number}')
        . '.</p>'
        . NotifierHtml::table([
            'Amount requested' => '{refund_amount}',
            'Reason given'     => '{refund_reason}',
            'Invoice total'    => '{invoice_total}',
        ], 'Amount requested')
        . NotifierHtml::button('{invoice_admin_link}', 'Review the request', 'refund')
        . NotifierHtml::note(
            'Approve or deny the request from the refund panel on the '
            . 'invoice. The client has been told the request is under '
            . 'review and is notified either way.'
        ),
];
