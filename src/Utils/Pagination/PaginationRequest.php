<?php
// src/Utils/Pagination/PaginationRequest.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Utils\Pagination;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\FilterCollection;

/**
 * Immutable request object for pagination parameters.
 * 
 * Handles parsing, validation, and sanitization from various sources
 * ($_GET, $_POST, arrays, manual construction).
 */
final class PaginationRequest
{
    public readonly int $page;
    public readonly int $perPage;
    public readonly FilterCollection $filters;
    public readonly ?SortCriteria $sort;
    public readonly string $viewMode; // 'default', 'drafts', 'trash'

    /**
     * @param int $page Current page (1-based)
     * @param int $perPage Items per page
     * @param FilterCollection $filters 
     * @param SortCriteria|null $sort Sort criteria (null = use default)
     * @param string $viewMode View mode: 'default', 'drafts', or 'trash'
     */
    public function __construct(
        int $page = 1,
        int $perPage = 25,
        ?FilterCollection $filters = null,
        ?SortCriteria $sort = null,
        string $viewMode = 'default'
    ) {
        $this->page     = max(1, $page);
        $this->perPage  = max(1, min(100, $perPage)); // Cap at 100
        $this->filters  = $filters ?? new FilterCollection();
        $this->sort     = $sort ?? SortCriteria::default();
        $this->viewMode = self::sanitizeViewMode($viewMode);
    }

    /**
     * Sanitize view mode to allowed values only.
     */
    private static function sanitizeViewMode(string $mode): string
    {
        return in_array($mode, ['drafts', 'trash'], true) ? $mode : 'default';
    }

