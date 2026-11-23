<?php
// src/Model/Quote.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\QuoteRepository;

/**
 * Quote -- formal, priced, legally binding once signed.
 *
 * Requires e-signature from both admin and client. Has
 * line items, totals, tax, deposit details, and binding
 * terms and conditions.
 */
class Quote extends AbstractProposal
{
    public const TYPE = 'quote';

    public function requiresSignature(): bool
    {
        return true;
    }

    public function requiresLineItems(): bool
    {
        return true;
    }

    // -- Draft promotion

    protected function meetsMinimumCriteria(): bool
    {
        return parent::meetsMinimumCriteria() && $this->hasLineItems();
    }

    protected function editableFields(): array
    {
        return array_merge(parent::editableFields(), [
            'currency', 'tax_rate', 'tax_rate_ref', 'discount_amount',
            'discount_is_percent', 'deposit_amount',
            'deposit_is_percent', 'deposit_due'
        ]);
    }

    protected static function repositoryClass(): string
    {
        return QuoteRepository::class;
    }
}
