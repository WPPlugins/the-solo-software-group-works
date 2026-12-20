<?php
// src/Repository/AbstractMessageRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractMessage;
use TSSG\Works\Model\AbstractModel;

/**
 * Base repository for message templates (Email, MMS).
 *
 * Single table with type discriminator. Adds slug lookups
 * for NotificationService, system template queries, and
 * search.
 */
abstract class AbstractMessageRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_messages';
    protected ?string $modelClass = null;

    /**
     * Type-scoped find. Ensures EmailMessageRepository only
     * returns email rows, MmsMessageRepository only MMS rows.
     */
    public function find(int $id): ?AbstractModel
    {
        $query = $this->query()
            ->filter('id', $id)
            ->limit(1);

        $this->applyTypeScope($query);

        [$sql, $params] = $query->toSelectSql();

        $row = $this->db->get_row(
            $this->db->prepare($sql, $params),
            ARRAY_A
        );

        return $row ? new $this->modelClass($row) : null;
    }

    // -- Slug lookups

    /**
     * Find a template by slug and type.
     */
    public function findBySlug(string $slug, string $type): ?AbstractMessage
    {
        $rows = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('slug', $slug)
                ->filter('type', $type)
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * Find an active, non-draft template by slug and type.
     * Returns null if inactive or draft -- caller should
     * fall back to StockMessages.
     */
    public function findActiveBySlug(string $slug, string $type): ?AbstractMessage
    {
        $rows = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('slug', $slug)
                ->filter('type', $type)
                ->filter('active', 1)
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * The active, non-draft notifiers of one category and channel, by
     * title: the saved replies the email modal's Insert lists
     * (Mail\SavedReplies).
     *
     * @return AbstractMessage[]
     */
    public function activeOfCategory(string $category, string $type, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('category', $category)
                ->filter('type', $type)
                ->filter('active', 1)
                ->sortBy('title', 'ASC')
                ->limit($limit)
        );
    }

    // -- System template queries

    /**
     * @return AbstractMessage[]
     */
    public function findSystemTemplates(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('is_system', 1)
                ->sortBy('category', 'ASC')
        );
    }

    // -- Filter helpers

    /**
     * Distinct non-empty category values from non-deleted
     * records. Used by list page filter options.
     *
     * @return string[]
     */
    public function distinctCategories(): array
    {
        $rows = $this->db->get_col(
            $this->db->prepare(
                "SELECT DISTINCT category
                 FROM %i
                 WHERE category IS NOT NULL
                   AND category != ''
                   AND deleted_at IS NULL",
                $this->table
            )
        );

        return $rows ?: [];
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['title', 'slug', 'subject', 'category'],
            defaultSortField: 'title',
            defaultSortDirection: 'ASC',
        );
    }
}
