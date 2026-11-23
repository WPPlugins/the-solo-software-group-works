<?php
// src/Controllers/Admin/Abstract/AbstractActivityListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Abstract;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Pagination\PaginatedResult;

/**
 * Base controller for per-module activity log list pages.
 *
 * All activity log lists share the same structure: read-only,
 * no drafts/trash, same columns, same filter shape. Only the
 * scoped model class and display strings differ.
 *
 * Concrete subclasses declare ~6 abstract methods for the
 * varying values and inherit everything else.
 */
abstract class AbstractActivityListController
    extends AbstractListController
{

    // -- Abstract: module-specific values

    /** Scoped ActivityLog subclass (e.g. InvoiceActivityLog). */
    abstract protected function activityModelClass(): string;

    /** Page title (e.g. "Invoice Activity"). */
    abstract protected function activityPageTitle(): string;

    /** Menu slug (e.g. "tssg-invoice-activity"). */
    abstract protected function activityMenuSlug(): string;

    /** Back link target slug (e.g. "tssg-invoices-list"). */
    abstract protected function backSlug(): string;

    /** An activity page sits under the list its back link leads to. */
    public function underSlug(): string
    {
        return $this->backSlug();
    }

    /** Back link label (e.g. "Invoices"). */
    abstract protected function backLabel(): string;

    /** Page hint description text. */
    abstract protected function pageHintText(): string;

    // -- Wired to AbstractListController

    protected function modelClass(): string
    {
        return $this->activityModelClass();
    }

    protected function viewPath(): string
    {
        return 'admin.partials.activity-log-list';
    }

    protected function pageTitle(): string
    {
        return $this->activityPageTitle();
    }

    protected function menuTitle(): string
    {
        return '';
    }

    protected function menuSlug(): string
    {
        return $this->activityMenuSlug();
    }

    /**
     * Standard 4-column layout for all activity lists.
     */
    protected function getColumns(): array
    {
        return [
            [
                'key'   => 'description',
                'label' => 'Event',
            ],
            [
                'key'          => 'action',
                'label'        => 'Action',
                'render'       => 'badge',
                'badge_prefix' => 'action',
            ],
            [
                'key'   => 'actor_type',
                'label' => 'Actor',
            ],
            [
                'key'    => 'created_at',
                'label'  => 'Date',
                'format' => 'datetime',
            ],
        ];
    }

    /**
     * Action filter uses 'log_action' to avoid the
     * WordPress-reserved $_POST['action'] collision.
     */
    protected function getSupportedFilters(): array
    {
        return [
            'search' => 'search',
            'action' => 'log_action',
        ];
    }

    protected function getEditSlugPrefix(): string
    {
        return 'tssg-activity-log-view';
    }

    protected function getAddNewOptions(): array
    {
        return [];
    }

    /**
     * Activity logs have no drafts or trash.
     */
    protected function getViewCounts(): array
    {
        $modelClass = $this->activityModelClass();
        $repo       = $modelClass::repo();

        return [
            'default' => $repo
                ? $repo->countFiltered(new FilterCollection())
                : 0,
            'drafts'  => 0,
            'trash'   => 0,
        ];
    }

    /**
     * Inject activity-specific view data for the shared Blade.
     */
    protected function afterDataLoaded(
        PaginatedResult $result,
        array $viewData
    ): array {
        return [
            'pageHintText' => $this->pageHintText(),
            'pageSlug'     => $this->activityMenuSlug(),
            'backSlug'     => $this->backSlug(),
            'backLabel'    => $this->backLabel(),
        ];
    }
}
