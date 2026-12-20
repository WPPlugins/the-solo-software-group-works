<?php
// src/Data/StockNotifiers/meeting-confirmed-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

/**
 * Sent to the client when the admin accepts the alternative time
 * the client proposed, and when a meeting is kept as one the client
 * already agreed to (MeetingService::sendConfirmation()).
 */
return [
    'subject'   => 'Confirmed: {meeting_title}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>The time you suggested works. Your meeting with '
        . '{sender_name} from <strong>{company_name}</strong> is '
        . 'confirmed.</p>'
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
