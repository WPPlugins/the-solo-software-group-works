<?php
// src/Model/ProposalLineItem.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\ProposalLineItemRepository;
use TSSG\Works\Utils\ValidationError;

/**
 * Proposal line item. Extends AbstractLineItem with
 * optional-item and client-selection flags for the
 * public proposal view.
 *
 * On an addendum a line also carries a change_role marking it
 * as carried (existing agreement), added (new scope), or
 * removed (struck agreement). NULL means a normal line on an
 * original proposal.
 *
 * Lines close with their proposal: once it is accepted, the
 * scope and price are what the client signed, and changing a
 * line would rewrite an agreement rather than revise an offer.
 * New scope goes on an addendum.
 */
class ProposalLineItem extends AbstractLineItem
{
    protected function fieldTypes(): array
    {
        return array_merge(parent::fieldTypes(), [
            'is_optional'     => 'bool',
            'client_selected' => 'bool',
            'visible'         => 'bool',
        ]);
    }

    public function isOptional(): bool
    {
        return (bool) ($this->is_optional ?? false);
    }

    public function isSelected(): bool
    {
        return (bool) ($this->client_selected ?? true);
    }

    public function isVisible(): bool
    {
        return (bool) ($this->visible ?? true);
    }

    // -- Change order role

    public function changeRole(): ?string
    {
        $role = $this->change_role ?? null;
        return ($role !== null && $role !== '') ? (string) $role : null;
    }

    public function isCarried(): bool
    {
        return $this->changeRole() === 'carried';
    }

    public function isAdded(): bool
    {
        return $this->changeRole() === 'added';
    }

    public function isRemoved(): bool
    {
        return $this->changeRole() === 'removed';
    }

    // -- Parent lock

    public function parentIsLocked(): bool
    {
        $proposal = $this->proposal_id
            ? AbstractProposal::resolveById((int) $this->proposal_id)
            : null;

        return $proposal !== null && $proposal->isLocked();
    }

    public function parentLockReason(): string
    {
        return 'This proposal is accepted and its line items cannot be changed. Raise an addendum for new or removed scope.';
    }

    // -- Sanitizers and validators

    protected function sanitizeChangeRole(mixed $value): ?string
    {
        $clean = strtolower(trim((string) ($value ?? '')));
        return in_array($clean, ['carried', 'added', 'removed'], true) ? $clean : null;
    }

    protected function validateChangeRole(mixed $value): true|ValidationError
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        if (!in_array(strtolower(trim((string) $value)), ['carried', 'added', 'removed'], true)) {
            return ValidationError::validation(
                field:   'change_role',
                message: 'Invalid change order role.',
            );
        }

        return true;
    }

    /** @return static[] */
    public static function findByProposal(int $proposalId): array
    {
        return static::repo()?->findByProposal($proposalId) ?? [];
    }

    protected static function repositoryClass(): string
    {
        return ProposalLineItemRepository::class;
    }
}
