<?php
// src/Data/StockNotifiers/task-completed-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

/**
 * The completion notes are the client-facing account of the work.
 * A task title is an internal checklist label, so the reference
 * number carries identity here instead.
 */
return [
    'subject'   => 'An update on your project with {company_name}',
    'body_html' =>
        '<p>Hello {recipient_greeting_name},</p>'
        . '<p>An item on your project with <strong>{company_name}</strong> '
        . 'is finished.</p>'
        . NotifierHtml::table([
            'Project'      => '{job_reference}',
            'Completed by' => '{completed_by}',
        ], 'Project')
        . '{task_notes}'
        . '{task_photos}'
        . NotifierHtml::note(
            'If you have any questions about this work, just reach out '
            . 'and we will be glad to help.'
        )
        . '<p>{signoff}</p>',
];
