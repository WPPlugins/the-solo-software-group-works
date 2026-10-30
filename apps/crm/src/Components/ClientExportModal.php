<?php
// src/Components/ClientExportModal.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\ImportExport\Writers\XlsxExportWriter;

/**
 * Client export modal. Mounted on the clients list for admins
 * and opened from the header Export action by record-export.js,
 * which lifts the live list state for the Current filters scope
 * and the checked row ids for Selected.
 */
class ClientExportModal extends Component
{
    public bool $xlsxAvailable;

    public function __construct()
    {
        $this->xlsxAvailable = XlsxExportWriter::available();
    }

    public function render()
    {
        return 'admin.modules.client.client-export-modal';
    }
}
