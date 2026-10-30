<?php
// src/Components/ClientImportModal.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Crm\ImportExport\ClientImportFields;
use TSSG\Works\ImportExport\Readers\XlsxRowReader;

/**
 * Client import wizard modal. Mounted on the clients list for
 * admins and opened from the header Import action by
 * client-import.js, which drives the three steps: upload, map,
 * run.
 *
 * The mapping row template ships with the field select fully
 * populated server side; the JS clones it per detected column
 * and only sets text and the suggested value, so no markup is
 * built in JavaScript.
 */
class ClientImportModal extends Component
{
    /** @var array<string, string> canonical key => label */
    public array $fields;

    public bool $xlsxAvailable;
    public string $accept;
    public string $formatsLabel;
    public int $maxMb;
    public string $maxRows;

    public function __construct()
    {
        $this->fields        = ClientImportFields::labels();
        $this->xlsxAvailable = XlsxRowReader::available();

        $this->accept = $this->xlsxAvailable
            ? '.csv,.xlsx,.ods,.vcf'
            : '.csv,.vcf';

        $this->formatsLabel = $this->xlsxAvailable
            ? 'CSV, Excel (.xlsx), OpenDocument (.ods), or vCard (.vcf)'
            : 'CSV or vCard (.vcf)';

        $this->maxMb   = 10;
        $this->maxRows = number_format(10000);
    }

    public function render()
    {
        return 'admin.modules.client.client-import-modal';
    }
}
