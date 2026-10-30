<?php
// src/Data/StockNotifiers/proposal-requested-email.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

use TSSG\Works\Utils\NotifierHtml;

return [
    'subject' => 'New request from {client_name}',
    'body_html' =>
        '<p>' . NotifierHtml::link('{client_admin_link}', '{client_name}')
        . ' has requested a new quote.</p>'
        . '<p>' . NotifierHtml::link(
            '{client_new_proposal_link}',
            'Start a quote with their details prefilled'
        )
        . ' when you have a moment.</p>',
];
