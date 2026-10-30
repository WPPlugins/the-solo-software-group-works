<?php
// src/Controllers/Admin/Proposal/EstimateEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Proposal;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Estimate;

/**
 * Estimate edit page.
 */
class EstimateEditController extends AbstractProposalEditController
{
    protected function modelClass(): string
    {
        return Estimate::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.proposal.estimate-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit Estimate';
    }

    protected function menuTitle(): string
    {
        return 'New Estimate';
    }

    protected function menuSlug(): string
    {
        return 'tssg-proposal-estimate';
    }
}
