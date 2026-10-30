<?php
// src/Controllers/Admin/Job/JobListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Job;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Crm\Model\JobActivityLog;
use TSSG\Works\Crm\Model\Project;

/**
 * Jobs list page.
 *
 * Unified list for all job types (project, service). Uses
 * Project::class as the model entry point since the shared
 * table returns all types.
 */
class JobListController extends AbstractListController
{
    protected function modelClass(): string
    {
        return Project::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.job.job-list';
    }

    protected function pageTitle(): string
    {
        return 'Jobs';
    }

    protected function menuTitle(): string
    {
        return 'All Jobs';
    }

    protected function menuSlug(): string
    {
        return 'tssg-jobs-list';
    }

    protected function getSupportedFilters(): array
    {
        $filters = [
            'search'           => 'search',
            'type'             => 'type',
            'status'           => 'status',
            'created_at_range' => 'created_at_range',
        ];

        // Services are a paid module: a build without them holds
        // projects only, so there is no type to filter by.
        if (!Access::carries(Access::FEATURE_SERVICES)) {
            unset($filters['type']);
        }

        return $filters;
    }

    protected function getColumns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Title'],
            [
                'key'          => 'status',
                'label'        => 'Status',
                'callback'     => 'statusLabel',
                'render'       => 'badge',
                'badge_prefix' => 'status',
            ],
            ['key' => 'reference_number', 'label' => 'Ref'],
            [
                'key'          => 'type',
                'label'        => 'Type',
                'callback'     => 'typeLabel',
                'render'       => 'badge',
                'badge_prefix' => '',
            ],
            ['key' => 'client_id',   'label' => 'Client',   'callback' => 'clientName'],
            ['key' => 'assigned_to', 'label' => 'Assigned', 'callback' => 'assignedName'],
            ['key' => 'start_date',  'label' => 'Start',    'format'   => 'date'],
            ['key' => 'created_at',  'label' => 'Created',  'format'   => 'date'],
        ];
    }

    protected function getEditSlugPrefix(): string
    {
        return 'tssg-job';
    }

    protected function getAddNewOptions(): array
    {
        return [
            ['label' => 'Project', 'slug' => 'tssg-job-project'],
            ['label' => 'Service', 'slug' => 'tssg-job-service', 'feature' => Access::FEATURE_SERVICES],
        ];
    }

    protected function activityPill(): ?array
    {
        return [
            'label' => 'Job Activity',
            'slug'  => 'tssg-job-activity',
        ];
    }

    protected function activityLogClass(): ?string
    {
        return JobActivityLog::class;
    }
}
