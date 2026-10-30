<?php
// src/Data/StockNotifiers/project-reminder-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject'   => 'Starting soon: {project_name}',
    'body_html' =>
        '<p>'
        . NotifierHtml::link('{project_admin_link}', '{project_name}')
        . ' for '
        . NotifierHtml::link('{client_admin_link}', '{client_full_label}')
        . ' is coming up.</p>'
        . NotifierHtml::table([
            'Project' => '{project_name}',
            'Client'  => '{client_full_label}',
            'Starts'  => '{project_start_date}',
            'Due'     => '{project_due_date}',
        ], 'Starts')
        . NotifierHtml::button('{project_admin_link}', 'Open project in CRM', 'periwinkle'),
];
