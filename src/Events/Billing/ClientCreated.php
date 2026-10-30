<?php
// src/Events/Billing/ClientCreated.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * A client record stopped being a draft: it has a name and a way
 * to reach it.
 */
final class ClientCreated extends AbstractDomainEvent
{
    public const NAME = 'client_created';

    public function __construct(
        public readonly PartySnapshot $party,
        ?string $occurredAt = null,
    ) {
        parent::__construct($occurredAt);
    }

    public function sourceType(): string
    {
        return 'client';
    }

    public function sourceId(): int
    {
        return $this->party->id;
    }

    protected function fingerprint(): array
    {
        return $this->party->fingerprint();
    }

    protected function payload(): array
    {
        return $this->party->toArray();
    }
}
