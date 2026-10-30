<?php
// src/Repository/SurveyAnswerRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\SurveyAnswer;
use TSSG\Works\Repository\AbstractRepository;

/**
 * Repository for survey answers.
 *
 * Queries by response (response view), by question
 * (cumulative analytics), and raw aggregation helpers
 * for stats panels.
 *
 * SurveyAnswer is write-once; no soft delete.
 */
final class SurveyAnswerRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_survey_answers';
    protected ?string $modelClass = SurveyAnswer::class;

    /**
     * All answers for a response, ordered by question
     * sort_order via a join so the view renders rows in
     * the order the client filled them.
     *
     * @return SurveyAnswer[]
     */
    public function findByResponse(int $responseId): array
    {
        $qTable = $this->db->prefix . 'tssg_crm_survey_questions';

        $rows = $this->db->get_results($this->db->prepare(
            "SELECT a.*
             FROM %i a
             LEFT JOIN %i q ON q.id = a.question_id
             WHERE a.response_id = %d
             ORDER BY COALESCE(q.sort_order, 0) ASC, a.id ASC",
            $this->table,
            $qTable,
            $responseId
        ), ARRAY_A) ?: [];

        return array_map(
            fn(array $r) => new SurveyAnswer($r),
            $rows
        );
    }

    /**
     * All answers for a question across every response.
     * Used for cumulative distribution histograms.
     *
     * @return SurveyAnswer[]
     */
    public function findByQuestion(int $questionId): array
    {
        return $this->execute(
            $this->query()
                ->filter('question_id', $questionId)
                ->sortBy('id', 'ASC')
        );
    }

    /**
     * Average answer_score for a question (excluding nulls).
     */
    public function averageScoreForQuestion(int $questionId): ?float
    {
        $value = $this->aggregate(
            $this->query()
                ->filter('question_id', $questionId)
                ->where('answer_score IS NOT NULL'),
            'AVG',
            'answer_score'
        );

        return $value === null ? null : round((float) $value, 2);
    }

    /**
     * Distribution of raw answer_value for a question.
     * Used for stacked-bar charts.
     *
     * @return array<string, int> raw value -> count
     */
    public function valueDistributionForQuestion(int $questionId): array
    {
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT answer_value, COUNT(*) AS n
             FROM %i
             WHERE question_id = %d
               AND answer_value IS NOT NULL
             GROUP BY answer_value",
            $this->table,
            $questionId
        ), ARRAY_A) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['answer_value']] = (int) $r['n'];
        }
        return $out;
    }
}
