<?php
// src/Repository/PresetLineItemRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\PresetLineItem;
use TSSG\Works\Repository\Traits\HasOrderedChildren;
use TSSG\Works\Repository\AbstractRepository;

/**
 * Repository for preset line items.
 * Ordered-child CRUD via HasOrderedChildren trait.
 */
final class PresetLineItemRepository extends AbstractRepository
{
    use HasOrderedChildren;

    protected string $table = 'tssg_crm_preset_line_items';
    protected ?string $modelClass = PresetLineItem::class;

    protected function parentForeignKey(): string
    {
        return 'preset_id';
    }

    /** Domain alias for findByParent. */
    public function findByPreset(int $presetId): array
    {
        return $this->findByParent($presetId);
    }

    /** Domain alias for deleteByParent. */
    public function deleteByPreset(int $presetId): int
    {
        return $this->deleteByParent($presetId);
    }
}