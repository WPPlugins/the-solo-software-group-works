<?php
// src/Data/StockNotifiers/project-due-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject'   => 'Due today: {project_name}',
    'body_html' =>
        '<p>'
        . NotifierHtml::link('{project_admin_link}', '{project_name}')
        . ' for '
        . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' has reached its due date.</p>'
        . NotifierHtml::table([
            'Project' => '{project_name}',
            'Client'  => '{client_full_label}',
            'Due'     => '{project_due_date}',
        ], 'Due')
        . NotifierHtml::button('{project_admin_link}', 'Open project in CRM', 'periwinkle'),
];
