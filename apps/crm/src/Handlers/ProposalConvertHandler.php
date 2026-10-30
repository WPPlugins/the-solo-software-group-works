<?php
// src/Handlers/ProposalConvertHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Service\ProposalService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Convert a proposal into another type. The allowed matrix, the
 * field copy, and the activity logging live in
 * ProposalService::convertTo(); this handler is the dispatcher.
 */
final class ProposalConvertHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_proposal_convert';
    }

    protected static function actions(): array
    {
        return ['tssg_proposal_convert' => 'handle'];
    }

    public static function handle(): array
    {
        $source = AbstractProposal::resolveById(self::requireInt('proposal_id'));
        if (!$source) {
            throw new AjaxException('Proposal not found.', 404);
        }

        $to = self::optionalKey('to', 'quote');

        // Presence first, tier second. A build without service
        // plans has no page to open the result on; a plan the
        // license does not cover would convert into a record its
        // edit page refuses to open, stranding the quote behind a
        // locked page.
        if ($to === 'service_plan') {
            if (!Access::carries(Access::FEATURE_SERVICE_PLANS)) {
                throw new AjaxException('Service plans are not part of this edition.', 403);
            }
            self::requireFeature(Access::FEATURE_SERVICE_PLANS);
        }

        try {
            $result = ProposalService::convertTo($source, $to);
        } catch (\InvalidArgumentException $e) {
            throw new AjaxException($e->getMessage());
        } catch (\RuntimeException $e) {
            throw new AjaxException($e->getMessage());
        }

        return [
            'message'      => $result['message'],
            'id'           => $result['proposal']->id,
            'edit_url'     => $result['edit_url'],
            'items_cloned' => $result['items_cloned'],
        ];
    }
}
