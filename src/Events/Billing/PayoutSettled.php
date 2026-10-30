<?php
// src/Events/Billing/PayoutSettled.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * A processor payout reached the bank. The CRM stores no payout
 * row, so the source id is 0 and the identity is the processor's
 * own id, which the fingerprint and the payload carry. Declared
 * now; dispatched by the payout.paid branch that lands with Books
 * (CRM_V2.md, section 13).
 */
final class PayoutSettled extends AbstractDomainEvent
{
    public const NAME = 'payout_settled';

    public function __construct(
        public readonly PayoutSnapshot $payout,
        ?string $occurredAt = null,
    ) {
        parent::__construct($occurredAt);
    }

    public function sourceType(): string
    {
        return 'payout';
    }

    public function sourceId(): int
    {
        return 0;
    }

    protected function fingerprint(): array
    {
        return $this->payout->fingerprint();
    }

    protected function payload(): array
    {
        return $this->payout->toArray();
    }
}
