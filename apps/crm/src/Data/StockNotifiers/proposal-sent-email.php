<?php
// src/Data/StockNotifiers/proposal-sent-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Your {document_type} from {company_name} is ready',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>Thank you for the opportunity to work with you. Your '
        . '{document_type} from {company_name} is ready for your review.</p>'
        . NotifierHtml::button('{proposal_link}', 'View your {document_type}')
        . '<p>Please take a moment to look it over. If you have any questions '
        . 'or would like to discuss the details, just reach out and we will be '
        . 'glad to help.</p>'
        . '<p>{signoff}</p>',
];
