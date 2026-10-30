<?php
// src/Repository/TestimonialRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Testimonial;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\SearchConfig;

/**
 * Repository for testimonials.
 *
 * Standard CRUD plus stats aggregates, eligibility window
 * queries, approval filters, public shortcode display, and
 * search.
 */
final class TestimonialRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_testimonials';
    protected ?string $modelClass = Testimonial::class;

    /**
     * Approved testimonials, newest first. Optional rating
     * floor and source type narrowing.
     *
     * @return Testimonial[]
     */
    public function findApproved(
        ?int $ratingMin = null,
        ?string $sourceTypeFqn = null,
        int $limit = 10
    ): array {
        $query = $this->query()
            ->excludeDeleted()
            ->excludeDrafts()
            ->filter('status', Testimonial::STATUS_APPROVED)
            ->sortBy('approved_at', 'DESC')
            ->limit(max(1, $limit));

        if ($ratingMin !== null) {
            $query->filter('rating', max(1, $ratingMin), '>=');
        }

        if ($sourceTypeFqn) {
            $query->filter('source_type', $sourceTypeFqn);
        }

        return $this->execute($query);
    }

    /**
     * Count rows in a given status.
     */
    public function countByStatus(string $status): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('status', $status)
        );
    }

    /**
     * Average rating across approved testimonials.
     * Returns null when no approved rows exist.
     */
    public function averageApprovedRating(): ?float
    {
        $value = $this->aggregate(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('status', Testimonial::STATUS_APPROVED)
                ->where('rating IS NOT NULL'),
            'AVG',
            'rating'
        );

        return $value === null ? null : round((float) $value, 2);
    }

    /**
     * Most recent submission timestamp across non-trashed
     * testimonials.
     */
    public function lastSubmittedAt(): ?string
    {
        $value = $this->aggregate(
            $this->query()
                ->excludeDeleted()
                ->where('submitted_at IS NOT NULL'),
            'MAX',
            'submitted_at'
        );

        return $value ?: null;
    }

    /**
     * Count testimonial requests created for a given
     * client+source within the cooldown window.
     */
    public function countRecentForClientSource(
        int $clientId,
        ?string $sourceTypeFqn,
        ?int $sourceId,
        int $withinDays
    ): int {
        $cutoff = gmdate(
            'Y-m-d H:i:s',
            strtotime('-' . max(1, $withinDays) . ' days')
        );

        $query = $this->query()
            ->excludeDeleted()
            ->filter('client_id', $clientId)
            ->wherePrepared('created_at >= %s', $cutoff);

        if ($sourceTypeFqn) {
            $query->filter('source_type', $sourceTypeFqn);
        }

        if ($sourceId !== null) {
            $query->filter('source_id', $sourceId);
        }

        return $this->executeCount($query);
    }

    /**
     * Count testimonial requests created this calendar month
     * for a given client.
     */
    public function countThisMonthForClient(int $clientId): int
    {
        $startOfMonth = gmdate('Y-m-01 00:00:00');

        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->filter('client_id', $clientId)
                ->wherePrepared('created_at >= %s', $startOfMonth)
        );
    }

    /**
     * Subset of given IDs that are pending and not
     * deleted/draft. Used by bulk approve/reject.
     *
     * @param int[] $ids
     * @return int[]
     */
    public function filterToPending(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $ids = array_map('intval', $ids);
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        $rows = $this->db->get_col($this->db->prepare(
            "SELECT id FROM %i
             WHERE deleted_at IS NULL
               AND draft = 0
               AND status = %s
               AND id IN ($placeholders)",
            array_merge([$this->table, Testimonial::STATUS_PENDING], $ids)
        ));

        return array_map('intval', $rows ?: []);
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['body', 'title', 'display_name'],
            dateFields: ['created_at', 'updated_at', 'submitted_at', 'approved_at'],
        );
    }

    // -- Public display

    /**
     * Approved + consented testimonials for public display.
     *
     * Order modes: newest, highest, random.
     *
     * @return Testimonial[]
     */
    public function findApprovedForDisplay(
        ?int $ratingMin = null,
        ?string $sourceTypeFqn = null,
        int $limit = 10,
        string $order = 'newest'
    ): array {
        $limit = max(1, $limit);

        if ($order === 'random') {
            return $this->findApprovedRandom(
                $ratingMin, $sourceTypeFqn, $limit
            );
        }

        $query = $this->query()
            ->excludeDeleted()
            ->excludeDrafts()
            ->filter('status', Testimonial::STATUS_APPROVED)
            ->where('consented_at IS NOT NULL')
            ->limit($limit);

        if ($ratingMin !== null) {
            $query->filter('rating', max(1, $ratingMin), '>=');
        }

        if ($sourceTypeFqn) {
            $query->filter('source_type', $sourceTypeFqn);
        }

        if ($order === 'highest') {
            $query->sortBy('rating', 'DESC');
        } else {
            $query->sortBy('approved_at', 'DESC');
        }

        $rows = $this->execute($query);

        // Stable secondary sort for "highest"
        if ($order === 'highest') {
            usort($rows, function ($a, $b) {
                $rA = (int) ($a->rating ?? 0);
                $rB = (int) ($b->rating ?? 0);
                if ($rA !== $rB) return $rB <=> $rA;
                $tA = (string) ($a->approved_at ?? '');
                $tB = (string) ($b->approved_at ?? '');
                return strcmp($tB, $tA);
            });
        }

        return $rows;
    }

    /**
     * Random selector. Raw SQL required because SortCriteria
     * backticks every field, breaking ORDER BY RAND().
     */
    private function findApprovedRandom(
        ?int $ratingMin,
        ?string $sourceTypeFqn,
        int $limit
    ): array {
        $where  = ['deleted_at IS NULL'];
        $where[] = 'draft = 0';
        $where[] = $this->db->prepare('status = %s', Testimonial::STATUS_APPROVED);
        $where[] = 'consented_at IS NOT NULL';

        if ($ratingMin !== null) {
            $where[] = $this->db->prepare('rating >= %d', max(1, $ratingMin));
        }

        if ($sourceTypeFqn) {
            $where[] = $this->db->prepare('source_type = %s', $sourceTypeFqn);
        }

        // The WHERE pieces were prepared as they were added and hold
        // no placeholder of their own, so the one prepare() here binds
        // the table and the limit around them.
        $sql = 'SELECT * FROM %i'
            . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY RAND() LIMIT %d';

        $rows = $this->db->get_results(
            $this->db->prepare($sql, $this->table, $limit),
            ARRAY_A
        ) ?: [];

        return array_map(fn(array $r) => new Testimonial($r), $rows);
    }

    /**
     * Single approved + consented testimonial by id.
     * Used by the [tssg_testimonial id="N"] shortcode.
     */
    public function findApprovedConsentedById(int $id): ?Testimonial
    {
        if ($id <= 0) {
            return null;
        }

        $rows = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('id', $id)
                ->filter('status', Testimonial::STATUS_APPROVED)
                ->where('consented_at IS NOT NULL')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }
}
