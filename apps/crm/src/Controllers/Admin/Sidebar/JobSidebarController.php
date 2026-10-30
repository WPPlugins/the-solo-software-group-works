<?php
// src/Controllers/Admin/Sidebar/JobSidebarController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Sidebar;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Controllers\Admin\Traits\ResolvesMeetingState;
use TSSG\Works\Controllers\Admin\Sidebar\AbstractSidebarController;

/**
 * Sidebar data for job edit pages (project + service).
 *
 * Job context resolves Client, Sender, Branding, Links,
 * Project, and Service tag groups. Templates with Invoice
 * tags are filtered out.
 */
class JobSidebarController extends AbstractSidebarController
{
    use ResolvesMeetingState;

    public function getData(): array
    {
        return [
            'notifiers'    => $this->loadNotifiers('job'),
            'activity'     => $this->loadActivity(),
            'meetingState' => $this->buildMeetingState(),
        ];
    }
}
