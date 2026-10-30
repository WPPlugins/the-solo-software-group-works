<?php
// src/Utils/Pagination/PaginatedResult.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Utils\Pagination;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\FilterCollection;

/**
 * PaginatedResult
 *
 * Immutable value object for paginated repository results.
 *
 * Provides totalPages() for pagination links.
 * Used by all list pages for consistent, type-safe pagination.
 *
 * @template T of \TSSG\Works\Model\AbstractModule
 */
final class PaginatedResult
{
    public readonly array $items;
    public readonly int $total;
    public readonly int $perPage;
    public readonly int $currentPage;
    public readonly ?string $sortField;
    public readonly string $sortDir; // 'ASC', 'DESC'
    public readonly FilterCollection $filters;
    public readonly string $viewMode; // 'default', 'drafts', 'trash'
    
    /**
     * @param T[] $items        Current page model instances
     * @param int $total        Total records matching filters
     * @param int $perPage      Items per page
     * @param int $currentPage  Current page (1-based)
     * @param string $viewMode  Active view mode
     */
    public function __construct(
        array $items,
        int $total,
        int $perPage,
        int $currentPage,
        ?string $sortField = null,
        string $sortDir = 'DESC',
        ?FilterCollection $filters = null,
        string $viewMode = 'default'
    ) {
        $this->items       = $items;
        $this->total       = $total;
        $this->perPage     = $perPage;
        $this->currentPage = $currentPage;
        $this->sortField   = $sortField;
        $this->sortDir     = strtoupper($sortDir) === 'ASC' ? 'ASC' : 'DESC';
        $this->filters     = $filters ?? new FilterCollection();
        $this->viewMode    = in_array($viewMode, ['drafts', 'trash'], true) ? $viewMode : 'default';
    }

    /** Total number of pages (calculated) */
    public function totalPages(): int
    {
        return (int) ceil($this->total / $this->perPage);
    }
    
    /** Checks if there are more pages to load (for 'Load More' button) */
    public function hasMorePages(): bool
    {
        return $this->currentPage < $this->totalPages();
    }

    /** Whether we're in a special view (drafts or trash) */
    public function isDefaultView(): bool
    {
        return $this->viewMode === 'default';
    }

    /** Whether we're viewing trash */
    public function isTrashView(): bool
    {
        return $this->viewMode === 'trash';
    }

    /** Whether we're viewing drafts */
    public function isDraftsView(): bool
    {
        return $this->viewMode === 'drafts';
    }
}