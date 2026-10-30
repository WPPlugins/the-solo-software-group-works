<?php
// src/Data/StockNotifiers/proposal-followup-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Following up on your {document_type}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>We wanted to follow up on the {document_type} we sent recently, '
        . 'in case you have any questions. We would be glad to walk through any '
        . 'part of it with you.</p>'
        . NotifierHtml::button('{proposal_link}', 'View your {document_type}')
        . '<p>{signoff}</p>',
];
