<?php
// src/Data/StockNotifiers/reply-thanks-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

// A saved reply: the email modal's Insert puts it in a draft, above
// the signature the draft already carries (Mail\SavedReplies).
return [
    'subject' => 'Thank you',
    'body_html' =>
        '<p>Hello {client_first_name},</p>'
        . '<p>Thank you for choosing {company_name}. It was a pleasure '
        . 'working with you, and we are here whenever you need us '
        . 'again.</p>',
];
