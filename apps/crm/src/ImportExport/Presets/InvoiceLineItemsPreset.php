<?php
// src/ImportExport/Presets/InvoiceLineItemsPreset.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport\Presets;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;

/**
 * One row per line item, invoice header fields repeated so the
 * file pivots cleanly in a spreadsheet.
 */
final class InvoiceLineItemsPreset extends InvoiceExportPreset
{
    public static function id(): string
    {
        return 'line_items';
    }

    public static function label(): string
    {
        return 'Invoice line items';
    }

    public function columns(array $options): array
    {
        return [
            'Invoice Reference', 'Client', 'Issue Date', 'Status',
            'Item', 'Description', 'Quantity', 'Rate', 'Amount',
            'Sort Order', 'Currency',
        ];
    }

    public function batchContext(array $invoices, array $base): array
    {
        $base['line_items'] = (new InvoiceLineItemRepository())
            ->findByInvoiceIds(array_map(fn ($i) => (int) $i->id, $invoices));

        return $base;
    }

    public function invoiceRows(Invoice $invoice, array $ctx): iterable
    {
        $client = $ctx['clients'][(int) $invoice->client_id] ?? null;
        $items  = $ctx['line_items'][(int) $invoice->id] ?? [];

        foreach ($items as $item) {
            [$qty, $rate] = $this->quantityRate($item);

            yield [
                (string) $invoice->reference_number,
                $client ? (string) ($client->title ?? '') : '',
                $this->isoDate($invoice->issue_date),
                (string) $invoice->status,
                (string) ($item->title ?? ''),
                (string) ($item->description ?? ''),
                $qty,
                $rate,
                $this->money($item->amount),
                (string) (int) ($item->sort_order ?? 0),
                (string) ($invoice->currency ?? ''),
            ];
        }
    }
}
