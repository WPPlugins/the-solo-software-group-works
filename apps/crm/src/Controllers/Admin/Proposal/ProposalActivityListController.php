<?php
// src/Controllers/Admin/Proposal/ProposalActivityListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Proposal;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractActivityListController;
use TSSG\Works\Crm\Model\ProposalActivityLog;

/**
 * Proposal activity log list page.
 * Accessed via the Activity pill on proposals list.
 */
class ProposalActivityListController
    extends AbstractActivityListController
{
    protected function activityModelClass(): string
    {
        return ProposalActivityLog::class;
    }

    protected function activityPageTitle(): string
    {
        return 'Proposal Activity';
    }

    protected function activityMenuSlug(): string
    {
        return 'tssg-proposal-activity';
    }

    protected function backSlug(): string
    {
        return 'tssg-proposals-list';
    }

    protected function backLabel(): string
    {
        return 'Proposals';
    }

    protected function pageHintText(): string
    {
        return 'A read-only log of all proposal events'
            . ' including sends, views, and status changes.';
    }
}
