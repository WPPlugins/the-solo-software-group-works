<?php
// src/Data/StockNotifiers/proposal-viewed-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => '{client_full_label} viewed {document_type}: {proposal_title}',
    'body_html' =>
        '<p>' . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' has viewed {document_type}: {proposal_title}.</p>'
        . '<p>No action is needed right now. You will be notified when they '
        . 'accept or decline.</p>'
        . '<p>' . NotifierHtml::link('{proposal_admin_link}', 'View it in your CRM')
        . '</p>',
];
