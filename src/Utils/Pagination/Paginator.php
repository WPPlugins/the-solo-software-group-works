<?php
// src/Utils/Pagination/Paginator.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Utils\Pagination;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\ScopesLists;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\FilterCollection;

/**
 * Static paginator class - orchestrates pagination queries.
 * 
 * This is the main entry point for all pagination operations.
 * Handles the coordination between request parsing, repository querying,
 * and result building.
 */
final class Paginator
{
    /**
     * Paginate a model using a pagination request.
     * 
     * This is the primary method - use this everywhere you need pagination.
     * viewMode is read directly from the request object.
     * 
     * @param string $modelClass Fully qualified model class name
     * @param PaginationRequest $request Pagination parameters (includes viewMode)
     * @return PaginatedResult
     */
    public static function paginate(string $modelClass, PaginationRequest $request): PaginatedResult
    {
        $repo     = $modelClass::repo();
        $sort     = $request->sort ?? SortCriteria::default();
        $viewMode = $request->viewMode;
        
        $items = $repo->findPaginated(
            $request->filters,
            $sort,
            $request->perPage,
            $request->page,
            $viewMode
        );
        
        $total = $repo->countFiltered(
            $request->filters,
            $viewMode
        );
        
        return new PaginatedResult(
            items:       $items,
            total:       $total,
            perPage:     $request->perPage,
            currentPage: $request->page,
            sortField:   $sort->field,
            sortDir:     $sort->direction,
            filters:     $request->filters,
            viewMode:    $viewMode
        );
    }

    /**
     * Quick paginate from GET parameters (for controllers)
     * 
     * Reads view_mode from $_GET automatically via PaginationRequest::fromGlobals().
     * 
     * @param string $modelClass Model to paginate
     * @param array $filterMap Map of filter keys to GET param names
     * @param int $defaultPerPage Default items per page
     * @return PaginatedResult
     */
    /**
     * Narrow a list read to the viewer's own rows, for a model that
     * says its lists are scoped by person (ScopesLists: a Servicer's
     * receipts and trips). The model adds its prepared filter to the
     * collection and a viewer who sees every row passes untouched.
     *
     * One rule, asked by every read a list page makes: its first
     * render (fromGlobals() and AbstractListController's counts) and
     * its next page, its search and its fresh counts (ListHandler).
     * Until pass 5 of the security review only ListHandler asked,
     * so the page itself showed a Servicer everyone's rows and the
     * page after it showed their own (SECURITY.md, rule 30).
     */
    public static function scopeToViewer(string $modelClass, FilterCollection $filters, ?int $userId = null): FilterCollection
    {
        if (!is_a($modelClass, ScopesLists::class, true)) {
            return $filters;
        }

        return $modelClass::scopeListFor($filters, $userId ?? get_current_user_id());
    }

    public static function fromGlobals(
        string $modelClass,
        array $filterMap = [],
        int $defaultPerPage = 25,
        ?SortCriteria $defaultSort = null
    ): PaginatedResult {
        $request = PaginationRequest::fromGlobals($filterMap, $defaultSort);

        // A list's first render reads through here, and its next
        // page through ListHandler: both narrow a model that keeps
        // a person to their own rows, so no list can forget to.
        self::scopeToViewer($modelClass, $request->filters);

        // Override perPage if not set in GET
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
        if (!isset($_GET['per_page'])) {
            $request = new PaginationRequest(
                $request->page,
                $defaultPerPage,
                $request->filters,
                $request->sort,
                $request->viewMode
            );
        }
        
        return self::paginate($modelClass, $request);
    }

    /**
     * Quick paginate from POST parameters (for AJAX)
     * 
     * Reads view_mode from $post automatically via PaginationRequest::fromPost().
     * 
     * @param string $modelClass Model to paginate
     * @param array $post POST data
     * @param array $filterMap Map of filter keys to POST param names
     * @return PaginatedResult
     */
    public static function fromPost(
        string $modelClass,
        array $post,
        array $filterMap = []
    ): PaginatedResult {
        $request = PaginationRequest::fromPost($post, $filterMap);
        return self::paginate($modelClass, $request);
    }
}
