<?php
// src/Events/Billing/CreditNoteIssued.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * A credit note was issued against a client, from an invoice or
 * on its own.
 */
final class CreditNoteIssued extends AbstractDomainEvent
{
    public const NAME = 'credit_note_issued';

    public function __construct(
        public readonly CreditSnapshot $credit,
        ?string $occurredAt = null,
    ) {
        parent::__construct($occurredAt);
    }

    public function sourceType(): string
    {
        return 'credit_note';
    }

    public function sourceId(): int
    {
        return $this->credit->id;
    }

    protected function fingerprint(): array
    {
        return $this->credit->fingerprint();
    }

    protected function payload(): array
    {
        return $this->credit->toArray();
    }
}
