<?php
// src/Handlers/CompanyRelationHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\CompanyRelation;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Crm\Repository\CompanyRelationRepository;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Company relation operations: add, remove, and search.
 * Dispatches via action_type POST param.
 */
final class CompanyRelationHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_company_relation';
    }
    
    protected static function actions(): array
    {
        return ['tssg_company_relation' => 'route'];
    }

    public static function route(): array
    {
        $actionType = self::optionalKey('action_type');

        return match ($actionType) {
            'add'    => self::addRelation(),
            'remove' => self::removeRelation(),
            'search' => self::searchCompanies(),
            default  => throw new AjaxException('Invalid action type.'),
        };
    }

    private static function addRelation(): array
    {
        $clientId  = self::requireInt('client_id');
        $relatedId = self::requireInt('related_client_id');
        $type      = self::optionalKey('relation_type', 'other');

        if ($clientId === $relatedId) {
            throw new AjaxException('A company cannot relate to itself.');
        }

        $repo = new CompanyRelationRepository();

        if ($repo->relationExists($clientId, $relatedId)) {
            throw new AjaxException('This relationship already exists.');
        }

        $related = CommercialClient::find($relatedId);
        if (!$related) {
            throw new AjaxException('Related company not found.', 404);
        }

        $relation                    = new CompanyRelation();
        $relation->client_id         = $clientId;
        $relation->related_client_id = $relatedId;
        $relation->relation_type     = $type;

        $repo->create($relation);

        return [
            'relation_id'       => $relation->id,
            'relation_type'     => $type,
            'type_label'        => CompanyRelation::relationTypes()[$type] ?? 'Other',
            'related_client_id' => $relatedId,
            'related_title'     => $related->title ?? 'Unknown',
        ];
    }

    private static function removeRelation(): array
    {
        $relationId = self::requireInt('relation_id');

        $repo = new CompanyRelationRepository();
        $repo->hardDelete($relationId);

        return ['relation_id' => $relationId];
    }

    /**
     * Search commercial clients by company name or DBA.
     * Returns up to 10 matches, excluding the current client.
     */
    private static function searchCompanies(): array
    {
        $term      = self::optionalString('term');
        $excludeId = self::optionalInt('exclude_id');

        if (strlen($term) < 2) {
            return ['results' => []];
        }

        $repo    = CommercialClient::repo();
        $results = $repo ? $repo->searchCommercialCompanies($term, $excludeId) : [];

        return ['results' => $results];
    }
}
