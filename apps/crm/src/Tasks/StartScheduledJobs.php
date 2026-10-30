<?php
// src/Tasks/StartScheduledJobs.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractJob;
use TSSG\Works\Crm\Model\JobActivityLog;
use TSSG\Works\Crm\Repository\ProjectRepository;
use TSSG\Works\Tasks\AbstractTask;

/**
 * Daily auto-start of projects whose start_date has arrived, read
 * from their own repository, scoped to their type
 * (findReadyToActivate()), so each is started, and logged, once.
 *
 * Services are left alone: a service's status is its billing
 * (AbstractJob), set by ServiceBillingService. Starting one here
 * made a service never billed read active, and flipped one whose
 * billing was stopped back to active the next day.
 */
class StartScheduledJobs extends AbstractTask
{
    protected static function hook(): string
    {
        return 'tssg_start_scheduled_jobs';
    }

    protected static function handle(): void
    {
        $jobs = (new ProjectRepository())->findReadyToActivate();

        $started = 0;

        foreach ($jobs as $job) {
            $job->status = AbstractJob::STATUS_ACTIVE;

            if (!$job->save()) {
                static::log('Failed to start job ID: ' . $job->id);
                continue;
            }

            $ref = $job->reference_number ?: ('Job #' . $job->id);
            JobActivityLog::record($job, JobActivityLog::ACTION_AUTO_STARTED, $job->typeLabel() . " {$ref} auto-started (scheduled start date reached).");
            $started++;
        }

        if ($started > 0) {
            static::log("Auto-started {$started} job(s).");
        }
    }
}
