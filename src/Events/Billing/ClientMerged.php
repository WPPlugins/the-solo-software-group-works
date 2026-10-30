<?php
// src/Events/Billing/ClientMerged.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * Two client records became one. Declared now; dispatched when a
 * merge feature exists.
 */
final class ClientMerged extends AbstractDomainEvent
{
    public const NAME = 'client_merged';

    public function __construct(
        public readonly int $survivingId,
        public readonly int $mergedId,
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
        return $this->survivingId;
    }

    protected function fingerprint(): array
    {
        return ['surviving_id' => $this->survivingId, 'merged_id' => $this->mergedId];
    }

    protected function payload(): array
    {
        return ['surviving_id' => $this->survivingId, 'merged_id' => $this->mergedId];
    }
}
