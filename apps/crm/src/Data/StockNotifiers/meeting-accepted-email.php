<?php
// src/Data/StockNotifiers/meeting-accepted-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

/**
 * Sent to the admin when a client accepts a meeting request, so
 * the meeting is now on the books.
 */
return [
    'subject'   => 'Accepted: {meeting_title} with {client_full_label}',
    'body_html' =>
        NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' accepted your meeting request.'
        . NotifierHtml::table([
            'Meeting' => '{meeting_title}',
            'When'    => '{meeting_date} at {meeting_time}',
            'Client'  => '{client_full_label}',
        ], 'When')
        . NotifierHtml::button('{meeting_ics_link}', 'Add to calendar', 'teal')
        . NotifierHtml::note(
            'The full history is on the client record: {meeting_admin_link}'
        ),
];
