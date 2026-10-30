<?php
// src/Controllers/Admin/Job/TaskEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Job;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractViewController;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\JobTask;
use TSSG\Works\Crm\Model\Project;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;

/**
 * Task edit page.
 *
 * Read-mostly detail page for a single job task. No draft
 * system -- tasks are created via AJAX on the parent job.
 *
 * Pre-resolves all task display dates into view variables
 * so the task-details / task-actions / task-completion
 * blades carry no formatting calls.
 */
class TaskEditController extends AbstractViewController
{
    protected function modelClass(): string
    {
        return JobTask::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.job.task-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit Task';
    }

    protected function menuTitle(): string
    {
        return '';
    }

    protected function menuSlug(): string
    {
        return 'tssg-task-edit';
    }

    protected function backSlug(): string
    {
        return 'tssg-jobs-list';
    }

    protected function modelLabel(): string
    {
        return 'Task';
    }

    protected function resolveBackUrl(AbstractModel $model): string
    {
        $job = $this->resolveParentJob($model);
        if (!$job) {
            return parent::resolveBackUrl($model);
        }

        $slug = $job instanceof Service
            ? 'tssg-job-service'
            : 'tssg-job-project';

        return admin_url('admin.php?page=' . $slug . '&id=' . $job->id);
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var JobTask $model */
        $job = $this->resolveParentJob($model);

        if (!$job) {
            wp_die('Parent job not found.');
        }

        $jobType = $job instanceof Service ? 'service' : 'project';

        $client = $job->client_id
            ? AbstractClient::resolveById($job->client_id)
            : null;

        $completedByName = null;
        if ($model->completed_by) {
            $completedByName = UserSettings::displayName((int) $model->completed_by);
        }

        return [
            'job'                  => $job,
            'jobType'              => $jobType,
            'jobTitle'             => $job->displayTitle(),
            'client'               => $client,
            'completedByName'      => $completedByName,
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
            'focusCompletion'      => sanitize_key($_GET['focus'] ?? '') === 'completion',
            'isDeleted'            => $model->isDeleted(),
            'headerActions'        => [],
            'createdAtFormatted'   => $model->created_at
                ? FormatUtils::date($model->created_at, 'M j, Y')
                : '',
            'dueDateFormatted'     => $model->due_date
                ? FormatUtils::date($model->due_date)
                : '',
            'notifiedAtFormatted'  => $model->notified_at
                ? FormatUtils::date($model->notified_at, 'M j, Y g:i A')
                : '',
            'completedAtFormatted' => $model->completed_at
                ? FormatUtils::date($model->completed_at, 'M j, Y g:i A')
                : '',
        ];
    }

    private function resolveParentJob(AbstractModel $model): ?AbstractModel
    {
        return Project::find($model->job_id)
            ?? Service::find($model->job_id);
    }
}
