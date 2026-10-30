<?php
// src/Data/StockNotifiers/task-due-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject'   => 'Task due: {task_title} on {project_name}',
    'body_html' =>
        '<p>A task on '
        . NotifierHtml::link('{project_admin_link}', '{project_name}')
        . ' is due.</p>'
        . NotifierHtml::table([
            'Task'    => '{task_title}',
            'Project' => '{project_name}',
            'Due'     => '{project_due_date}',
        ], 'Due')
        . NotifierHtml::button('{project_admin_link}', 'Open project in CRM', 'periwinkle'),
];
