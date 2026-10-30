<?php
// src/Events/Billing/PayoutSnapshot.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

/**
 * A processor payout: the gross it collected, the fees it kept,
 * the net that reached the bank, and the charges it settles. The
 * name is processor-neutral; the processor field says which one,
 * Stripe first (CRM_V2.md, section 13).
 */
final class PayoutSnapshot extends AbstractSnapshot
{
    /** @param list<string> $chargeIds */
    public function __construct(
        public readonly string $id,
        public readonly string $processor,
        public readonly ?string $arrivalDate,
        public readonly string $gross,
        public readonly string $fees,
        public readonly string $net,
        public readonly string $currency,
        public readonly array $chargeIds,
    ) {
    }

    public function fingerprint(): array
    {
        return [
            'id'           => $this->id,
            'gross'        => $this->gross,
            'fees'         => $this->fees,
            'net'          => $this->net,
            'arrival_date' => $this->arrivalDate,
        ];
    }
}
