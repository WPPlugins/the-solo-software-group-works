<?php
// src/Repository/SurveyRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Survey;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\SearchConfig;

/**
 * Repository for surveys.
 *
 * Standard CRUD plus survey-specific helpers for default
 * management, testimonial cascade, and search.
 */
final class SurveyRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_surveys';
    protected ?string $modelClass = Survey::class;

    /**
     * The single Survey row flagged as default.
     */
    public function findDefault(): ?Survey
    {
        $rows = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('is_default', 1)
                ->limit(1)
        );
        return $rows[0] ?? null;
    }

    /**
     * Find a survey by slug (for idempotent stock seeding).
     * Includes deleted so seeder detects existing slugs.
     */
    public function findBySlug(string $slug): ?Survey
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }
        return $this->findOneBy('slug', $slug, true);
    }

    /**
     * Clear is_default on every row except the given id.
     */
    public function clearOtherDefaults(int $exceptId): int
    {
        return $this->executeUpdate(
            $this->query()
                ->filter('is_default', 1)
                ->filter('id', $exceptId, '!='),
            ['is_default' => 0]
        );
    }

    /**
     * id -> title map for filter dropdowns.
     *
     * @return array<int, string>
     */
    public function idTitleMap(): array
    {
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT id, title FROM %i
             WHERE deleted_at IS NULL
             ORDER BY title ASC, id ASC",
            $this->table
        ), ARRAY_A) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $title = trim((string) ($r['title'] ?? ''));
            if ($title === '') {
                $title = 'Untitled Survey #' . (int) $r['id'];
            }
            $out[(int) $r['id']] = $title;
        }
        return $out;
    }

    /**
     * Count non-deleted surveys with testimonial invite on.
     */
    public function countWithTestimonialOption(): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->filter('allow_testimonial_cta', 1)
        );
    }

    /**
     * IDs of non-deleted surveys with testimonial invite on.
     *
     * @return int[]
     */
    public function idsWithTestimonialOptionOn(): array
    {
        [$sql, $params] = $this->query()
            ->select('id')
            ->excludeDeleted()
            ->filter('allow_testimonial_cta', 1)
            ->toSelectSql();

        $rows = $this->db->get_col($this->db->prepare($sql, $params));

        return array_map('intval', $rows ?: []);
    }

    /**
     * Bulk-clear the testimonial invite flag on every
     * non-deleted survey.
     */
    public function clearAllTestimonialOptions(): int
    {
        return $this->executeUpdate(
            $this->query()
                ->excludeDeleted()
                ->filter('allow_testimonial_cta', 1),
            ['allow_testimonial_cta' => 0]
        );
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['title', 'intro_text'],
            dateFields: ['created_at', 'updated_at'],
        );
    }
}
