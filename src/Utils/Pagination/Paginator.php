<?php
// src/Utils/Pagination/Paginator.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Utils\Pagination;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractModel;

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
    public static function fromGlobals(
        string $modelClass,
        array $filterMap = [],
        int $defaultPerPage = 25,
        ?SortCriteria $defaultSort = null
    ): PaginatedResult {
        $request = PaginationRequest::fromGlobals($filterMap, $defaultSort);
        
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
