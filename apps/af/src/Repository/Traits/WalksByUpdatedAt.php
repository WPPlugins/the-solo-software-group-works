<?php
// src/Repository/Traits/WalksByUpdatedAt.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractModel;

/**
 * The rows the document walk reads (modules/expenses.md 5): every
 * row changed after a position, trashed and voided ones included
 * since each of those is a void to post, drafts left out since a
 * draft never posted, oldest change first. The position is
 * "<updated_at>|<id>" of the last row handed out and '' from the
 * start, the BillingSource shape, so the walk's cursor holds one
 * per document type; a page that comes back empty hands it back
 * unchanged. The id breaks a tie on updated_at, so two rows written
 * in one second are read once each.
 */
trait WalksByUpdatedAt
{
    /**
     * @return array{0: list<AbstractModel>, 1: string}
     */
    public function changedSince(string $position, int $limit): array
    {
        $at = '';
        $id = 0;
        if (str_contains($position, '|')) {
            [$at, $after] = explode('|', $position, 2);
            $id           = (int) $after;
        }

        $drafts = $this->schemaHasColumn('draft') ? ' AND draft = 0' : '';
        $limit  = max(1, $limit);

        if ($at === '') {
            $rows = $this->db->get_results(
                $this->db->prepare(
                    "SELECT * FROM %i WHERE 1 = 1{$drafts} ORDER BY updated_at ASC, id ASC LIMIT %d",
                    $this->table,
                    $limit
                ),
                ARRAY_A
            );
        } else {
            $rows = $this->db->get_results(
                $this->db->prepare(
                    "SELECT * FROM %i
                     WHERE (updated_at > %s OR (updated_at = %s AND id > %d)){$drafts}
                     ORDER BY updated_at ASC, id ASC
                     LIMIT %d",
                    $this->table,
                    $at,
                    $at,
                    $id,
                    $limit
                ),
                ARRAY_A
            );
        }

        $models = [];
        foreach ($rows ?: [] as $row) {
            $models[] = $this->hydrateRow($row);
        }

        $last = end($models);
        if ($last instanceof AbstractModel) {
            $position = (string) $last->updated_at . '|' . (int) $last->id;
        }

        return [$models, $position];
    }
}
