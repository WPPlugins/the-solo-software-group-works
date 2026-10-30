<?php
// src/Handlers/ProposalAddendumHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Service\ProposalService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Create a change order (addendum) for a proposal. Thin wrapper
 * around ProposalService::createAddendum() -- the service handles
 * root walk-up, pending-addendum detection, the recurring-source
 * disclosure, version increment, and activity log entries on parent
 * and child records.
 *
 * Shapes returned to the caller:
 *   - needs_confirm: an in-progress addendum already exists; the
 *     caller offers open-existing vs create-new (force).
 *   - needs_recurring_decision: the agreement bills on a recurring
 *     source; the caller asks permanent vs one-time before any draft
 *     is written. Permanent re-calls with recurring_confirmed=1;
 *     one-time calls the standalone action below.
 *   - needs_discount_decision: the agreement carries a flat discount,
 *     which is a fixed sum rather than a rate. The caller asks whether
 *     it survives onto the resized agreement and re-calls with
 *     carry_flat_discount 1 or 0.
 *   - new-addendum (id / version / edit_url) on a successful create.
 */
final class ProposalAddendumHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_proposal_addendum';
    }

    protected static function actions(): array
    {
        return [
            'tssg_proposal_addendum'   => 'handle',
            'tssg_proposal_standalone' => 'handleStandalone',
        ];
    }

    public static function handle(): array
    {
        $parentId           = self::requireInt('proposal_id');
        $force              = (bool) self::optionalInt('force');
        $recurringConfirmed = (bool) self::optionalInt('recurring_confirmed');

        // Absent means undecided, which is what opens the modal. Only a
        // posted value counts as an answer, so 0 stays a real "no".
        $carryFlatDiscount = self::hasPosted('carry_flat_discount')
            ? self::optionalBool('carry_flat_discount')
            : null;

        $parent = AbstractProposal::resolveById($parentId);
        if (!$parent) {
            throw new AjaxException('Proposal not found.', 404);
        }

        try {
            $result = ProposalService::createAddendum(
                $parent,
                $force,
                $recurringConfirmed,
                $carryFlatDiscount
            );
        } catch (\RuntimeException $e) {
            throw new AjaxException($e->getMessage());
        }

        if (!empty($result['needs_confirm'])) {
            return [
                'needs_confirm'  => true,
                'draft_ref'      => $result['draft_ref'],
                'draft_status'   => $result['draft_status'],
                'draft_edit_url' => $result['draft_edit_url'],
                'message'        => $result['message'],
            ];
        }

        if (!empty($result['needs_recurring_decision'])) {
            return [
                'needs_recurring_decision' => true,
                'message'                  => $result['message'],
            ];
        }

        if (!empty($result['needs_discount_decision'])) {
            return [
                'needs_discount_decision' => true,
                'discount_formatted'      => $result['discount_formatted'],
                'message'                 => $result['message'],
            ];
        }

        return [
            'message'  => $result['message'],
            'id'       => $result['id'],
            'version'  => $result['version'],
            'edit_url' => $result['edit_url'],
        ];
    }

    /**
     * Divert a one-time charge against a recurring agreement to a
     * fresh standalone proposal instead of an addendum.
     */
    public static function handleStandalone(): array
    {
        $parentId = self::requireInt('proposal_id');

        $parent = AbstractProposal::resolveById($parentId);
        if (!$parent) {
            throw new AjaxException('Proposal not found.', 404);
        }

        try {
            $result = ProposalService::createStandaloneFrom($parent);
        } catch (\RuntimeException $e) {
            throw new AjaxException($e->getMessage());
        }

        return [
            'message'  => $result['message'],
            'id'       => $result['id'],
            'edit_url' => $result['edit_url'],
        ];
    }
}
