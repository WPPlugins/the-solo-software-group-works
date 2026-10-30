<?php
// src/Data/StockNotifiers/proposal-expired-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Expired: {proposal_title}',
    'body_html' =>
        '<p>{proposal_title} for '
        . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' has expired without a response.</p>'
        . '<p>' . NotifierHtml::link('{proposal_admin_link}', 'Open it in your CRM')
        . ' to revise and resend, or reach out to the client directly.</p>',
];
