<?php
// src/Handlers/ProposalInPersonSignHandler.php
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
 * Record an in-person signature on a proposal.
 *
 * The admin captures a present client's signature on the device from
 * the proposal preview modal. It produces the same accepted, locked
 * result as the public typed path and runs the same acceptance
 * finalize, so an invoice (and any deposit) is created and the
 * confirmation goes out. This is the one acceptance route open to a
 * logged-in admin; the public page bars admins so a proposal is never
 * accepted by its own preparer by accident.
 *
 * This is the admin path: it reads the posted values and hands them
 * to ProposalService::signInPerson() with no anchor visit, since a
 * core user already opens every proposal. The checks, the signature
 * validation and the activity entry live in the service.
 *
 * Two capture modes:
 *   draw -- a downscaled PNG data URI from the pad, stored as the
 *           signature with the printed name beside it.
 *   type -- a typed name for touch or accessibility, stored as the
 *           signature itself (no separate printed name), matching the
 *           public typed path's single-field rule.
 */
final class ProposalInPersonSignHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_proposal_sign_in_person';
    }

    protected static function actions(): array
    {
        return ['tssg_proposal_sign_in_person' => 'handle'];
    }

    public static function handle(): array
    {
        $proposal = AbstractProposal::resolveById(self::requireInt('proposal_id'));
        if (!$proposal) {
            throw new AjaxException('Proposal not found.', 404);
        }

        $mode        = self::optionalKey('mode', 'draw');
        $signature   = self::optionalString('signature');
        $printedName = $mode === 'type' ? '' : self::optionalString('printed_name');

        try {
            ProposalService::signInPerson($proposal, null, $mode, $signature, $printedName);
        } catch (\InvalidArgumentException $e) {
            throw new AjaxException($e->getMessage());
        }

        return [
            'message' => 'Signature recorded. This proposal is now accepted.',
        ];
    }
}
