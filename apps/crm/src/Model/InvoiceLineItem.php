<?php
// src/Model/InvoiceLineItem.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Crm\Service\InvoiceCarryForward;
use TSSG\Works\Utils\ValidationError;

/**
 * Invoice line item. Extends AbstractLineItem with
 * carry-forward flag for recurring billing, visibility
 * control, and proposal source tracking.
 *
 * Lines close with their invoice: once it is paid, cancelled,
 * superseded, or refunded, the money it states has been settled
 * and its lines stop taking edits.
 *
 * A Previous Balance line (line_kind carry_forward, with the invoice
 * it carries in carried_from_id) states another invoice's unpaid
 * balance, so its money is not typed: it follows that invoice until
 * its own goes out and is fixed from then on, and removing it gives
 * the balance back (InvoiceCarryForward; BILLING_WORKFLOW.md,
 * Carry-forward). is_carry_forward marks the same line for the
 * copies that leave it behind.
 */
class InvoiceLineItem extends AbstractLineItem
{
    /** The fields that state a line's money, closed on a Previous Balance line. */
    private const MONEY_FIELDS = ['amount', 'quantity', 'rate', 'use_quantity_rate', 'rate_basis'];

    protected function fieldTypes(): array
    {
        return array_merge(parent::fieldTypes(), [
            'is_carry_forward' => 'bool',
            'visible'          => 'bool',
            'carried_from_id'  => 'fk',
        ]);
    }

    public function isCarryForward(): bool
    {
        return (bool) ($this->is_carry_forward ?? false);
    }

    /** Whether the line carries another invoice's balance and still names it. */
    public function carriesBalance(): bool
    {
        return $this->lineKind() === self::KIND_CARRY_FORWARD && (int) ($this->carried_from_id ?? 0) > 0;
    }

    /**
     * A late fee, and the Previous Balance line a recurring cycle
     * carries forward: the invoice it came from already charged tax
     * on what it carries, so taxing it again would tax the same sale
     * twice (CRM_V2.md, section 11; the owner's decision of 10
     * November 2026).
     */
    public function startsNotTaxable(): bool
    {
        return parent::startsNotTaxable() || $this->isCarryForward() || $this->lineKind() === self::KIND_CARRY_FORWARD;
    }

    /** The badge on a Previous Balance row, the invoice it comes from; '' for any other line. */
    public function carriedBadge(): string
    {
        $earlier = InvoiceCarryForward::earlierOf($this);

        return $earlier === null ? '' : 'From ' . ($earlier->reference_number ?: 'an earlier invoice');
    }

    /**
     * The sentence under a Previous Balance line's amount, which is
     * also why a typed amount is refused; '' for any other line.
     */
    public function carriedNote(): string
    {
        $earlier = InvoiceCarryForward::earlierOf($this);
        if ($earlier === null) {
            return '';
        }

        return 'Follows ' . ($earlier->reference_number ?: 'the earlier invoice') . '. Remove the line to bill that invoice on its own.';
    }

    /**
     * A Previous Balance line takes no typed money: the amount is the
     * earlier invoice's to state. Its wording and its tax switch stay
     * a person's (the editor closes the same fields).
     */
    public function validateField(string $key, mixed $value): true|ValidationError
    {
        if (in_array($key, self::MONEY_FIELDS, true) && $this->carriesBalance()) {
            return ValidationError::validation(field: $key, message: $this->carriedNote());
        }

        return parent::validateField($key, $value);
    }

    /**
     * Removing a Previous Balance line gives the balance back to the
     * invoice it carried. A settled invoice keeps every line
     * (AbstractLineItem::deleteRefusal()), this one first of all: the
     * balance was collected with it, and taking the line off would
     * hand the debt back to an invoice the client already paid for.
     */
    public function delete(): bool
    {
        if ($this->deleteRefusal() !== null) {
            return false;
        }

        $earlierId = $this->carriesBalance() ? (int) $this->carried_from_id : 0;

        if (!parent::delete()) {
            return false;
        }

        InvoiceCarryForward::settle($earlierId);

        return true;
    }

    /** Put back (the editor's undo), a Previous Balance line takes the balance again. */
    public function restore(): bool
    {
        if (!parent::restore()) {
            return false;
        }

        if ($this->carriesBalance()) {
            InvoiceCarryForward::settle((int) $this->carried_from_id);
        }

        return true;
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

    public function documentClientId(): ?int
    {
        $invoice = $this->invoice_id ? Invoice::find((int) $this->invoice_id) : null;

        return $invoice !== null && $invoice->client_id ? (int) $invoice->client_id : null;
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
