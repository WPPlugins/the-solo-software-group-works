<?php
// src/Events/Billing/AbstractSnapshot.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

/**
 * A plain value object one app fills and another reads, carrying
 * money as decimal strings, never floats, and never a model. Every
 * snapshot carries a version, 1 at 2.0.0, because the same objects
 * are the public payload of the webhooks and the API: a field is
 * only ever added under a new version and never removed from an
 * old one (EVENTS.md, Public surface). The fingerprint is the
 * subset of fields that changes what a ledger would post, so the
 * catch-up walk hashes a snapshot to the same revision the event
 * carried.
 */
abstract class AbstractSnapshot
{
    public const VERSION = 1;

    /** The fields that change what the ledger would post. */
    abstract public function fingerprint(): array;

    /** Every field, with the version first. */
    public function toArray(): array
    {
        return ['version' => static::VERSION] + get_object_vars($this);
    }
}
