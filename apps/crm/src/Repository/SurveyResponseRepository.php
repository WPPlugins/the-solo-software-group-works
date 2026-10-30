<?php
// src/Repository/SurveyResponseRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\SurveyResponse;
use TSSG\Works\Crm\Database\Tables\SurveyTable;
use TSSG\Works\Crm\Database\Tables\ClientTable;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Pagination\SortCriteria;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Repository\SearchJoin;

/**
 * Repository for survey responses.
 *
 * Standard CRUD plus response-specific helpers for stats,
 * eligibility windows, and the dashboard widget.
 *
 * Score-range and effective-status are derived from
 * timestamps and avg_score -- expandFilters() translates
 * them into WHERE clauses.
 */
final class SurveyResponseRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_survey_responses';
    protected ?string $modelClass = SurveyResponse::class;

    /**
     * Total dispatched responses for a survey.
     */
    /**
     * The response that produced a testimonial, if one did. The
     * back-pointer is written when a respondent takes the
     * thank-you page's invitation, so this is how the testimonial
     * side learns it is a second step rather than a first contact.
     */
    public function findByTestimonialId(int $testimonialId): ?SurveyResponse
    {
        if ($testimonialId <= 0) {
            return null;
        }

        $row = $this->findOneBy('testimonial_id', $testimonialId);

        return $row instanceof SurveyResponse ? $row : null;
    }

    public function countSent(int $surveyId): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->filter('survey_id', $surveyId)
                ->where('sent_at IS NOT NULL')
        );
    }

    /**
     * Completed responses for a survey.
     */
    public function countCompleted(int $surveyId): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->filter('survey_id', $surveyId)
                ->where('completed_at IS NOT NULL')
        );
    }
    
    /**
     * Total completed responses across all surveys.
     */
    public function countAllCompleted(): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->where('completed_at IS NOT NULL')
        );
    }

    /**
     * Average score across completed responses for a survey.
     */
    public function averageScore(?int $surveyId = null): ?float
    {
        $qb = $this->query()
            ->excludeDeleted()
            ->where('completed_at IS NOT NULL')
            ->where('avg_score IS NOT NULL');

        if ($surveyId) {
            $qb->filter('survey_id', $surveyId);
        }

        $value = $this->aggregate($qb, 'AVG', 'avg_score');

        return $value === null ? null : round((float) $value, 2);
    }
    
    public function globalAverageScore(): ?float
    {
        $value = $this->aggregate(
            $this->query()
                ->excludeDeleted()
                ->where('completed_at IS NOT NULL')
                ->where('avg_score IS NOT NULL'),
            'AVG',
            'avg_score'
        );
    
        return $value !== null ? round((float) $value, 1) : null;
    }

    /**
     * Most recent submission timestamp. Global when
     * surveyId is 0, per-survey otherwise.
     */
    public function lastCompletedAt(int $surveyId = 0): ?string
    {
        $query = $this->query()
            ->excludeDeleted()
            ->where('completed_at IS NOT NULL');

        if ($surveyId > 0) {
            $query->filter('survey_id', $surveyId);
        }

        $value = $this->aggregate($query, 'MAX', 'completed_at');
        return $value ?: null;
    }

    /**
     * Recent completed responses across all surveys.
     *
     * @return SurveyResponse[]
     */
    public function findRecentCompleted(int $limit = 3): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->where('completed_at IS NOT NULL')
                ->sortBy('completed_at', 'DESC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * Dispatch rows whose sent_at falls within the trailing
     * window. Denominator for dashboard response-rate.
     */
    public function countSentInWindow(int $days): int
    {
        $cutoff = self::windowCutoff($days);

        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->where('sent_at IS NOT NULL')
                ->wherePrepared('sent_at >= %s', $cutoff)
        );
    }

    /**
     * Dispatch rows sent within the window that were completed.
     * Numerator for dashboard response-rate.
     */
    public function countCompletedFromSentInWindow(int $days): int
    {
        $cutoff = self::windowCutoff($days);

        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->where('sent_at IS NOT NULL')
                ->where('completed_at IS NOT NULL')
                ->wherePrepared('sent_at >= %s', $cutoff)
        );
    }

    private static function windowCutoff(int $days): string
    {
        return gmdate(
            'Y-m-d H:i:s',
            strtotime('-' . max(1, $days) . ' days')
        );
    }

    /**
     * Count responses for client+source within cooldown window.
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
     * Count responses created this calendar month for a client.
     */
    public function countThisMonthForClient(int $clientId): int
    {
        if ($clientId <= 0) {
            return 0;
        }
        $startOfMonth = gmdate('Y-m-01 00:00:00');

        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->filter('client_id', $clientId)
                ->wherePrepared('created_at >= %s', $startOfMonth)
        );
    }

    // -- Pagination (synthetic status/score_range/source_type)

    public function findPaginated(
        FilterCollection $filters,
        SortCriteria $sort,
        int $perPage,
        int $page,
        string $viewMode = 'default'
    ): array {
        [$filters, $extraWhere] = $this->expandFilters($filters);
        $sort = $this->declaredSort($sort);

        $query = $this->query();
        $this->scopeForViewMode($query, $viewMode);

        $query->filters($filters)
              ->sort($sort)
              ->paginate($perPage, $page);

        foreach ($extraWhere as $clause) {
            $query->where($clause);
        }

        if ($filters->has('search')) {
            $orderedIds = $this->getSearchOrderedIds(
                $filters->getValue('search'), $sort
            );
            $query->withOrderedIds(empty($orderedIds) ? [-1] : $orderedIds);
        }

        return $this->execute($query);
    }

    public function countFiltered(
        FilterCollection $filters,
        string $viewMode = 'default'
    ): int {
        [$filters, $extraWhere] = $this->expandFilters($filters);

        $query = $this->query();
        $this->scopeForViewMode($query, $viewMode);

        $query->filters($filters);

        foreach ($extraWhere as $clause) {
            $query->where($clause);
        }

        if ($filters->has('search')) {
            $orderedIds = $this->getSearchOrderedIds(
                $filters->getValue('search'), null
            );
            $query->withOrderedIds(empty($orderedIds) ? [-1] : $orderedIds);
        }

        return $this->executeCount($query);
    }

    /**
     * Strip synthetic filters and return equivalent WHERE
     * clauses.
     *
     * @return array{0: FilterCollection, 1: string[]}
     */
    private function expandFilters(FilterCollection $filters): array
    {
        $extra = [];
        $copy  = clone $filters;

        if ($copy->has('status')) {
            $status = (string) $copy->getValue('status');
            $copy->remove('status');
            $expiry = (int) \TSSG\Works\Crm\Model\Survey::REQUEST_EXPIRY_DAYS;
            $cutoff = gmdate(
                'Y-m-d H:i:s',
                strtotime('-' . max(1, $expiry) . ' days')
            );

            switch ($status) {
                case 'completed':
                    $extra[] = 'completed_at IS NOT NULL';
                    break;
                case 'sent':
                    $extra[] = 'completed_at IS NULL';
                    $extra[] = 'sent_at IS NOT NULL';
                    $extra[] = $this->db->prepare('sent_at >= %s', $cutoff);
                    break;
                case 'expired':
                    $extra[] = 'completed_at IS NULL';
                    $extra[] = 'sent_at IS NOT NULL';
                    $extra[] = $this->db->prepare('sent_at < %s', $cutoff);
                    break;
            }
        }

        if ($copy->has('score_range')) {
            $range = (string) $copy->getValue('score_range');
            $copy->remove('score_range');

            switch ($range) {
                case 'high':
                    $extra[] = 'avg_score >= 70';
                    break;
                case 'medium':
                    $extra[] = 'avg_score >= 40 AND avg_score < 70';
                    break;
                case 'low':
                    $extra[] = 'avg_score < 40';
                    break;
            }
        }

        if ($copy->has('source_type')) {
            $key = (string) $copy->getValue('source_type');
            $fqn = SurveyResponse::resolveSourceTypeFqn($key);
            $copy->remove('source_type');
            if ($fqn) {
                $extra[] = $this->db->prepare('source_type = %s', $fqn);
            }
        }

        if ($copy->has('question_id')) {
            $qid = (int) $copy->getValue('question_id');
            $copy->remove('question_id');
            if ($qid > 0) {
                $answersTable = $this->db->prefix . 'tssg_crm_survey_answers';
                $extra[] = $this->db->prepare(
                    "EXISTS (SELECT 1 FROM %i sa
                             WHERE sa.response_id = %i.id
                               AND sa.question_id = %d)",
                    $answersTable,
                    $this->table,
                    $qid
                );
            }
        }

        return [$copy, $extra];
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        $surveys = SurveyTable::tableName();
        $clients = ClientTable::tableName();

        return new SearchConfig(
            columns: ['public_token'],
            joins: [
                new SearchJoin('LEFT JOIN %i s ON s.id = t.survey_id', $surveys, ['s.title']),
                new SearchJoin('LEFT JOIN %i c ON c.id = t.client_id', $clients, ['c.first_name', 'c.last_name']),
            ],
            expressions: ["CONCAT(c.first_name, ' ', c.last_name)"],
            dateFields: ['created_at', 'updated_at', 'sent_at', 'completed_at'],
        );
    }
}
