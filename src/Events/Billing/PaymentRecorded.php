<?php
// src/Events/Billing/PaymentRecorded.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * A payment landed on an invoice, recorded by hand or settled by
 * Stripe; the snapshot says which.
 */
final class PaymentRecorded extends AbstractDomainEvent
{
    public const NAME = 'payment_recorded';

    public function __construct(
        public readonly PaymentSnapshot $payment,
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
        return $this->payment->toArray();
    }
}
