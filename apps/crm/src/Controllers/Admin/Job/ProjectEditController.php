<?php
// src/Controllers/Admin/Job/ProjectEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Job;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Project;

/**
 * Project edit page.
 */
class ProjectEditController extends AbstractJobEditController
{
    protected function modelClass(): string
    {
        return Project::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.job.project-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit Project';
    }

    protected function menuTitle(): string
    {
        return 'New Project';
    }

    protected function menuSlug(): string
    {
        return 'tssg-job-project';
    }
}
