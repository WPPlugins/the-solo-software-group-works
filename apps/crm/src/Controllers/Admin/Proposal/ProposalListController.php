<?php
// src/Controllers/Admin/Proposal/ProposalListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Proposal;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Crm\Model\ProposalActivityLog;
use TSSG\Works\Crm\Model\Quote;

/**
 * Proposals list page.
 *
 * Unified list for all proposal types (quote, estimate,
 * custom). Uses Quote::class as the model entry point
 * since the shared table returns all types.
 */
class ProposalListController extends AbstractListController
{
    protected function modelClass(): string
    {
        return Quote::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.proposal.proposal-list';
    }

    protected function pageTitle(): string
    {
        return 'Proposals';
    }

    protected function menuTitle(): string
    {
        return 'All Proposals';
    }

    protected function menuSlug(): string
    {
        return 'tssg-proposals-list';
    }

    protected function getSupportedFilters(): array
    {
        return [
            'search'           => 'search',
            'type'             => 'type',
            'status'           => 'status',
            'created_at_range' => 'created_at_range',
        ];
    }

    protected function getColumns(): array
    {
        return [
            ['key' => 'title',            'label' => 'Title'],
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
            ['key' => 'prepared_by', 'label' => 'Preparer', 'callback' => 'preparerName'],
            ['key' => 'total',       'label' => 'Total',    'callback' => 'formattedTotal', 'align' => 'right'],
            ['key' => 'created_at',  'label' => 'Created',  'format'   => 'date'],
        ];
    }

    protected function getEditSlugPrefix(): string
    {
        return 'tssg-proposal';
    }

    protected function getAddNewOptions(): array
    {
        return [
            ['label' => 'Quote',           'slug' => 'tssg-proposal-quote'],
            ['label' => 'Estimate',        'slug' => 'tssg-proposal-estimate'],
            ['label' => 'Custom Proposal', 'slug' => 'tssg-proposal-custom',       'feature' => Access::FEATURE_CUSTOM_PROPOSALS],
            ['label' => 'Service Plan',    'slug' => 'tssg-proposal-service-plan', 'feature' => Access::FEATURE_SERVICE_PLANS],
        ];
    }

    protected function activityPill(): ?array
    {
        return [
            'label' => 'Proposal Activity',
            'slug'  => 'tssg-proposal-activity',
        ];
    }

    protected function activityLogClass(): ?string
    {
        return ProposalActivityLog::class;
    }
}
