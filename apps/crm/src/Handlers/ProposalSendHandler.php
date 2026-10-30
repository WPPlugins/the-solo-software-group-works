<?php
// src/Handlers/ProposalSendHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Crm\Service\ProposalService;
use TSSG\Works\Crm\Service\ServicePlanService;
use TSSG\Works\Handlers\AbstractDocumentSendHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Proposal send, resend, and preview.
 *
 * A service plan's first send is interrupted with a provisioning
 * preview stating what acceptance will do; the client re-posts
 * with provision_confirmed and an optional chosen intent.
 */
final class ProposalSendHandler extends AbstractDocumentSendHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_proposal_send';
    }

    protected static function actions(): array
    {
        return ['tssg_proposal_send' => 'route'];
    }

    protected static function loadDocument(): AbstractProposal
    {
        $id = self::requireInt('proposal_id');
        return AbstractProposal::resolveById($id)
            ?? throw new AjaxException('Proposal not found.', 404);
    }

    protected static function recomputeTotals(object $doc): void
    {
        ProposalService::recomputeTotals($doc);
    }

    protected static function renderDocument(object $doc): string
    {
        return ProposalService::renderDocument($doc, signMode: 'preview');
    }

    protected static function sendDocument(object $doc): array
    {
        return ProposalService::send($doc);
    }

    protected static function beforeSend(object $doc): ?array
    {
        // Only a plan's first send carries the provisioning
        // question; resends and other types pass straight through.
        // An expired plan passes too, so send() refuses it before
        // the operator answers a question that cannot apply.
        if (
            !$doc instanceof ServicePlan
            || !class_exists(ServicePlanService::class)
            || $doc->isAddendum()
            || !$doc->canSend()
            || $doc->isExpired()
        ) {
            return null;
        }

        if (self::optionalBool('provision_confirmed')) {
            $intent = self::optionalKey('provision_intent');

            if ($intent !== '') {
                // Ids are never 0, so absent and 0 both mean none.
                $serviceId = self::optionalInt('provision_service_id') ?: null;

                try {
                    ServicePlanService::storeIntent($doc, $intent, $serviceId);
                } catch (\InvalidArgumentException $e) {
                    throw new AjaxException($e->getMessage());
                }
            }

            return null;
        }

        return [
            'needs_provision_confirm' => true,
            'preview'                 => ServicePlanService::provisionPreview($doc),
        ];
    }
}
