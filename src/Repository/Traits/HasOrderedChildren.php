<?php
// src/Repository/Traits/HasOrderedChildren.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository\Traits;

defined('ABSPATH') || exit;

/**
 * Trait for repositories managing ordered child records
 * (line items, tasks, questions) under a parent.
 *
 * All children use `sort_order` for ordering. The parent
 * FK is defined by the concrete repo via parentForeignKey().
 */
trait HasOrderedChildren
{
    /**
     * The foreign key column pointing to the parent record.
     */
    abstract protected function parentForeignKey(): string;

    /**
     * Active (non-deleted) children for a parent, ordered
     * by sort_order ascending. Prunes abandoned blank rows
     * before querying.
     */
    public function findByParent(int $parentId): array
    {
        $this->pruneEmpty($parentId);

        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter($this->parentForeignKey(), $parentId)
                ->sortBy('sort_order', 'ASC')
        );
    }

    /**
     * Count of active children for a parent.
     */
    public function countByParent(int $parentId): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->filter($this->parentForeignKey(), $parentId)
        );
    }

    /**
     * Reorder children by writing new sort_order values from
     * an ordered ID array. Scoped to parent FK for safety.
     *
     * @param int[] $sortedIds Ordered child IDs
     */
    public function reorder(int $parentId, array $sortedIds): bool
    {
        $now = current_time('mysql');
        $fk  = $this->parentForeignKey();

        foreach ($sortedIds as $index => $childId) {
            $this->db->update(
                $this->table,
                ['sort_order' => (int) $index, 'updated_at' => $now],
                ['id' => (int) $childId, $fk => $parentId]
            );
        }

        return true;
    }

    /**
     * Hard-delete all children for a parent.
     *
     * @return int Number of rows deleted
     */
    public function deleteByParent(int $parentId): int
    {
        return $this->executeDelete(
            $this->query()
                ->filter($this->parentForeignKey(), $parentId)
        );
    }

    /**
     * Next sort_order value for appending a new child.
     * MAX(sort_order) + 1 among active children.
     */
    public function nextSortOrder(int $parentId): int
    {
        $max = $this->aggregate(
            $this->query()
                ->excludeDeleted()
                ->filter($this->parentForeignKey(), $parentId),
            'MAX',
            'sort_order'
        );

        return ((int) $max) + 1;
    }

    /**
     * Hard-delete children where every user-editable column
     * is null, empty, or zero (abandoned add clicks). Uses
     * schema introspection so it works for any child table
     * without per-repo overrides.
     */
    protected function pruneEmpty(int $parentId): void
    {
        $skip = [
            $this->primaryKey,
            $this->parentForeignKey(),
            'sort_order',
            'created_at',
            'updated_at',
            'deleted_at',
            'draft',
        ];

        $userCols = array_diff($this->tableColumns(), $skip);
        if (empty($userCols)) {
            return;
        }

        $parts = [];
        foreach ($userCols as $col) {
            // '0' as a string: a bare 0 makes MySQL cast the column, and
            // any non-numeric text casts to 0, so a title-only row read
            // as empty and was deleted.
            $parts[] = "(`{$col}` IS NULL OR `{$col}` = '' OR `{$col}` = '0')";
        }

        $this->executeDelete(
            $this->query()
                ->filter($this->parentForeignKey(), $parentId)
                ->excludeDeleted()
                ->where(implode(' AND ', $parts))
        );
    }
}
