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

    /**
     * A change order's carried and removed lines are what was agreed
     * before it: the editor draws them read-only with no delete, and
     * "Previously agreed" is summed from them, so an edited carried
     * amount read as what was always agreed. Every writer is held
     * here, set_role aside, which is how a line moves between the two
     * (security pass 5, R7 C4).
     */
    public function validateField(string $key, mixed $value): true|ValidationError
    {
        if (($this->isCarried() || $this->isRemoved()) && $key !== 'change_role') {
            return ValidationError::validation($key, 'This line is what was agreed before the change order. Change it on the change order\'s own lines.');
        }

        return parent::validateField($key, $value);
    }

    public function deleteRefusal(): ?string
    {
        if ($this->isCarried() || $this->isRemoved()) {
            return 'This line is what was agreed before the change order. Mark it removed instead.';
        }

        return parent::deleteRefusal();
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

    public function documentClientId(): ?int
    {
        $proposal = $this->proposal_id ? AbstractProposal::resolveById((int) $this->proposal_id) : null;

        return $proposal !== null && $proposal->client_id ? (int) $proposal->client_id : null;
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
