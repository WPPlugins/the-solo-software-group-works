<?php
// src/Data/StockNotifiers/proposal-rejected-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => '{document_type_label} Declined: {proposal_title}',
    'body_html' =>
        '<p>' . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' has declined {document_type}: {proposal_title}.</p>'
        . '{reject_reason}'
        . '<p>' . NotifierHtml::link('{proposal_admin_link}', 'Open it in your CRM')
        . ' to revise and resend.</p>',
];
