<?php
// src/Repository/PresetLineItemRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\PresetLineItem;
use TSSG\Works\Crm\Repository\Traits\WritesLineTax;
use TSSG\Works\Repository\Traits\HasOrderedChildren;
use TSSG\Works\Repository\AbstractRepository;

/**
 * Repository for preset line items.
 * Ordered-child CRUD via HasOrderedChildren trait.
 */
final class PresetLineItemRepository extends AbstractRepository
{
    use HasOrderedChildren;
    use WritesLineTax;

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

    /**
     * How many lines each preset of a page holds and what they come
     * to, for the Library's Lines and Total cells, in one grouped
     * read; a preset with no line is absent.
     *
     * @param int[] $presetIds
     * @return array<int, array{lines: int, total: string}> preset id => its figures
     */
    public function figuresByPresets(array $presetIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $presetIds), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $rows         = $this->db->get_results(
            $this->db->prepare(
                "SELECT preset_id, COUNT(*) AS line_count, COALESCE(SUM(amount), 0) AS total
                 FROM %i
                 WHERE preset_id IN ({$placeholders}) AND deleted_at IS NULL
                 GROUP BY preset_id",
                $this->table,
                ...$ids
            ),
            ARRAY_A
        );

        $figures = [];
        foreach ($rows ?: [] as $row) {
            $figures[(int) $row['preset_id']] = [
                'lines' => (int) $row['line_count'],
                'total' => (string) $row['total'],
            ];
        }

        return $figures;
    }
}