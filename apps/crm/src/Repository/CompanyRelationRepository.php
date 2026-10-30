<?php
// src/Repository/CompanyRelationRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\CompanyRelation;
use TSSG\Works\Repository\AbstractRepository;

/**
 * Repository for company-to-company relation links.
 */
final class CompanyRelationRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_company_relations';
    protected ?string $modelClass = CompanyRelation::class;

    /**
     * All outgoing relations for a client.
     *
     * @return CompanyRelation[]
     */
    public function findByClientId(int $clientId): array
    {
        return $this->execute(
            $this->query()
                ->filter('client_id', $clientId)
                ->sortBy('created_at', 'ASC')
        );
    }

    /**
     * All incoming relations for a client.
     *
     * @return CompanyRelation[]
     */
    public function findByRelatedId(int $relatedClientId): array
    {
        return $this->execute(
            $this->query()
                ->filter('related_client_id', $relatedClientId)
                ->sortBy('created_at', 'ASC')
        );
    }

    /**
     * Check if a specific relation already exists.
     */
    public function relationExists(int $clientId, int $relatedClientId): bool
    {
        return $this->executeCount(
            $this->query()
                ->filter('client_id', $clientId)
                ->filter('related_client_id', $relatedClientId)
        ) > 0;
    }
}
