<?php
// src/Events/Billing/InvoiceIssued.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * An invoice left the unsent state for the first time: the first send,
 * quiet or not. Carries the document as issued.
 */
final class InvoiceIssued extends AbstractDomainEvent
{
    public const NAME = 'invoice_issued';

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
