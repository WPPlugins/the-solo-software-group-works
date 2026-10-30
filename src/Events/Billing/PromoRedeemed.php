<?php
// src/Events/Billing/PromoRedeemed.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * A promo code was applied to a record and its usage count moved.
 */
final class PromoRedeemed extends AbstractDomainEvent
{
    public const NAME = 'promo_redeemed';

    public function __construct(
        public readonly int $promoCodeId,
        public readonly string $code,
        public readonly string $discount,
        public readonly string $recordType,
        public readonly int $recordId,
        ?string $occurredAt = null,
    ) {
        parent::__construct($occurredAt);
    }

    public function sourceType(): string
    {
        return 'promo_code';
    }

    public function sourceId(): int
    {
        return $this->promoCodeId;
    }

    protected function fingerprint(): array
    {
        return ['code' => $this->code, 'discount' => $this->discount, 'record_type' => $this->recordType, 'record_id' => $this->recordId];
    }

    protected function payload(): array
    {
        return ['promo_code_id' => $this->promoCodeId, 'code' => $this->code, 'discount' => $this->discount, 'record_type' => $this->recordType, 'record_id' => $this->recordId];
    }
}
