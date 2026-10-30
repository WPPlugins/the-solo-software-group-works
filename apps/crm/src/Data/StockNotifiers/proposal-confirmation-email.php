<?php
// src/Data/StockNotifiers/proposal-confirmation-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Thank you for accepting your {document_type}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>Thank you for accepting your {document_type}. We appreciate '
        . 'your business and look forward to working with you. '
        . '{credit_status_line}</p>'
        . NotifierHtml::button(
            '{proposal_link}',
            'View your signed {document_type}',
            'secondary'
        )
        . '{deposit_cta}'
        . '<p>If you have any questions, just reach out and we will be glad to '
        . 'help.</p>'
        . '<p>{signoff}</p>',
];
