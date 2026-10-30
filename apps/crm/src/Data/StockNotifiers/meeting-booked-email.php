<?php
// src/Data/StockNotifiers/meeting-booked-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

/**
 * Receipt to the client when they accept the proposed time
 * directly, as distinct from the admin accepting their counter.
 */
return [
    'subject'   => 'Confirmed: {meeting_title}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>Thank you for confirming. Your meeting with {sender_name} '
        . 'from <strong>{company_name}</strong> is set.</p>'
        . NotifierHtml::table([
            'Meeting' => '{meeting_title}',
            'When'    => '{meeting_date} at {meeting_time}',
        ], 'When')
        . NotifierHtml::button('{meeting_ics_link}', 'Add to calendar', 'teal')
        . NotifierHtml::note(
            'Need to make a change? Review the meeting any time at '
            . '{meeting_link}, or simply reply to this email.'
        )
        . '<p>{signoff}</p>',
];
