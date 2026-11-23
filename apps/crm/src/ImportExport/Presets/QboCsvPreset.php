<?php
// src/ImportExport/Presets/QboCsvPreset.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport\Presets;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;

/**
 * QuickBooks Online invoice-import CSV.
 *
 * Headers match Intuit's sample file (verified against the live
 * import screen, July 2026). QBO's importer rejects negative
 * charge lines outright, so invoices carrying a deposit
 * application or a document discount are excluded here rather
 * than exported broken: a rejected adjustment line would import
 * the parent whole while the deposit invoice also imports,
 * silently double-counting. The preflight enumerates every
 * excluded reference so the operator's books are never quietly
 * incomplete; the generic dataset remains the complete record.
 *
 * Verified QBO limits: 100 invoices / 1,000 rows per file, and
 * accounts with sales tax enabled cannot use invoice import at
 * all. Tax rides as a trailing positive "Sales Tax" line, which
 * the importer accepts. Amounts assume the QBO home currency.
 */
final class QboCsvPreset extends InvoiceExportPreset
{
    public const MAX_INVOICES = 100;
    public const MAX_ROWS     = 1000;

    public static function id(): string
    {
        return 'qbo';
    }

    public static function label(): string
    {
        return 'QuickBooks Online (CSV)';
    }

    public static function formats(): array
    {
        return ['csv'];
    }

    public static function helperText(): string
    {
        return 'Invoices with a deposit applied or a document discount are excluded: QuickBooks rejects negative import lines. QuickBooks accepts at most 100 invoices / 1,000 rows per file, and accounts with sales tax enabled cannot use invoice import. Amounts assume your QuickBooks home currency. The Invoices (all fields) dataset remains the complete record.';
    }

    public function columns(array $options): array
    {
        return [
            'InvoiceNo', 'Customer', 'InvoiceDate', 'DueDate',
            'Item(Product/Service)', 'ItemDescription',
            'ItemQuantity', 'ItemRate', 'ItemAmount',
        ];
    }

    public function excludes(Invoice $invoice, ?string &$reason): bool
    {
        if (in_array($invoice->status, [Invoice::STATUS_CANCELLED, Invoice::STATUS_SUPERSEDED], true)) {
            $reason = $invoice->status;
            return true;
        }

        if (!empty($invoice->consolidated_into_id)) {
            $reason = 'consolidated into another invoice';
            return true;
        }

        if ((float) ($invoice->deposit_applied ?? 0) > 0) {
            $reason = 'deposit applied (QBO rejects negative lines)';
            return true;
        }

        if ((float) ($invoice->discount_amount ?? 0) > 0) {
            $reason = 'document discount (QBO rejects negative lines)';
            return true;
        }

        return false;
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

        $head = [
            (string) $invoice->reference_number,
            $client ? (string) ($client->title ?? '') : '',
            $this->qboDate($invoice->issue_date),
            $this->qboDate($invoice->due_date),
        ];

        $items = $ctx['line_items'][(int) $invoice->id] ?? [];

        foreach ($items as $item) {
            [$qty, $rate] = $this->quantityRate($item);

            yield [
                ...$head,
                (string) ($item->title ?? ''),
                $this->singleLine($item->description ?? ''),
                $qty,
                $rate,
                $this->money($item->amount),
            ];
        }

        $salesTax = $this->salesTax($invoice, $items);
        if ($salesTax > 0) {
            $tax = $this->money($salesTax);

            yield [...$head, 'Sales Tax', '', '1', $tax, $tax];
        }
    }

    private function qboDate(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $ts = strtotime($value);

        return $ts === false ? '' : gmdate('n/j/Y', $ts);
    }

    private function singleLine(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', $value));
    }
}
