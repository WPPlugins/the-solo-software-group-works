<?php
// src/Data/StockNotifiers/meeting-request-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

/**
 * Sent to the client when an admin proposes a meeting. The link
 * opens the public respond page where they can accept, decline,
 * or counter with another time.
 */
return [
    'subject'   => 'Meeting request from {company_name}: {meeting_title}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>{sender_name} from <strong>{company_name}</strong> would like '
        . 'to find a time to meet with you. Here is the proposal.</p>'
        . NotifierHtml::table([
            'Meeting' => '{meeting_title}',
            'When'    => '{meeting_date} at {meeting_time}',
        ], 'When')
        . NotifierHtml::button('{meeting_link}', 'View meeting request', 'primary')
        . NotifierHtml::note(
            'If this time works you can confirm in a single tap. If it '
            . 'does not, the same page lets you suggest one that suits '
            . 'you better.'
        )
        . '<p>{signoff}</p>',
];
