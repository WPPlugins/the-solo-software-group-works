<?php
// src/Controllers/Admin/Proposal/QuoteEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Proposal;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Quote;

/**
 * Quote edit page.
 */
class QuoteEditController extends AbstractProposalEditController
{
    protected function modelClass(): string
    {
        return Quote::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.proposal.quote-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit Quote';
    }

    protected function menuTitle(): string
    {
        return 'New Quote';
    }

    protected function menuSlug(): string
    {
        return 'tssg-proposal-quote';
    }
}
