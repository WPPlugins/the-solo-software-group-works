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
 * Proposal send, resend, and preview, and the two answers staff
 * record by hand, on the same nonce and tier as the send they stand
 * beside: Mark as Sent, the proposal put before the client with no
 * email (ProposalService::markSent()), with the sentence its confirm
 * asks (mark_sent_ask), and Mark as Declined, an answer the client
 * gave some other way (ProposalService::decline()).
 *
 * A service plan's first send is interrupted with a provisioning
 * preview stating what acceptance will do; the client re-posts
 * with provision_confirmed and an optional chosen intent. Mark as
 * Sent commits a plan's terms as a send does, so it is interrupted
 * the same way.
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

    public static function route(): array
    {
        return match (self::optionalKey('action_type')) {
            'mark_sent'     => self::markSent(),
            'mark_sent_ask' => self::markSentAsk(),
            'mark_declined' => self::markDeclined(),
            default         => parent::route(),
        };
    }

    /**
     * What Mark as Sent's confirm asks, read as the button is pressed:
     * the sentence names the reminders that would follow, and the
     * dates they hang on may have been edited since the page loaded.
     */
    private static function markSentAsk(): array
    {
        $proposal = self::loadDocument();

        if (!$proposal->canSend()) {
            throw new AjaxException('Only a proposal that has not been sent can be marked as sent.');
        }

        return ['ask' => ProposalService::markSentQuestion($proposal)];
    }

    private static function markSent(): array
    {
        $proposal = self::loadDocument();
        self::recomputeTotals($proposal);
        $proposal = self::loadDocument();

        $interrupt = self::provisionQuestion($proposal);
        if ($interrupt !== null) {
            return $interrupt;
        }

        $result = ProposalService::markSent($proposal);
        if (!$result['success']) {
            throw new AjaxException($result['message']);
        }

        return [
            'message' => $result['message'],
            'url'     => $result['url'] ?? '',
            'status'  => $proposal->status,
            'sent_at' => $proposal->sent_at,
        ];
    }

    /** The reason is the staff member's note of what the client said, and may be empty. */
    private static function markDeclined(): array
    {
        $proposal = self::loadDocument();

        $result = ProposalService::decline($proposal, self::optionalTextarea('reason'), false);
        if (!$result['success']) {
            throw new AjaxException($result['message']);
        }

        return ['message' => $result['message'], 'status' => $proposal->status];
    }

    protected static function loadDocument(): AbstractProposal
    {
        $id = self::requireInt('proposal_id');
        return AbstractProposal::resolveById($id)
            ?? throw new AjaxException('Proposal not found.', 404);
    }

    /** Only a proposal still open is recomputed before a preview or a send; an accepted one keeps what was signed (R7 C6). */
    protected static function recomputeTotals(object $doc): void
    {
        if ($doc instanceof AbstractProposal && !$doc->isLocked() && !$doc->isDeleted()) {
            ProposalService::recomputeTotals($doc);
        }
    }

    protected static function renderDocument(object $doc): string
    {
        return ProposalService::renderDocument($doc, signMode: 'preview');
    }

    protected static function sendDocument(object $doc): array
    {
        return ProposalService::send($doc);
    }

    /**
     * Send's interrupt is the provisioning question. A proposal
     * whose address is marked bounced passes unasked, since send()
     * refuses it and the operator would answer a question that
     * cannot apply. Mark as Sent emails nobody, so it goes straight
     * to the question.
     */
    protected static function beforeSend(object $doc): ?array
    {
        return ProposalService::bounceRefusal($doc) === null
            ? self::provisionQuestion($doc)
            : null;
    }

    private static function provisionQuestion(object $doc): ?array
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
