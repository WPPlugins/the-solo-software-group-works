<?php
// src/Model/CustomProposal.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\CustomProposalRepository;

/**
 * Custom Proposal -- flexible container for uploaded
 * documents.
 *
 * Admin uploads their own contracts, SOWs, etc. No CRM
 * line items required. Requires e-signature like a quote.
 * Optional line items can be added but the primary content
 * is the uploaded documentation.
 */
class CustomProposal extends AbstractProposal
{
    public const TYPE = 'custom';

    public function requiresSignature(): bool
    {
        return true;
    }

    public function requiresLineItems(): bool
    {
        return false;
    }

    // -- Draft promotion

    protected function meetsMinimumCriteria(): bool
    {
        return parent::meetsMinimumCriteria()
            && (!empty(trim($this->description ?? '')) || $this->hasFiles());
    }

    /**
     * Custom proposals fill from a description and/or uploaded
     * documents rather than line items, so the preset bar retires
     * once either is present.
     */
    public function hasPresetableContent(): bool
    {
        return !empty(trim($this->description ?? '')) || $this->hasFiles();
    }

    protected function editableFields(): array
    {
        return array_merge(parent::editableFields(), [
            'deposit_amount', 'deposit_is_percent', 'deposit_due'
        ]);
    }

    protected static function repositoryClass(): string
    {
        return CustomProposalRepository::class;
    }
}
