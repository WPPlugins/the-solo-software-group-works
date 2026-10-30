<?php
// src/ImportExport/Presets/InvoiceExportPreset.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport\Presets;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;

/**
 * One accounting export target per subclass.
 *
 * Invoice-rooted presets (generic, line items, QBO, Xero) let
 * InvoiceExportService drive the invoice pager and call
 * excludes() / batchContext() / invoiceRows() per batch.
 * Payments and credit notes root on their own repositories and
 * stream themselves through streamOwn(); the service hands them
 * the resolved scope (date bounds plus the invoice-id set when
 * scope is not All).
 *
 * Adding Wave, FreshBooks, or IIF later is one subclass here
 * plus a presets() map entry; options() is the seam for
 * target-specific inputs (the IIF account name, the Xero
 * account code) rendered by the export modal.
 */
abstract class InvoiceExportPreset
{
    abstract public static function id(): string;

    abstract public static function label(): string;

    /** @return string[] Offered file formats. */
    public static function formats(): array
    {
        return ['csv', 'xlsx'];
    }

    /**
     * Extra modal inputs this preset needs.
     *
     * @return array<int, array{key: string, label: string, type: string, default: string, choices?: array<string, string>}>
     */
    public static function options(): array
    {
        return [];
    }

    /** Column the date-range scope filters on. */
    public static function dateBasis(): string
    {
        return 'issue_date';
    }

    /** Helper text shown under the dataset select. */
    public static function helperText(): string
    {
        return '';
    }

    /** @return string[] Header row. */
    abstract public function columns(array $options): array;

    public function filename(string $ext): string
    {
        return 'tssg-' . static::id() . '-' . gmdate('Ymd') . '.' . $ext;
    }

    /** Whether the service's invoice pager drives this preset. */
    public function rootedOnInvoices(): bool
    {
        return true;
    }

    /**
     * Whether an in-scope invoice is excluded by this preset's
     * accounting rules. $reason receives the enumerable note the
     * preflight lists beside the invoice's reference number.
     */
    public function excludes(Invoice $invoice, ?string &$reason): bool
    {
        return false;
    }

    /**
     * Batch side loads keyed for invoiceRows(). $base carries
     * the service-provided context (clients, contacts, options).
     *
     * @param Invoice[] $invoices
     */
    public function batchContext(array $invoices, array $base): array
    {
        return $base;
    }

    /**
     * Emit this preset's rows for one invoice.
     *
     * @return iterable<array<int, ?string>>
     */
    public function invoiceRows(Invoice $invoice, array $ctx): iterable
    {
        return [];
    }

    /**
     * Self-rooted streaming for non-invoice presets.
     *
     * @param array $scope date_from, date_to, invoice_ids (null = all)
     * @param callable(array<int, ?string>): void $emit
     */
    public function streamOwn(array $scope, callable $emit): void
    {
    }

    // -- Shared formatting -------------------------------------------------

    protected function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    protected function isoDate(?string $value): string
    {
        $value = trim((string) $value);

        return $value === '' ? '' : substr($value, 0, 10);
    }

    protected function yesNo(mixed $value): string
    {
        return ((int) $value) === 1 ? 'Yes' : 'No';
    }

    /**
     * The entered document discount resolved to a currency
     * amount: percent discounts compute against the subtotal.
     */
    protected function discountValue(Invoice $invoice): float
    {
        $amount = (float) ($invoice->discount_amount ?? 0);

        if ($amount <= 0) {
            return 0.0;
        }

        if ((int) ($invoice->discount_is_percent ?? 0) === 1) {
            return round(((float) ($invoice->subtotal ?? 0)) * $amount / 100, 2);
        }

        return $amount;
    }

    /** Line quantity/rate pair; non-quantity lines export 1 x amount. */
    protected function quantityRate(object $item): array
    {
        if ((int) ($item->use_quantity_rate ?? 0) === 1) {
            return [
                $this->money($item->quantity ?? 1),
                $this->money($item->rate ?? 0),
            ];
        }

        return ['1', $this->money($item->amount ?? 0)];
    }
}
