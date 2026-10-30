<?php
// src/Utils/Filter.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Utils\Log;

/**
 * Represents a single filter with name, value, and operator.
 *
 * Examples:
 *   new Filter('status', 'active')                    -> WHERE status = 'active'
 *   new Filter('created_at', '2024-01-01', '>=')      -> WHERE created_at >= '2024-01-01'
 *   new Filter('email', '%gmail.com%', 'LIKE')        -> WHERE email LIKE '%gmail.com%'
 *   new Filter('deleted_at', null)                    -> WHERE deleted_at IS NULL
 *   new Filter('email', null, 'IS NOT EMPTY')         -> WHERE (email IS NOT NULL AND email != '')
 *   new Filter('phone', null, 'IS EMPTY')             -> WHERE (phone IS NULL OR phone = '')
 *
 * The IS NOT EMPTY / IS EMPTY operators are value-less. They
 * exist for "presence" checks against text columns where a
 * column may legitimately store either NULL or the empty
 * string and both should be treated as "no value".
 */
class Filter
{
    public readonly string $name;
    public readonly mixed $value;
    public readonly string $operator;

    /**
     * Create a new filter.
     *
     * @param string $name Column name to filter (e.g., 'status', 'created_at')
     * @param mixed $value Value to filter by (null for IS NULL, IS NOT EMPTY, IS EMPTY)
     * @param string $operator SQL operator (=, !=, >, <, >=, <=, LIKE, NOT LIKE, IS NOT EMPTY, IS EMPTY)
     */
    public function __construct(
        string $name,
        mixed $value,
        string $operator = '='
    ) {
        $this->name = $this->sanitizeName($name);
        $this->value = $this->sanitizeValue($value);
        $this->operator = $this->validateOperator($operator);
    }

    /**
     * Get the filter name (column name).
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Get the filter value.
     */
    public function getValue(): mixed
    {
        return $this->value;
    }

    /**
     * Get the SQL operator.
     */
    public function getOperator(): string
    {
        return $this->operator;
    }

    /**
     * Check if this is a NULL filter.
     */
    public function isNull(): bool
    {
        return $this->value === null
            && $this->operator === '=';
    }

    /**
     * Check if this is a value-less presence operator
     * (IS NOT EMPTY, IS EMPTY).
     */
    public function isPresence(): bool
    {
        return in_array(
            $this->operator,
            ['IS NOT EMPTY', 'IS EMPTY'],
            true
        );
    }

    /**
     * Check if this is a LIKE filter.
     */
    public function isLike(): bool
    {
        return in_array($this->operator, ['LIKE', 'NOT LIKE'], true);
    }

    /**
     * Convert to SQL WHERE fragment and parameter.
     *
     * Returns ['sql' => string, 'param' => mixed|null]
     *
     * Examples:
     *   Filter('status', 'active')               -> ['sql' => '`status` = %s', 'param' => 'active']
     *   Filter('deleted_at', null)               -> ['sql' => '`deleted_at` IS NULL', 'param' => null]
     *   Filter('email', null, 'IS NOT EMPTY')    -> ['sql' => '(`email` IS NOT NULL AND `email` != \'\')', 'param' => null]
     *   Filter('phone', null, 'IS EMPTY')        -> ['sql' => '(`phone` IS NULL OR `phone` = \'\')', 'param' => null]
     */
    public function toSql(): array
    {
        if ($this->operator === 'IS NOT EMPTY') {
            return [
                'sql'   => "(`{$this->name}` IS NOT NULL AND `{$this->name}` != '')",
                'param' => null,
            ];
        }

        if ($this->operator === 'IS EMPTY') {
            return [
                'sql'   => "(`{$this->name}` IS NULL OR `{$this->name}` = '')",
                'param' => null,
            ];
        }

        if ($this->isNull()) {
            return [
                'sql'   => "`{$this->name}` IS NULL",
                'param' => null,
            ];
        }

        if ($this->isLike()) {
            return [
                'sql'   => "`{$this->name}` {$this->operator} %s",
                'param' => $this->value,
            ];
        }

        return [
            'sql'   => "`{$this->name}` {$this->operator} %s",
            'param' => $this->value,
        ];
    }

    /**
     * Sanitize filter name (prevent SQL injection).
     * Only allows alphanumeric and underscores.
     */
    protected function sanitizeName(string $name): string
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
            Log::debug("[Filter] Invalid filter name attempted: $name");
            throw new \InvalidArgumentException("Invalid filter name: $name");
        }

        return $name;
    }

    /**
     * Sanitize filter value.
     * Empty strings become null.
     */
    protected function sanitizeValue(mixed $value): mixed
    {
        if ($value === '' || $value === null) {
            return null;
        }

        if (is_string($value)) {
            return sanitize_text_field($value);
        }

        return $value;
    }

    /**
     * Validate SQL operator.
     * Only allows safe, whitelisted operators.
     */
    protected function validateOperator(string $operator): string
    {
        // IN and NOT IN are absent on purpose. toSql() emits one
        // %s placeholder per filter, so a set operator would have
        // produced `col IN %s` and handed prepare() an array. Any
        // query needing a set builds it through the repository.
        $allowed = [
            '=', '!=', '>', '<', '>=', '<=',
            'LIKE', 'NOT LIKE',
            'IS NOT EMPTY', 'IS EMPTY',
        ];

        $operator = strtoupper(trim($operator));

        if (!in_array($operator, $allowed, true)) {
            Log::debug("[Filter] Invalid operator attempted: $operator");
            throw new \InvalidArgumentException("Invalid operator: $operator");
        }

        return $operator;
    }
}
