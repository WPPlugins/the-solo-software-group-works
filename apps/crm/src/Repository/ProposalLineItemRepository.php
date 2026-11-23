<?php
// src/Repository/ProposalLineItemRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\ProposalLineItem;
use TSSG\Works\Crm\Repository\Traits\WritesLineTax;
use TSSG\Works\Repository\Traits\HasOrderedChildren;
use TSSG\Works\Repository\AbstractRepository;

/**
 * Repository for proposal line items.
 *
 * Ordered-child CRUD via HasOrderedChildren trait.
 * Custom methods: clone and sum.
 */
final class ProposalLineItemRepository extends AbstractRepository
{
    use HasOrderedChildren;
    use WritesLineTax;

    protected string $table = 'tssg_crm_proposal_line_items';
    protected ?string $modelClass = ProposalLineItem::class;

    protected function parentForeignKey(): string
    {
        return 'proposal_id';
    }

    /** Domain alias for findByParent. */
    public function findByProposal(int $proposalId): array
    {
        return $this->findByParent($proposalId);
    }

    /** Domain alias for deleteByParent. */
    public function deleteByProposal(int $proposalId): int
    {
        return $this->deleteByParent($proposalId);
    }

    /**
     * Clone all line items from one proposal to another.
     * Used for addendums and duplicate proposals.
     *
     * @return int Number of items cloned
     */
    public function cloneForProposal(int $sourceProposalId, int $targetProposalId): int
    {
        $items = $this->findByParent($sourceProposalId);
        $count = 0;

        foreach ($items as $item) {
            $clone = new ProposalLineItem($item->toArray());
            $clone->id          = null;
            $clone->proposal_id = $targetProposalId;
            $clone->created_at  = null;
            $clone->updated_at  = null;
            $clone->deleted_at  = null;
            $clone->copyTaxFrom($item);

            if ($clone->save()) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Clone a computed set of agreement line items onto an
     * addendum as carried lines. The source set is the current
     * agreement (survivors of the latest accepted addendum, or
     * the original's own items), so it is passed in rather than
     * read by proposal id, which would drag struck lines along.
     * Each clone is stamped carried, fixed, and selected so a
     * carried line is never re-offered as optional.
     *
     * @param ProposalLineItem[] $items
     * @return int Number of items cloned
     */
    public function cloneItemsAsCarried(array $items, int $targetProposalId): int
    {
        $count = 0;

        foreach ($items as $item) {
            $clone = new ProposalLineItem($item->toArray());
            $clone->id              = null;
            $clone->proposal_id     = $targetProposalId;
            $clone->change_role     = 'carried';
            $clone->is_optional     = 0;
            $clone->client_selected = 1;
            $clone->visible         = 1;
            $clone->created_at      = null;
            $clone->updated_at      = null;
            $clone->deleted_at      = null;
            $clone->copyTaxFrom($item);

            if ($clone->save()) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Sum of amounts for selected, non-deleted items.
     */
    public function sumSelected(int $proposalId): float
    {
        $total = $this->aggregate(
            $this->query()
                ->excludeDeleted()
                ->filter('proposal_id', $proposalId)
                ->filter('client_selected', 1),
            'SUM',
            'amount'
        );

        return round((float) $total, 2);
    }
}
