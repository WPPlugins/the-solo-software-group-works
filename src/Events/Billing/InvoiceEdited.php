<?php
// src/Events/Billing/InvoiceEdited.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * An issued invoice was saved with a different fingerprint: the
 * lines, totals, dates, currency or client changed. A note edit
 * is not a revision and does not fire it.
 */
final class InvoiceEdited extends AbstractDomainEvent
{
    public const NAME = 'invoice_edited';

    public function __construct(
        public readonly BillingDocumentSnapshot $invoice,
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
        return $this->invoice->fingerprint();
    }

    protected function payload(): array
    {
        return $this->invoice->toArray();
    }
}
