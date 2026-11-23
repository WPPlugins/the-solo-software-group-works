<?php
// src/Data/StockNotifiers/af-bill-due-mms.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

return [
    'body_text' =>
        'Due {bill_due_date}: bill {bill_number} from {bill_vendor}, '
        . '{bill_balance} owed. Open in Books: {bill_admin_link}',
];
