<?php
// src/Controllers/Admin/Client/ClientActivityListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Client;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractActivityListController;
use TSSG\Works\Crm\Model\ClientActivityLog;

/**
 * Client activity log list page.
 * Accessed via the Activity pill on clients list.
 */
class ClientActivityListController
    extends AbstractActivityListController
{
    protected function activityModelClass(): string
    {
        return ClientActivityLog::class;
    }

    protected function activityPageTitle(): string
    {
        return 'Client Activity';
    }

    protected function activityMenuSlug(): string
    {
        return 'tssg-client-activity';
    }

    protected function backSlug(): string
    {
        return 'tssg-clients-list';
    }

    protected function backLabel(): string
    {
        return 'Clients';
    }

    protected function pageHintText(): string
    {
        return 'A read-only log of all client events'
            . ' including SMS opt-ins, opt-outs, welcome'
            . ' messages, and inbound replies.';
    }
}
