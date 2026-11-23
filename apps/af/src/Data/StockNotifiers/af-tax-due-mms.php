<?php
// src/Data/StockNotifiers/af-tax-due-mms.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

return [
    'body_text' =>
        'Due {tax_due_date}: sales tax for {tax_agency}, {tax_period}, '
        . '{tax_net_due} due. Open in Books: {tax_admin_link}',
];
