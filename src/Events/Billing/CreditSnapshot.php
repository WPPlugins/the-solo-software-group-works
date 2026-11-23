<?php
// src/Events/Billing/CreditSnapshot.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

/**
 * A credit note: the client it credits, the invoice it came from,
 * the invoice it was applied to and the payment that refunded it,
 * each by reference or id, so the ledger needs no CRM lookup.
 * Version 2 (3 November 2026) adds sourceKind, reduction or
 * overpayment or null for a note raised by hand, which decides
 * whether the ledger posts a sales return or reclassifies a
 * receivable, and refundMethod, stripe or other, which names the
 * cash account a cash-out leaves from (the Books repo's POSTING.md
 * 3). Both are in the fingerprint because both change the posting.
 * Version 3 (13 November 2026) adds sourceInvoiceId and
 * appliedInvoiceId, the two invoices by id beside their references.
 * A ledger resolves a reference through the invoice's own posting,
 * and an invoice dated before the ledger's start that owes nothing
 * has none, so only the id can name the receivable leg a credit
 * takes off it. Both stay out of the fingerprint: each names the
 * invoice its reference already names, so no revision moves.
 * Version 4 (15 November 2026) adds issuedOn, the day the credit
 * arose as 'Y-m-d', and splitFromId, the credit a split took this
 * one from. A credit that arose before a ledger's start and was
 * still on account that day is an opening balance, which only the
 * day it arose can say: updatedAt is the day of its last change
 * (the Books repo's modules/setup.md 5, Credits from before the
 * start date). Neither moves once the credit exists, so both stay
 * out of the fingerprint. From the same day sourceKind has two
 * more values, with no change of version since the field's type is
 * the same: payment, money a client paid that no invoice had used,
 * and goodwill, a credit the business gave, which comes off an
 * invoice and is never paid out (the CRM's CREDIT_NOTES.md, Two
 * kinds of credit).
 */
final class CreditSnapshot extends AbstractSnapshot
{
    public const VERSION = 4;

    public function __construct(
        public readonly int $id,
        public readonly string $reference,
        public readonly int $clientId,
        public readonly string $amount,
        public readonly string $status,
        public readonly ?string $sourceInvoiceReference,
        public readonly ?string $appliedInvoiceReference,
        public readonly ?int $refundPaymentId,
        public readonly ?string $reason,
        public readonly string $updatedAt,
        public readonly ?string $sourceKind = null,
        public readonly ?string $refundMethod = null,
        public readonly ?int $sourceInvoiceId = null,
        public readonly ?int $appliedInvoiceId = null,
        public readonly ?string $issuedOn = null,
        public readonly ?int $splitFromId = null,
    ) {
    }

    public function fingerprint(): array
    {
        return [
            'client_id'                 => $this->clientId,
            'amount'                    => $this->amount,
            'status'                    => $this->status,
            'source_invoice_reference'  => $this->sourceInvoiceReference,
            'applied_invoice_reference' => $this->appliedInvoiceReference,
            'refund_payment_id'         => $this->refundPaymentId,
            'source_kind'               => $this->sourceKind,
            'refund_method'             => $this->refundMethod,
        ];
    }
}
