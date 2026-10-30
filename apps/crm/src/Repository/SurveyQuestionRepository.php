<?php
// src/Repository/SurveyQuestionRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\SurveyQuestion;
use TSSG\Works\Repository\Traits\HasOrderedChildren;
use TSSG\Works\Repository\AbstractRepository;

/**
 * Repository for survey questions.
 *
 * Ordered-child CRUD via HasOrderedChildren trait.
 * Custom: including-deleted lookup for response view
 * rendering and active count for validation.
 */
final class SurveyQuestionRepository extends AbstractRepository
{
    use HasOrderedChildren;

    protected string $table = 'tssg_crm_survey_questions';
    protected ?string $modelClass = SurveyQuestion::class;

    protected function parentForeignKey(): string
    {
        return 'survey_id';
    }

    /** Domain alias for findByParent. */
    public function findBySurvey(int $surveyId): array
    {
        return $this->findByParent($surveyId);
    }

    /** Domain alias for countByParent. */
    public function countBySurvey(int $surveyId): int
    {
        return $this->countByParent($surveyId);
    }

    /**
     * All questions including soft-deleted, for historical
     * response rendering with "(removed question)" labels.
     *
     * @return SurveyQuestion[]
     */
    public function findBySurveyIncludingDeleted(int $surveyId): array
    {
        return $this->execute(
            $this->query()
                ->filter('survey_id', $surveyId)
                ->sortBy('sort_order', 'ASC')
        );
    }
}
