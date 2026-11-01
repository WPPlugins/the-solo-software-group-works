<?php
// src/Service/JobService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\AbstractJob;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Model\JobActivityLog;
use TSSG\Works\Crm\Model\ProposalActivityLog;
use TSSG\Works\Crm\Model\Project;
use TSSG\Works\Crm\Model\Service;

/**
 * Job (Project / Service) lifecycle orchestration.
 *
 * Owns proposal-to-job creation extracted from
 * CreateJobHandler, and the dispatch-time gate for the
 * project reminder slugs.
 */
final class JobService
{
    public const TYPE_PROJECT = 'project';
    public const TYPE_SERVICE = 'service';

    /**
     * Create a new Project or Service from an accepted
     * proposal. Pre-fills context from the proposal, saves
     * as a draft, and writes activity log entries on both
     * records.
     *
     * @return array{
     *     job: Project|Service,
     *     edit_url: string,
     *     message: string,
     * }
     *
     * @throws \InvalidArgumentException when jobType is not
     *     'project' or 'service'.
     * @throws \RuntimeException when the proposal isn't
     *     accepted or persistence fails.
     */
    public static function createFromProposal(
        AbstractProposal $proposal,
        string $jobType
    ): array {
        if (
            $jobType !== self::TYPE_PROJECT
            && $jobType !== self::TYPE_SERVICE
        ) {
            throw new \InvalidArgumentException('Invalid job type.');
        }

        if ($proposal->status !== AbstractProposal::STATUS_ACCEPTED) {
            throw new \RuntimeException(
                'Only accepted proposals can create jobs.'
            );
        }

        $job = $jobType === self::TYPE_SERVICE
            ? new Service()
            : new Project();

        $job->draft       = true;
        $job->client_id   = $proposal->client_id;
        $job->contact_id  = $proposal->contact_id;
        $job->proposal_id = $proposal->id;
        // A typed title carries over; the default "Quote for ..." does
        // not, so the job takes its own default (Project for ...).
        $job->title       = $proposal->carriedTitle();
        $job->description = $proposal->description;
        $job->start_date  = $proposal->start_date;
        $job->assigned_to = AbstractJob::leadFromPreparer((int) ($proposal->prepared_by ?? 0));

        if ($jobType === self::TYPE_SERVICE && $proposal->end_date) {
            $job->contract_end = $proposal->end_date;
        }
        // A new proposal seeds both dates to the day it was made, so an
        // end date equal to the start is no due date.
        if ($jobType === self::TYPE_PROJECT && $proposal->end_date && $proposal->end_date !== $proposal->start_date) {
            $job->due_date = $proposal->end_date;
        }

        if (!$job->save()) {
            throw new \RuntimeException('Failed to create job.');
        }

        self::logCreation($job, $proposal, $jobType);

        $editPage = $jobType === self::TYPE_SERVICE
            ? 'tssg-job-service'
            : 'tssg-job-project';
        $editUrl  = admin_url(
            'admin.php?page=' . $editPage . '&id=' . $job->id
        );

        return [
            'job'      => $job,
            'edit_url' => $editUrl,
            'message'  => ucfirst($jobType) . ' created successfully.',
        ];
    }

    /**
     * Dispatch-time gate for the project-reminder and project-due
     * slugs. The reminder still applies while its project exists and
     * has not been completed, and while its lead is still a CRM User
     * (a lead moved to Servicer or out of the CRM could not open the
     * project it links to); reconciliation cancels the row when the
     * dates move, this catches a completion or a role change in the
     * interim.
     */
    public static function stillScheduled(object $recipient, array $context): bool
    {
        if ($recipient instanceof \WP_User && !Access::isCrmUser((int) $recipient->ID)) {
            return false;
        }

        $id      = (int) ($context['project_id'] ?? 0);
        $project = $id > 0 ? Project::find($id) : null;

        return $project !== null
            && !$project->isDeleted()
            && $project->status !== Project::STATUS_COMPLETE;
    }

    private static function logCreation(
        Project|Service $job,
        AbstractProposal $proposal,
        string $jobType
    ): void {
        $client = $proposal->client_id
            ? AbstractClient::resolveById($proposal->client_id)
            : null;

        $clientName = $client->title ?? '';
        $clientType = $client->type ?? 'residential';
        $refLabel   = $proposal->reference_number
            ?: 'Proposal #' . $proposal->id;
        $typeLabel  = ucfirst($jobType);

        $jobLinks = [
            ActivityLog::link(
                'proposal',
                $proposal->id,
                $refLabel,
                ['proposal_type' => $proposal->type]
            ),
        ];
        if ($clientName) {
            $jobLinks[] = ActivityLog::link(
                'client',
                $proposal->client_id,
                $clientName,
                ['client_type' => $clientType]
            );
        }

        ActivityLog::recordAdmin(
            $job,
            JobActivityLog::ACTION_CREATED,
            $typeLabel . ' created from ' . $refLabel
                . ($clientName !== '' ? ' for ' . $clientName : ''),
            ['links' => $jobLinks]
        );

        $jobRef = $job->reference_number ?: 'Job #' . $job->id;
        ActivityLog::recordAdmin(
            $proposal,
            ProposalActivityLog::ACTION_JOB_CREATED,
            $typeLabel . ' ' . $jobRef . ' created from this proposal',
            ['links' => [
                ActivityLog::link(
                    'job',
                    $job->id,
                    $jobRef,
                    ['job_type' => $jobType]
                ),
            ]]
        );
    }
}
