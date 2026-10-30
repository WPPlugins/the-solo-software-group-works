<?php
// src/Events/DomainEvent.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events;

defined('ABSPATH') || exit;

/**
 * A fact about a document, in the past tense, with the snapshot the
 * fact needs: never a request, never a command, never a model
 * (EVENTS.md). The revision is a content hash of the fields that
 * change what a ledger would post, so a listener and the catch-up
 * walk handing in the same state cannot post it twice.
 */
interface DomainEvent
{
    /** The snake-case name the hook carries: tssg_event_<NAME>. */
    public const NAME = '';

    /** 'invoice', 'payment', 'credit_note', 'promo_code', 'payout', 'client'. */
    public function sourceType(): string;

    public function sourceId(): int;

    /** Sixteen hex characters over the normalised fingerprint. */
    public function revision(): string;

    /** UTC, 'Y-m-d H:i:s'. */
    public function occurredAt(): string;

    /** The event and its payload, for logs and the owed queue. */
    public function toArray(): array;
}
