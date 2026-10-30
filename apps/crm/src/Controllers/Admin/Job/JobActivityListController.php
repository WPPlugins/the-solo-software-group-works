<?php
// src/Controllers/Admin/Job/JobActivityListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Job;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractActivityListController;
use TSSG\Works\Crm\Model\JobActivityLog;

/**
 * Job activity log list page.
 * Accessed via the Activity pill on jobs list.
 */
class JobActivityListController
    extends AbstractActivityListController
{
    protected function activityModelClass(): string
    {
        return JobActivityLog::class;
    }

    protected function activityPageTitle(): string
    {
        return 'Job Activity';
    }

    protected function activityMenuSlug(): string
    {
        return 'tssg-job-activity';
    }

    protected function backSlug(): string
    {
        return 'tssg-jobs-list';
    }

    protected function backLabel(): string
    {
        return 'Jobs';
    }

    protected function pageHintText(): string
    {
        return 'A read-only log of all job events including'
            . ' status changes, tasks, meetings, and'
            . ' service logs.';
    }
}
