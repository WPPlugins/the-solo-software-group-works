<?php
// src/Utils/Pagination/SortCriteria.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Utils\Pagination;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

/**
 * Immutable sort criteria value object.
 * 
 * Encapsulates field and direction with validation.
 */
final class SortCriteria
{
    public readonly string $field;
    public readonly string $direction;

    /**
     * @param string $field Field name to sort by
     * @param string $direction 'ASC' or 'DESC'
     */
    public function __construct(string $field, string $direction = 'DESC')
    {
        // Validate field name (alphanumeric + underscores only)
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $field)) {
            throw new \InvalidArgumentException("Invalid sort field: $field");
        }
        
        $this->field = $field;
        $this->direction = strtoupper($direction) === 'ASC' ? 'ASC' : 'DESC';
    }

    /**
     * Create default sort (created_at DESC)
     */
    public static function default(): self
    {
        return new self('created_at', 'DESC');
    }

    /**
     * Reverse the sort direction
     */
    public function reverse(): self
    {
        $newDirection = $this->direction === 'ASC' ? 'DESC' : 'ASC';
        return new self($this->field, $newDirection);
    }

    /**
     * Check if this is the default sort
     */
    public function isDefault(): bool
    {
        return $this->field === 'created_at' && $this->direction === 'DESC';
    }

    /**
     * Convert to array
     */
    public function toArray(): array
    {
        return [
            'field' => $this->field,
            'direction' => $this->direction
        ];
    }
}