<?php
// src/ImportExport/Presets/GenericInvoicesPreset.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport\Presets;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;

/**
 * The complete invoice record, one row per invoice. Includes
 * every non-draft invoice regardless of status (a status column
 * rides along; the reader filters), so this dataset is the full
 * book of record next to the deliberately narrowed QBO and Xero
 * targets.
 */
final class GenericInvoicesPreset extends InvoiceExportPreset
{
    public static function id(): string
    {
        return 'generic_invoices';
    }

    public static function label(): string
    {
        return 'Invoices (all fields)';
    }

    public function columns(array $options): array
    {
        return [
            'Reference', 'Title', 'Client', 'Contact', 'Status',
            'Issue Date', 'Due Date', 'Subtotal', 'Discount Amount',
            'Discount Code', 'Tax Rate', 'Tax Amount', 'Total',
            'Amount Paid', 'Credits Applied', 'Deposit Applied',
            'Balance Due', 'Currency', 'Sent At', 'Paid At',
            'Is Deposit', 'Is Recurring', 'Created At',
        ];
    }

    public function invoiceRows(Invoice $invoice, array $ctx): iterable
    {
        $client  = $ctx['clients'][(int) $invoice->client_id] ?? null;
        $contact = $ctx['contacts'][(int) ($invoice->contact_id ?? 0)] ?? null;

        yield [
            (string) $invoice->reference_number,
            (string) ($invoice->title ?? ''),
            $client ? (string) ($client->title ?? '') : '',
            $contact ? trim(($contact->first_name ?? '') . ' ' . ($contact->last_name ?? '')) : '',
            (string) $invoice->status,
            $this->isoDate($invoice->issue_date),
            $this->isoDate($invoice->due_date),
            $this->money($invoice->subtotal),
            $this->money($invoice->discount_amount),
            (string) ($invoice->discount_code ?? ''),
            $this->percent($invoice->tax_rate),
            $this->money($invoice->tax_amount),
            $this->money($invoice->total),
            $this->money($invoice->amount_paid),
            $this->money($invoice->credits_applied),
            $this->money($invoice->deposit_applied),
            $this->money($invoice->balance_due),
            (string) ($invoice->currency ?? ''),
            $this->isoDate($invoice->sent_at),
            $this->isoDate($invoice->paid_at),
            $this->yesNo($invoice->is_deposit),
            $this->yesNo($invoice->is_recurring),
            $this->isoDate($invoice->created_at),
        ];
    }
}
