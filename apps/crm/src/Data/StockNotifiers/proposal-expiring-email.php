<?php
// src/Data/StockNotifiers/proposal-expiring-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Your {document_type} expires soon',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>This is a friendly reminder that your {document_type} will be '
        . 'expiring soon. If you would like to move forward, you can review and '
        . 'accept it using the link below.</p>'
        . NotifierHtml::button('{proposal_link}', 'View your {document_type}')
        . '<p>If you need more time or have any questions, just let us know.</p>'
        . '<p>{signoff}</p>',
];
