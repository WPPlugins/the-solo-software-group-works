<?php
// src/Controllers/Admin/Proposal/CustomProposalEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Proposal;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\CustomProposal;

/**
 * Custom Proposal edit page.
 */
class CustomProposalEditController extends AbstractProposalEditController
{
    protected function modelClass(): string
    {
        return CustomProposal::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.proposal.custom-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit Custom Proposal';
    }

    protected function menuTitle(): string
    {
        return 'New Custom Proposal';
    }

    protected function menuSlug(): string
    {
        return 'tssg-proposal-custom';
    }
}
