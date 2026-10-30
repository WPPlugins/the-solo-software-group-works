<?php
// src/Components/InvoiceExportModal.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Crm\ImportExport\InvoiceExportService;
use TSSG\Works\ImportExport\Writers\XlsxExportWriter;

/**
 * Accounting export modal for the invoice list. One dataset
 * select drives everything else: available formats, the
 * preset's own option inputs, the date-basis note, and whether
 * the QBO/Xero preflight gates the download. All of that ships
 * as data attributes rendered here so record-export.js only
 * toggles visibility.
 */
class InvoiceExportModal extends Component
{
    /**
     * @var array<int, array{id: string, label: string, formats: string,
     *      basis: string, helper: string, preflight: bool,
     *      options: array<int, array{key: string, label: string, type: string,
     *      default: string, choices?: array<string, string>}>}>
     */
    public array $presets;

    public bool $xlsxAvailable;

    public function __construct()
    {
        $this->xlsxAvailable = XlsxExportWriter::available();
        $this->presets       = [];

        foreach (InvoiceExportService::presets() as $id => $class) {
            $this->presets[] = [
                'id'        => $id,
                'label'     => $class::label(),
                'formats'   => implode(',', $class::formats()),
                'basis'     => str_replace('_', ' ', $class::dateBasis()),
                'helper'    => $class::helperText(),
                'preflight' => in_array($id, ['qbo', 'xero'], true),
                'options'   => $class::options(),
            ];
        }
    }

    public function render()
    {
        return 'admin.modules.invoice.invoice-export-modal';
    }
}
