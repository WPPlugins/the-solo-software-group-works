<?php
// src/Events/Billing/PaymentTransferred.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * A payment moved from one invoice to another: consolidation moves each
 * original's payments onto the invoice that replaces them. The snapshot
 * is the payment on its new invoice and fromReference names the invoice
 * it left. The fingerprint is the payment's own, which carries the
 * invoice reference, so the ledger reverses the entry it holds under the
 * old reference and posts the payment again under the new one; cash and
 * the client's receivable end where they were.
 */
final class PaymentTransferred extends AbstractDomainEvent
{
    public const NAME = 'payment_transferred';

    public function __construct(
        public readonly PaymentSnapshot $payment,
        public readonly string $fromReference,
        ?string $occurredAt = null,
    ) {
        parent::__construct($occurredAt);
    }

    public function sourceType(): string
    {
        return 'payment';
    }

    public function sourceId(): int
    {
        return $this->payment->id;
    }

    protected function fingerprint(): array
    {
        return $this->payment->fingerprint();
    }

    protected function payload(): array
    {
        return $this->payment->toArray() + ['from_reference' => $this->fromReference];
    }
}
