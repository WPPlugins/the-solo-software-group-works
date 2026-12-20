<?php
// src/Data/StockNotifiers/reply-quote-follow-up-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

// A saved reply: the email modal's Insert puts it in a draft, above
// the signature the draft already carries (Mail\SavedReplies).
return [
    'subject' => 'Following up on your quote',
    'body_html' =>
        '<p>Hello {client_first_name},</p>'
        . '<p>I wanted to follow up on the quote I sent over. Do you have '
        . 'any questions, or would you like to go ahead?</p>'
        . '<p>I am happy to talk it through whenever suits you.</p>',
];
