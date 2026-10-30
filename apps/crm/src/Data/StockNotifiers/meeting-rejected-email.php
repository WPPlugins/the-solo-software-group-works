<?php
// src/Data/StockNotifiers/meeting-rejected-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

/**
 * Sent to the admin when a client declines. {reject_reason}
 * arrives pre-rendered as a paragraph, or empty, from
 * MeetingViewController.
 */
return [
    'subject'   => 'Declined: {meeting_title} with {client_full_label}',
    'body_html' =>
        NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' declined your meeting request.'
        . NotifierHtml::table([
            'Meeting' => '{meeting_title}',
            'Was'     => '{meeting_date}',
            'Client'  => '{client_full_label}',
        ], 'Meeting')
        . '{reject_reason}'
        . NotifierHtml::button('{meeting_admin_link}', 'Open in CRM', 'periwinkle')
        . NotifierHtml::note(
            'You can follow up or send a new request whenever you are '
            . 'ready.'
        ),
];
