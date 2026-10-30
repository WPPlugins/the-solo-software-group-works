<?php
// src/Data/StockNotifiers/welcome-client-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'Thank you for choosing {company_name}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>Thank you for choosing {company_name}. We are glad to have you '
        . 'as a client and look forward to working together.</p>'
        . '{consent_block}{verify_block}{subscribe_block}'
        . '<p>If you have any questions, just reach out and we will be glad to '
        . 'help.</p>'
        . NotifierHtml::note(
            'If this reached you by mistake, let us know and we will '
            . 'correct our records.'
        )
        . '<p>{signoff}</p>',
];
