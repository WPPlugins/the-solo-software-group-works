<?php
// src/ImportExport/Presets/InvoiceLineItemsPreset.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport\Presets;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;

/**
 * One row per line item, invoice header fields repeated so the
 * file pivots cleanly in a spreadsheet. Each row ends with what the
 * line was charged in tax (CRM_V2.md, section 11): whether it was
 * taxed, at what percentage and how much. The three columns close
 * the row so every earlier column keeps its place.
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
            'Sort Order', 'Currency', 'Taxable', 'Tax Rate', 'Tax Amount',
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
            // Taxed is the switch and a rate: a taxable line on an
            // invoice that carries no rate was charged nothing.
            $taxed = !empty($item->taxable) && (float) ($item->tax_rate ?? 0) > 0;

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
                $this->yesNo($taxed ? 1 : 0),
                $taxed ? $this->percent($item->tax_rate) : '',
                $this->money($taxed ? $item->tax_amount : 0),
            ];
        }
    }
}
