<?php
// src/Events/Billing/InvoiceDeleted.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * An issued invoice was deleted, soft or hard. The document may be
 * gone, so the event carries its id, reference and previous
 * revision and nothing more.
 */
final class InvoiceDeleted extends AbstractDomainEvent
{
    public const NAME = 'invoice_deleted';

    public function __construct(
        public readonly int $invoiceId,
        public readonly string $reference,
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
        return $this->invoiceId;
    }

    protected function fingerprint(): array
    {
        return ['previous_revision' => $this->previousRevision, 'deleted' => true];
    }

    protected function payload(): array
    {
        return ['invoice_id' => $this->invoiceId, 'reference' => $this->reference, 'previous_revision' => $this->previousRevision];
    }
}
