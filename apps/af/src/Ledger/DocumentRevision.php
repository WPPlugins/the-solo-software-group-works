<?php
// src/Ledger/DocumentRevision.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * The revision of a Books document: sixteen hex characters of its
 * normalised posting fingerprint, by the one rule EVENTS.md states
 * for a billing snapshot (keys sorted, money as two-decimal strings,
 * dates as Y-m-d), so a Books key and a CRM key in the postings table
 * are the same kind and the engine's idempotency reads both alike
 * (modules/expenses.md 5).
 */
final class DocumentRevision
{
    public static function of(array $fingerprint): string
    {
        return AbstractDomainEvent::revisionOf($fingerprint);
    }
}
