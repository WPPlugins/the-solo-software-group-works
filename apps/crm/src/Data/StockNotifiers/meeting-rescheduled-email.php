<?php
// src/Data/StockNotifiers/meeting-rescheduled-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

/**
 * Sent to the admin when a client proposes an alternative time.
 * {meeting_admin_link} deep-links into the response modal where
 * the admin can accept, counter, or cancel.
 */
return [
    'subject'   => 'New time proposed: {meeting_title}',
    'body_html' =>
        NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' proposed a different time for your meeting.'
        . NotifierHtml::table([
            'Meeting'  => '{meeting_title}',
            'Proposed' => '{meeting_date} at {meeting_time}',
            'Client'   => '{client_full_label}',
        ], 'Proposed')
        . NotifierHtml::button('{meeting_admin_link}', 'Review and respond', 'periwinkle')
        . NotifierHtml::note(
            'The client is waiting to hear back, so a prompt reply keeps '
            . 'the scheduling moving.'
        ),
];
