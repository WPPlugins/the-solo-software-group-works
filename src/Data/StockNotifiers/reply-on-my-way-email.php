<?php
// src/Data/StockNotifiers/reply-on-my-way-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

// A saved reply: the email modal's Insert puts it in a draft, above
// the signature the draft already carries (Mail\SavedReplies).
return [
    'subject' => 'On my way',
    'body_html' =>
        '<p>Hello {client_first_name},</p>'
        . '<p>I am on my way and should be with you shortly.</p>',
];
