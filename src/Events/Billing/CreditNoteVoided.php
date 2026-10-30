<?php
// src/Events/Billing/CreditNoteVoided.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * A credit note was voided. Carries the previous revision, which
 * is what the ledger reverses.
 */
final class CreditNoteVoided extends AbstractDomainEvent
{
    public const NAME = 'credit_note_voided';

    public function __construct(
        public readonly CreditSnapshot $credit,
        public readonly string $previousRevision,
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
        return ['previous_revision' => $this->previousRevision, 'status' => $this->credit->status];
    }

    protected function payload(): array
    {
        return ['previous_revision' => $this->previousRevision] + $this->credit->toArray();
    }
}
