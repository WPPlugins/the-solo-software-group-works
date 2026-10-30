<?php
// src/Model/Traits/IsOrderedChild.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model\Traits;

defined('ABSPATH') || exit;

/**
 * Static wrappers for repo-level ordered-child operations.
 *
 * Models using this trait belong to a parent record and are
 * sorted by sort_order. The underlying repo must use the
 * HasOrderedChildren trait.
 *
 * Provides a clean API so callers (handlers, services) talk
 * to the model, never the repo directly.
 */
trait IsOrderedChild
{
    /**
     * Count active (non-deleted) children for a parent.
     */
    public static function countFor(int $parentId): int
    {
        return static::repo()->countByParent($parentId);
    }

    /**
     * Next sort_order value for a new child (MAX + 1).
     */
    public static function nextSortOrder(int $parentId): int
    {
        return static::repo()->nextSortOrder($parentId);
    }

    /**
     * Write new sort_order values from an ordered ID array.
     */
    public static function reorder(int $parentId, array $sortedIds): bool
    {
        return static::repo()->reorder($parentId, $sortedIds);
    }
}
