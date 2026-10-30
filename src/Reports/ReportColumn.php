<?php
// src/Reports/ReportColumn.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

/** One column of a report table: its key, label, cell type and alignment. */
final class ReportColumn
{
    public const TYPES = ['money', 'count', 'percent', 'text', 'date'];

    public function __construct(
        public string $key,
        public string $label,
        public string $type = 'text',
        public string $align = 'left',
    ) {
    }
}
