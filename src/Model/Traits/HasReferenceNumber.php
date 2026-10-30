<?php
// src/Model/Traits/HasReferenceNumber.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model\Traits;

defined('ABSPATH') || exit;

/**
 * Auto-generated reference number (e.g. INV-000001, QUO-000003).
 *
 * Uses the repo's nextReferenceNumber() to find the next
 * sequential number for the given prefix.
 *
 * Used by: Invoice, AbstractProposal, AbstractJob, Campaign,
 * CreditNote, Receipt.
 *
 * Requires the using class to:
 *   - Implement referencePrefix() returning the prefix string
 *   - Optionally override referencePad() for non-default width
 *
 * Every document type shares one width so references read
 * consistently side by side. The numeric tail is cast on lookup,
 * so a record numbered before a width change still increments
 * correctly.
 */
trait HasReferenceNumber
{
    /**
     * Prefix for the reference number (e.g. 'INV', 'QUO').
     * Override in concrete models. STI models can use the
     * type discriminator to vary per subtype.
     */
    protected function referencePrefix(): string
    {
        return 'REF';
    }

    /**
     * Zero-pad width for the numeric portion. Six digits yields
     * REF-000001 and rolls to seven naturally past a million.
     */
    protected function referencePad(): int
    {
        return 6;
    }

    public function generateReferenceNumber(): string
    {
        $prefix = $this->referencePrefix();
        $pad    = $this->referencePad();
        $repo   = static::repo();
        $next   = $repo ? $repo->nextReferenceNumber($prefix) : 1;

        return sprintf('%s-%0' . $pad . 'd', $prefix, $next);
    }
}
