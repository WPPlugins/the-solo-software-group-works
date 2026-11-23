<?php
// src/Handlers/ProposalLineItemHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Components\LineItemRow;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\ProposalLineItem;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Crm\Service\ProposalService;
use TSSG\Works\Crm\Traits\AppliesLibraryItems;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Handlers\AbstractLineItemHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Proposal line item operations. Delegates totals
 * recomputation to ProposalService and triggers
 * auto-revision on content changes.
 *
 * On an addendum, new lines are stamped added, and a carried
 * line can be toggled to removed (and back) without deletion.
 */
final class ProposalLineItemHandler extends AbstractLineItemHandler
{
    use AppliesLibraryItems;

    protected static function nonceAction(): string
    {
        return 'tssg_proposal_line_item';
    }

    protected static function actions(): array
    {
        return ['tssg_proposal_line_item' => 'route'];
    }

    protected static function childModelClass(): string
    {
        return ProposalLineItem::class;
    }

    protected static function parentIdName(): string
    {
        return 'proposal_id';
    }

    protected static function childIdName(): string
    {
        return 'item_id';
    }

    protected static function maxChildren(): int
    {
        return 100;
    }

    protected static function childLabel(): string
    {
        return 'line item';
    }

    protected static function rowPlaceholder(): string
    {
        return 'e.g. Logo Design';
    }

    // -- Routing

    protected static function customRoutes(string $actionType): ?array
    {
        if ($actionType === 'set_role') {
            return static::setRole();
        }

        return self::itemRoute($actionType);
    }

    /**
     * Toggle a carried line between carried and removed. Removal
     * keeps the line and its amount; the role is what marks it
     * struck. Only carried lines can be toggled this way.
     */
    private static function setRole(): array
    {
        $childId = self::requireInt(static::childIdName());
        $role    = self::optionalKey('change_role');

        if (!in_array($role, ['carried', 'removed'], true)) {
            throw new AjaxException('Invalid role.');
        }

        $child = ProposalLineItem::find($childId);
        if (!$child) {
            throw new AjaxException('Line item not found.', 404);
        }

        if (!in_array((string) $child->change_role, ['carried', 'removed'], true)) {
            throw new AjaxException('Only carried lines can be removed.');
        }

        // The role is written by save(), past the field's own lock,
        // so the proposal is asked here: an accepted change order
        // keeps what it struck and what it carried.
        self::assertParentOpen((int) $child->proposal_id);

        // Already in that role: nothing to write, nothing to revise.
        if ((string) $child->change_role === $role) {
            $proposal = AbstractProposal::resolveById((int) $child->proposal_id);

            return [
                static::childIdName() => $childId,
                'change_role'         => $role,
                'parent_status'       => $proposal ? $proposal->status : null,
                'parent_revised'      => false,
            ];
        }

        $child->change_role = $role;
        if (!$child->save()) {
            throw new AjaxException('Failed to update line item.');
        }

        return [
            static::childIdName() => $childId,
            'change_role'         => $role,
        ] + self::resolveAndRevise((int) $child->proposal_id);
    }

    // -- Hooks

    /**
     * New lines on an addendum are additions; on an original
     * they carry no role.
     */
    protected static function initChild(object $child, int $parentId, int $sortOrder): void
    {
        parent::initChild($child, $parentId, $sortOrder);

        $proposal = AbstractProposal::resolveById($parentId);
        if ($proposal && $proposal->isAddendum()) {
            $child->change_role = 'added';
        }

        // Plan lines never carry the flat basis; per_period is the
        // closest to "bills the amount as typed" and matches how the
        // row's toggle renders.
        if ($proposal instanceof ServicePlan) {
            $child->rate_basis = 'per_period';
        }
    }

    /**
     * Render a new row carrying its role view data so an added
     * line shows its marker. Carried and removed lines are never
     * created here (they are seeded on addendum creation).
     */
    protected static function renderNewRow(object $child): string
    {
        $role = $child->change_role ?? null;

        $parent        = AbstractProposal::resolveById((int) $child->proposal_id);
        $showRateBasis = $parent instanceof ServicePlan;

        return tssg_works_render_view('admin.components.line-item-row', array_merge([
            'item'            => $child,
            'showFinancials'  => static::showFinancials(),
            'newLabel'        => ucfirst(static::childLabel()),
            'placeholder'     => static::rowPlaceholder(),
            'badge'           => null,
            'formattedAmount' => static::showFinancials()
                ? FormatUtils::currency((float) ($child->amount ?? 0))
                : '',
            'changeRole'       => $role,
            'showRateBasis'    => $showRateBasis,
            'rateBasisOptions' => $showRateBasis ? ProposalLineItem::planRateBases() : [],
        ], LineItemRow::roleViewData($role), LineItemRow::taxViewData($child), LineItemRow::itemViewData($child)));
    }

    /**
     * A save that wrote nothing leaves the totals and the
     * proposal's status alone; only a real edit revises a sent
     * proposal.
     */
    protected static function afterSave(object $child, string $field, array $payload): array
    {
        $payload['amount'] = $child->computeAmount();

        if (empty($payload['changed'])) {
            $proposal = AbstractProposal::resolveById((int) $child->proposal_id);

            return $payload + [
                'parent_status'  => $proposal ? $proposal->status : null,
                'parent_revised' => false,
            ];
        }

        return $payload + self::resolveAndRevise((int) $child->proposal_id);
    }

    protected static function afterDelete(object $child, array $payload): array
    {
        return $payload + self::resolveAndRevise((int) $child->proposal_id);
    }

    protected static function afterReorder(int $parentId, array $payload): array
    {
        $proposal = AbstractProposal::resolveById($parentId);
        $revised  = $proposal ? $proposal->reviseIfNeeded() : false;

        return $payload + [
            'parent_status'  => $proposal ? $proposal->status : null,
            'parent_revised' => $revised,
        ];
    }

    /**
     * Recompute totals and trigger auto-revision on parent.
     * parent_revised tells the page this change moved a sent
     * proposal to revised, so it can refresh its send panel.
     *
     * @return array{parent_status: ?string, parent_revised: bool}
     */
    private static function resolveAndRevise(int $proposalId): array
    {
        $proposal = AbstractProposal::resolveById($proposalId);
        if (!$proposal) {
            return ['parent_status' => null, 'parent_revised' => false];
        }

        ProposalService::recomputeTotals($proposal);
        $proposal = AbstractProposal::resolveById($proposalId);

        $revised = $proposal ? $proposal->reviseIfNeeded() : false;

        return [
            'parent_status'  => $proposal ? $proposal->status : null,
            'parent_revised' => $revised,
        ];
    }
}
