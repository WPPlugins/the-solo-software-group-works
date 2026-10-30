<?php
// src/Events/Billing/InvoiceVoided.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * An issued invoice was cancelled, superseded or consolidated into
 * another. Carries the previous revision, which is what the ledger
 * reverses.
 */
final class InvoiceVoided extends AbstractDomainEvent
{
    public const NAME = 'invoice_voided';

    public function __construct(
        public readonly BillingDocumentSnapshot $invoice,
        public readonly string $previousRevision,
        ?string $occurredAt = null,
    ) {
        parent::__construct($occurredAt);
    }

    public function sourceType(): string
    {
        return 'invoice';
    }

    public function sourceId(): int
    {
        return $this->invoice->id;
    }

    protected function fingerprint(): array
    {
        return ['previous_revision' => $this->previousRevision, 'status' => $this->invoice->status];
    }

    protected function payload(): array
    {
        return ['previous_revision' => $this->previousRevision] + $this->invoice->toArray();
    }
}
