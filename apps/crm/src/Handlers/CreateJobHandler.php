<?php
// src/Handlers/CreateJobHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Crm\Service\JobService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Create a new Project or Service from an accepted proposal.
 * Thin wrapper around JobService::createFromProposal() -- the
 * service handles status validation, field copy, save, and
 * activity log entries on the new job and the source
 * proposal.
 */
final class CreateJobHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_create_job';
    }

    protected static function actions(): array
    {
        return ['tssg_create_job' => 'handle'];
    }

    public static function handle(): array
    {
        $proposalId = self::requireInt('proposal_id');
        $jobType    = self::optionalKey('job_type');

        // Presence first, tier second. A build without services
        // has nowhere to open the job; a service the license does
        // not cover would open on a locked page the moment it was
        // created.
        if ($jobType === 'service') {
            if (!Access::carries(Access::FEATURE_SERVICES)) {
                throw new AjaxException('Services are not part of this edition.', 403);
            }
            self::requireFeature(Access::FEATURE_SERVICES);
        }

        $proposal = AbstractProposal::resolveById($proposalId);
        if (!$proposal) {
            throw new AjaxException('Proposal not found.', 404);
        }

        // A plan provisions its own service at acceptance; a job
        // created here would duplicate it.
        if ($proposal instanceof ServicePlan) {
            throw new AjaxException(
                'A service plan sets up its service on acceptance.'
            );
        }

        try {
            $result = JobService::createFromProposal($proposal, $jobType);
        } catch (\InvalidArgumentException $e) {
            throw new AjaxException($e->getMessage());
        } catch (\RuntimeException $e) {
            throw new AjaxException($e->getMessage());
        }

        return [
            'message'  => $result['message'],
            'edit_url' => $result['edit_url'],
            'job_id'   => $result['job']->id,
        ];
    }
}
