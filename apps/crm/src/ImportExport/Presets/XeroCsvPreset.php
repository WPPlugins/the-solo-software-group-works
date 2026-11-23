<?php
// src/ImportExport/Presets/XeroCsvPreset.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport\Presets;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Crm\Repository\InvoiceRepository;

/**
 * Xero sales-invoice import CSV.
 *
 * Headers match Xero's template (verified July 2026). Xero
 * accepts negative line amounts while the invoice total stays
 * non-negative, so deposit applications and document discounts
 * export as trailing negative lines and the pair of deposit
 * invoice + parent sums to the true job total. Tax rides as a
 * trailing "Sales Tax" line under the chosen TaxType.
 *
 * Xero's date format is region-dependent (DD/MM/YYYY per its
 * own help, MM/DD/YYYY for US organisations), so it is a modal
 * option, as are the AccountCode and TaxType every row carries;
 * both must match values configured in the Xero organisation
 * exactly. Xero recommends at most 500 rows per file; the
 * preflight warns past that.
 */
final class XeroCsvPreset extends InvoiceExportPreset
{
    public const MAX_ROWS = 500;

    public static function id(): string
    {
        return 'xero';
    }

    public static function label(): string
    {
        return 'Xero (CSV)';
    }

    public static function formats(): array
    {
        return ['csv'];
    }

    public static function helperText(): string
    {
        return 'AccountCode and TaxType must match values configured in your Xero organisation exactly. Xero recommends at most 500 rows per file. Deposits and discounts export as negative lines, which Xero accepts.';
    }

    public static function options(): array
    {
        return [
            [
                'key'     => 'xero_account_code',
                'label'   => 'Sales account code',
                'type'    => 'text',
                'default' => '200',
            ],
            [
                'key'     => 'xero_tax_type',
                'label'   => 'Tax type',
                'type'    => 'text',
                'default' => 'Tax Exempt',
            ],
            [
                'key'     => 'xero_date_format',
                'label'   => 'Date format',
                'type'    => 'select',
                'default' => 'dmy',
                'choices' => [
                    'dmy' => 'DD/MM/YYYY',
                    'mdy' => 'MM/DD/YYYY (US organisations)',
                ],
            ],
        ];
    }

    public function columns(array $options): array
    {
        return [
            'ContactName', 'InvoiceNumber', 'InvoiceDate', 'DueDate',
            'Description', 'Quantity', 'UnitAmount', 'AccountCode', 'TaxType',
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

        return false;
    }

    public function batchContext(array $invoices, array $base): array
    {
        $ids = array_map(fn ($i) => (int) $i->id, $invoices);

        $base['line_items'] = (new InvoiceLineItemRepository())
            ->findByInvoiceIds($ids);

        // Deposit children referenced by the parents' trailing
        // negative lines, keyed by parent id.
        $base['deposit_refs'] = (new InvoiceRepository())
            ->depositChildReferences($ids);

        return $base;
    }

    public function invoiceRows(Invoice $invoice, array $ctx): iterable
    {
        $client  = $ctx['clients'][(int) $invoice->client_id] ?? null;
        $options = $ctx['options'];

        $account = (string) ($options['xero_account_code'] ?? '200');
        $taxType = (string) ($options['xero_tax_type'] ?? 'Tax Exempt');
        $format  = ($options['xero_date_format'] ?? 'dmy') === 'mdy' ? 'm/d/Y' : 'd/m/Y';

        $head = [
            $client ? (string) ($client->title ?? '') : '',
            (string) $invoice->reference_number,
            $this->xeroDate($invoice->issue_date, $format),
            $this->xeroDate($invoice->due_date, $format),
        ];

        $tail = [$account, $taxType];

        $items = $ctx['line_items'][(int) $invoice->id] ?? [];

        foreach ($items as $item) {
            [$qty, $rate] = $this->quantityRate($item);

            $description = trim((string) ($item->title ?? ''));
            $extra       = trim(preg_replace('/\s+/', ' ', (string) ($item->description ?? '')));
            if ($extra !== '') {
                $description .= ' - ' . $extra;
            }

            yield [...$head, $description, $qty, $rate, ...$tail];
        }

        $deposit = (float) ($invoice->deposit_applied ?? 0);
        if ($deposit > 0) {
            $ref   = $ctx['deposit_refs'][(int) $invoice->id] ?? '';
            $label = 'Deposit applied' . ($ref !== '' ? ' (ref ' . $ref . ')' : '');

            yield [...$head, $label, '1', '-' . $this->money($deposit), ...$tail];
        }

        $discount = $this->discountValue($invoice);
        if ($discount > 0) {
            $label = 'Discount';
            if (trim((string) ($invoice->discount_code ?? '')) !== '') {
                $label .= ' (' . trim((string) $invoice->discount_code) . ')';
            }

            yield [...$head, $label, '1', '-' . $this->money($discount), ...$tail];
        }

        $salesTax = $this->salesTax($invoice, $items);
        if ($salesTax > 0) {
            yield [...$head, 'Sales Tax', '1', $this->money($salesTax), ...$tail];
        }
    }

    private function xeroDate(?string $value, string $format): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $ts = strtotime($value);

        return $ts === false ? '' : gmdate($format, $ts);
    }
}
