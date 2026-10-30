<?php
// src/Model/InvoiceLineItem.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;

/**
 * Invoice line item. Extends AbstractLineItem with
 * carry-forward flag for recurring billing, visibility
 * control, and proposal source tracking.
 *
 * Lines close with their invoice: once it is paid, cancelled,
 * superseded, or refunded, the money it states has been settled
 * and its lines stop taking edits.
 */
class InvoiceLineItem extends AbstractLineItem
{
    protected function fieldTypes(): array
    {
        return array_merge(parent::fieldTypes(), [
            'is_carry_forward' => 'bool',
            'visible'          => 'bool',
        ]);
    }

    public function isCarryForward(): bool
    {
        return (bool) ($this->is_carry_forward ?? false);
    }

    public function isVisible(): bool
    {
        return (bool) ($this->visible ?? true);
    }

    public function hasProposalSource(): bool
    {
        return !empty($this->source_proposal_id);
    }

    // -- Parent lock

    public function parentIsLocked(): bool
    {
        $invoice = $this->invoice_id
            ? Invoice::find((int) $this->invoice_id)
            : null;

        return $invoice !== null && $invoice->isTerminal();
    }

    public function parentLockReason(): string
    {
        return 'This invoice is settled and its line items cannot be changed.';
    }

    
    public static function findByInvoice(int $invoiceId): array
    {
        return static::repo()?->findByInvoice($invoiceId) ?? [];
    }

    protected static function repositoryClass(): string
    {
        return InvoiceLineItemRepository::class;
    }
}
