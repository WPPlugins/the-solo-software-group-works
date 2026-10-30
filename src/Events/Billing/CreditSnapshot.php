<?php
// src/Events/Billing/CreditSnapshot.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

/**
 * A credit note: the client it credits, the invoice it came from,
 * the invoice it was applied to and the payment that refunded it,
 * each by reference or id, so the ledger needs no CRM lookup.
 */
final class CreditSnapshot extends AbstractSnapshot
{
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
        ];
    }
}
