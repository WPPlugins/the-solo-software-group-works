<?php
// src/Events/AbstractDomainEvent.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events;

defined('ABSPATH') || exit;

/**
 * The shared half of every domain event: the timestamp, the
 * revision hash and the array form. A subclass names its source,
 * returns its fingerprint (the fields that change what the ledger
 * would post, nothing else) and its payload. The fingerprint is
 * normalised before hashing, keys sorted, floats as two-decimal
 * strings, dates as 'Y-m-d', nulls kept, so the same state always
 * hashes the same whichever path built it (EVENTS.md, The
 * mechanism).
 */
abstract class AbstractDomainEvent implements DomainEvent
{
    private readonly string $occurredAt;

    public function __construct(?string $occurredAt = null)
    {
        $this->occurredAt = $occurredAt ?? gmdate('Y-m-d H:i:s');
    }

    /** The fields that change what the ledger would post. Nothing else. */
    abstract protected function fingerprint(): array;

    /** The snapshot or values the event carries, as the payload of toArray(). */
    abstract protected function payload(): array;

    final public function revision(): string
    {
        return self::revisionOf($this->fingerprint());
    }

    /**
     * The revision a fingerprint hashes to. The snapshots carry the
     * same fingerprints, so the catch-up walk computes a document's
     * revision without building the event.
     */
    final public static function revisionOf(array $fingerprint): string
    {
        $json = wp_json_encode(self::normalise($fingerprint), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return substr(sha1((string) $json), 0, 16);
    }

    final public function occurredAt(): string
    {
        return $this->occurredAt;
    }

    public function toArray(): array
    {
        return [
            'event'       => static::NAME,
            'source_type' => $this->sourceType(),
            'source_id'   => $this->sourceId(),
            'revision'    => $this->revision(),
            'occurred_at' => $this->occurredAt,
            'payload'     => $this->payload(),
        ];
    }

    private static function normalise(mixed $value): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                $out[$key] = self::normalise($item);
            }
            // Plugin Check counts array_is_list() against the 6.4
            // minimum (WordPress polyfills it from 6.5), so the list
            // test is written without it.
            if ($out !== array_values($out)) {
                ksort($out, SORT_STRING);
            }

            return $out;
        }
        if (is_float($value)) {
            return number_format($value, 2, '.', '');
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return $value;
    }
}