    /**
     * Sort criteria for a requested field, or the fallback when
     * the field is empty or outside the alphabet SortCriteria
     * accepts. sanitize_key lets a dash through, which the
     * SortCriteria constructor would throw on; whether the column
     * exists on the table is the repository's check.
     */
    private static function sortFrom(string $field, string $direction, ?SortCriteria $fallback): ?SortCriteria
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $field)) {
            return $fallback;
        }

        return new SortCriteria($field, $direction);
    }

    /**
     * Create from $_GET parameters (used by page controllers)
     * 
     * Expected params:
     * - paged: page number
     * - per_page: items per page
     * - sort_by: field to sort by
     * - sort_dir: ASC or DESC
     * - view_mode: 'default', 'drafts', or 'trash'
     * 
     * @param array $filterMap Maps filter names to GET param names
     * @return self
     */
    public static function fromGlobals(array $filterMap = [], ?SortCriteria $defaultSort = null): self
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query parameters on a capability-gated admin page
        $page      = max(1, absint($_GET['paged'] ?? 1));
        $perPage   = max(1, absint($_GET['per_page'] ?? 25));
        $filters   = FilterCollection::fromGlobals($filterMap);
        $sortField = sanitize_key($_GET['sort_by'] ?? '');
        $sortDir   = sanitize_key($_GET['sort_dir'] ?? 'DESC');
        $sort      = self::sortFrom($sortField, $sortDir, $defaultSort);
        $viewMode  = sanitize_key($_GET['view_mode'] ?? 'default');
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        
        return new self($page, $perPage, $filters, $sort, $viewMode);
    }

    /**
     * Create from $_POST parameters (used by AJAX handlers)
     * 
     * Expected params:
     * - page: page number
     * - per_page: items per page
     * - sort_by: field to sort by
     * - sort_dir: ASC or DESC
     * - view_mode: 'default', 'drafts', or 'trash'
     * 
     * @param array $filterMap Maps filter names to POST param names
     * @param array $post POST data (typically $_POST)
     * @return self
     */
    public static function fromPost(array $post, array $filterMap = []): self
    {
        $page      = max(1, absint($post['page'] ?? 1));
        $perPage   = max(1, absint($post['per_page'] ?? 25));
        $filters   = FilterCollection::fromPost($post, $filterMap);
        $sortField = sanitize_key($post['sort_by'] ?? '');
        $sortDir   = sanitize_key($post['sort_dir'] ?? 'DESC');
        $sort      = self::sortFrom($sortField, $sortDir, null);
        $viewMode  = sanitize_key($post['view_mode'] ?? 'default');
        
        return new self($page, $perPage, $filters, $sort, $viewMode);
    }
    
    /**
     * Create from AI Bot API
     * 
     * Example input from bot
     * 
     *  {
     *     "filters": {
     *       "type": "residential",
     *       "city": "Charlotte",
     *       "total_invoiced": { "gt": 10000 }
     *     },
     *     "order_by": {
     *       "field": "created_at",
     *       "dir": "DESC"
     *     },
     *     "limit": 20,
     *     "offset": 0
     *   }
     */
    public static function fromBot(array $botJson): self
    {
        $page      = (int) ($botJson['page'] ?? 1);
        $perPage   = (int) ($botJson['limit'] ?? 25);
        $filters   = $botJson['filters'] ?? [];
        $sortData  = $botJson['order_by'] ?? null;
    
        $sort = null;
        if ($sortData && isset($sortData['field'])) {
            $sort = new SortCriteria(
                $sortData['field'],
                $sortData['dir'] ?? 'DESC'
            );
        }
    
        // Bot queries always use default view (published records only)
        // TODO ALL_FILTERS - whitelist allowed filter keys
        $allowedFilters    = ['status', 'type', 'city', 'total_invoiced'];
        $sanitizedFilters  = [];
        foreach ($filters as $key => $value) {
            if (in_array($key, $allowedFilters)) {
                $sanitizedFilters[$key] = is_array($value)
                    ? $value
                    : sanitize_text_field($value);
            }
        }
    
        return new self($page, $perPage, $sanitizedFilters, $sort, 'default');
    }

    /**
     * Create from raw array (used in tests or manual construction)
     * 
     * @param array $data Associative array with optional keys:
     *                    - page (int)
     *                    - perPage (int)
     *                    - filters (array)
     *                    - sort (SortCriteria or ['field' => string, 'dir' => string])
     *                    - viewMode (string)
     * @return self
     */
    public static function fromArray(array $data): self
    {
        $page    = max(1, (int)($data['page'] ?? 1));
        $perPage = max(1, (int)($data['perPage'] ?? $data['per_page'] ?? 25));
        
        // Build FilterCollection
        $filters = new FilterCollection();
        if (isset($data['filters'])) {
            if ($data['filters'] instanceof FilterCollection) {
                $filters = $data['filters'];
            } elseif (is_array($data['filters'])) {
                foreach ($data['filters'] as $key => $value) {
                    $filters->addRaw($key, $value);
                }
            }
        }
        
        // Parse sort
        $sort = null;
        if (isset($data['sort'])) {
            if ($data['sort'] instanceof SortCriteria) {
                $sort = $data['sort'];
            } elseif (is_array($data['sort'])) {
                $sort = new SortCriteria(
                    $data['sort']['field'] ?? 'created_at',
                    $data['sort']['dir'] ?? 'DESC'
                );
            }
        }

        $viewMode = $data['viewMode'] ?? $data['view_mode'] ?? 'default';
        
        return new self($page, $perPage, $filters, $sort, $viewMode);
    }

    /**
     * Create a new request with different page number
     */
    public function withPage(int $page): self
    {
        return new self($page, $this->perPage, $this->filters, $this->sort, $this->viewMode);
    }

    /**
     * Create a new request with different sort criteria
     */
    public function withSort(SortCriteria $sort): self
    {
        return new self($this->page, $this->perPage, $this->filters, $sort, $this->viewMode);
    }

    /**
     * Create a new request with a different view mode
     */
    public function withViewMode(string $viewMode): self
    {
        return new self($this->page, $this->perPage, $this->filters, $this->sort, $viewMode);
    }

    /**
     * Get a filter value.
     */
    public function getFilter(string $key, mixed $default = null): mixed
    {
        return $this->filters->getValue($key, $default);
    }

    /**
     * Check if filter exists.
     */
    public function hasFilter(string $key): bool
    {
        return $this->filters->has($key);
    }
}
