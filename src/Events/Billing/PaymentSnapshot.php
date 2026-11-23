<?php
// src/Events/Billing/PaymentSnapshot.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

/**
 * A payment or a refund against an invoice. The amount is signed:
 * a refund is negative. refundKind and creditNoteReference are set
 * on a refund only, and stripeRefundId when Stripe made it. The
 * invoice reference is in the fingerprint (5 November 2026, before
 * any customer site had a ledger): a payment consolidation moves to
 * another invoice posts again against it (PaymentTransferred).
 */
final class PaymentSnapshot extends AbstractSnapshot
{
    public function __construct(
        public readonly int $id,
        public readonly int $invoiceId,
        public readonly string $invoiceReference,
        public readonly string $amount,
        public readonly string $method,
        public readonly string $status,
        public readonly ?string $paidAt,
        public readonly ?string $stripeSessionId,
        public readonly ?string $stripePaymentIntent,
        public readonly ?string $stripeRefundId,
        public readonly ?int $recordedBy,
        public readonly ?string $refundKind,
        public readonly ?string $creditNoteReference,
        public readonly string $updatedAt,
    ) {
    }

    public function fingerprint(): array
    {
        return [
            'invoice_reference'     => $this->invoiceReference,
            'amount'                => $this->amount,
            'method'                => $this->method,
            'status'                => $this->status,
            'paid_at'               => $this->paidAt,
            'stripe_session_id'     => $this->stripeSessionId,
            'stripe_payment_intent' => $this->stripePaymentIntent,
            'stripe_refund_id'      => $this->stripeRefundId,
            'refund_kind'           => $this->refundKind,
            'credit_note_reference' => $this->creditNoteReference,
        ];
    }
}
