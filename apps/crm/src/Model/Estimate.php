<?php
// src/Model/Estimate.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\EstimateRepository;

/**
 * Estimate -- informal, priced, non-binding.
 *
 * Client views and optionally requests conversion to a
 * quote. No signature required. Terms explicitly state
 * non-binding.
 */
class Estimate extends AbstractProposal
{
    public const TYPE = 'estimate';

    public function requiresSignature(): bool
    {
        return false;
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

    /**
     * Estimates are non-binding and carry no deposit.
     */
    public function depositModes(): array
    {
        return [];
    }

    /**
     * Estimates cannot be formally accepted/rejected.
     */
    public function canAccept(): bool
    {
        return false;
    }

    public function canReject(): bool
    {
        return false;
    }

    protected function editableFields(): array
    {
        return array_merge(parent::editableFields(), [
            'currency', 'tax_rate', 'tax_rate_ref', 'discount_amount',
            'discount_is_percent'
        ]);
    }

    protected static function repositoryClass(): string
    {
        return EstimateRepository::class;
    }
}
