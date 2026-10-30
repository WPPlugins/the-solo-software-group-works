<?php
// src/Data/StockNotifiers/meeting-cancelled-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

/**
 * Sent to the client when the admin cancels a confirmed meeting.
 * An unanswered request that is cancelled does not notify the
 * client; it simply retires their respond link.
 */
return [
    'subject'   => 'Cancelled: {meeting_title}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>We wanted to let you know that the following meeting with '
        . '{sender_name} from <strong>{company_name}</strong> has been '
        . 'cancelled.</p>'
        . NotifierHtml::table([
            'Meeting' => '{meeting_title}',
            'Was'     => '{meeting_date} at {meeting_time}',
        ], 'Was')
        . NotifierHtml::note(
            'Our apologies for any inconvenience. If a meeting would '
            . 'still be helpful, just reach out and we will find a new '
            . 'time that works for you.'
        )
        . '<p>{signoff}</p>',
];
