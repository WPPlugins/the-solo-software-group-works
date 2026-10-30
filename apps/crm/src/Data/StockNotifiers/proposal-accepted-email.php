<?php
// src/Data/StockNotifiers/proposal-accepted-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Accepted: {proposal_title}',
    'body_html' =>
        '<p>' . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' has accepted {proposal_title}. Invoice '
        . NotifierHtml::link('{invoice_admin_link}', '{invoice_number}')
        . ' already covers this work and has been brought up to date; '
        . 'nothing needs sending.</p>'
        . '<p>' . NotifierHtml::link('{proposal_admin_link}', 'View it in your CRM')
        . '</p>',
];
