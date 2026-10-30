<?php
// src/Handlers/ProposalDuplicateHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use RuntimeException;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\CustomProposal;
use TSSG\Works\Crm\Model\Estimate;
use TSSG\Works\Crm\Model\Quote;
use TSSG\Works\Crm\Service\ProposalService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Duplicate a proposal. The clone logic lives in
 * ProposalService::duplicate so the handler and the AI duplicate
 * tool share one path: type, line items, description, terms, and
 * deposit config are copied; the client-facing state is not. The
 * new record starts as a draft.
 */
final class ProposalDuplicateHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_proposal_duplicate';
    }

    protected static function actions(): array
    {
        return ['tssg_proposal_duplicate' => 'handle'];
    }

    public static function handle(): array
    {
        $source = self::findProposal(self::requireInt('proposal_id'));
        if (!$source) {
            throw new AjaxException('Proposal not found.', 404);
        }

        try {
            $result = ProposalService::duplicate($source);
        } catch (RuntimeException $e) {
            throw new AjaxException($e->getMessage());
        }

        return [
            'message'      => $result['message'],
            'id'           => $result['proposal']->id,
            'edit_url'     => $result['edit_url'],
            'items_cloned' => $result['items_cloned'],
        ];
    }

    private static function findProposal(int $id): ?AbstractProposal
    {
        return AbstractProposal::resolveById($id);
    }
}
