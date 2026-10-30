<?php
// src/Events/Billing/PaymentRefunded.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * A payment was refunded, in part or whole, by hand, by Stripe or
 * on a credit note. The snapshot is the refund row, amount signed
 * negative.
 */
final class PaymentRefunded extends AbstractDomainEvent
{
    public const NAME = 'payment_refunded';

    public function __construct(
        public readonly PaymentSnapshot $refund,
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
        return $this->refund->id;
    }

    protected function fingerprint(): array
    {
        return $this->refund->fingerprint();
    }

    protected function payload(): array
    {
        return $this->refund->toArray();
    }
}
