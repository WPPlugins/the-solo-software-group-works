<?php
// src/Model/CompanyRelation.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\CompanyRelationRepository;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;

/**
 * Typed link between two commercial clients.
 *
 * Examples: parent/subsidiary, GC/subcontractor, vendor.
 * Junction table with UNIQUE on (client_id, related_client_id).
 */
final class CompanyRelation extends AbstractModel
{
    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    public static function relationTypes(): array
    {
        return [
            'parent'        => 'Parent Company',
            'subsidiary'    => 'Subsidiary',
            'subcontractor' => 'Subcontractor',
            'sister'        => 'Sister Company',
            'partner'       => 'Partner',
            'vendor'        => 'Vendor',
            'other'         => 'Other',
        ];
    }

    public function typeLabel(): string
    {
        return self::relationTypes()[$this->relation_type]
            ?? 'Other';
    }

    // -- Validator (enum with fallback sanitizer)

    protected function validateRelationType(mixed $value): true|ValidationError
    {
        if (!array_key_exists($value, self::relationTypes())) {
            return ValidationError::validation(
                field: 'relation_type',
                message: 'Please select a valid relation type.',
            );
        }

        return true;
    }

    protected function sanitizeRelationType(mixed $value): string
    {
        $v = trim((string) ($value ?? ''));
        return array_key_exists($v, self::relationTypes())
            ? $v
            : 'other';
    }

    protected static function repositoryClass(): string
    {
        return CompanyRelationRepository::class;
    }
}
