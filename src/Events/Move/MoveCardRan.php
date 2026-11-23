<?php
// src/Events/Move/MoveCardRan.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * A card of a move brought its list in (MOVE.md, The loop):
 * dispatched once, when a run that writes has read its last row.
 * It names the source, the list and the run, and no record: a
 * listener that wants what the run made asks the record of the move
 * (ImportLinks::ofRun()). Books listens for the items list, to give
 * each item the income account its file named once the chart knows
 * it.
 */
final class MoveCardRan extends AbstractDomainEvent
{
    public const NAME = 'move_card_ran';

    public function __construct(
        public readonly string $source,
        public readonly string $list,
        public readonly string $runToken,
        ?string $occurredAt = null,
    ) {
        parent::__construct($occurredAt);
    }

    public function sourceType(): string
    {
        return 'move';
    }

    /** A run is known by its token; it has no id. */
    public function sourceId(): int
    {
        return 0;
    }

    protected function fingerprint(): array
    {
        return $this->payload();
    }

    protected function payload(): array
    {
        return [
            'source'    => $this->source,
            'list'      => $this->list,
            'run_token' => $this->runToken,
        ];
    }
}
