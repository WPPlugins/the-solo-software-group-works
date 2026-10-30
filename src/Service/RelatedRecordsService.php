<?php
// src/Service/RelatedRecordsService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Model\AbstractModel;

/**
 * Builds the client sidebar "Related" panel: a client's most
 * recent records of each type the installed apps declare
 * (relatedRecordTypes(): the CRM's proposals, jobs and invoices),
 * capped per group.
 *
 * Each group shows up to LIMIT records (newest first, non-draft);
 * when the client has more, the group links out to that client's
 * records on the type's list page instead. Records are flattened to
 * plain rows so the blade carries no model calls. A type's model is
 * its shared-table entry point (Quote for every proposal subtype,
 * Project for every job subtype): its repository answers
 * findRecentByClient() and countByClient() across the subtypes and
 * hydrates each row to its true subclass, and the row's link is the
 * record's own adminEditUrl().
 */
final class RelatedRecordsService
{
    private const LIMIT = 4;

    /**
     * Ordered groups for a client's panel, one per declared type.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function groupsForClient(int $clientId, string $clientName = ''): array
    {
        $groups = [];

        foreach (self::types() as $type => $row) {
            $groups[] = self::group($type, $clientId, $clientName);
        }

        return $groups;
    }

    /**
     * A single group: up to LIMIT recent rows, the full count, and
     * a list-page link when the count exceeds what is shown.
     *
     * @return array{
     *     key: string, label: string, total: int,
     *     rows: array<int, array<string, string>>, viewAllUrl: string
     * }
     */
    public static function group(string $type, int $clientId, string $clientName): array
    {
        $total  = self::countFor($type, $clientId);
        $models = ($clientId > 0 && $total > 0)
            ? self::recentFor($type, $clientId, self::LIMIT)
            : [];

        return [
            'key'        => $type,
            'label'      => self::labelFor($type),
            'total'      => $total,
            'rows'       => array_map([self::class, 'rowFor'], $models),
            'viewAllUrl' => $total > self::LIMIT ? self::viewAllUrl($type, $clientName) : '',
        ];
    }

    /**
     * The declared types, built once: type => label, model, listSlug.
     * A type whose model the build does not carry is left out.
     *
     * @return array<string, array{label: string, model: string, listSlug: string}>
     */
    private static function types(): array
    {
        static $types = null;

        if ($types !== null) {
            return $types;
        }

        $types = [];

        foreach (Apps::merged('relatedRecordTypes') as $type => $row) {
            if (class_exists($row['model'])) {
                $types[$type] = $row;
            }
        }

        return $types;
    }

    private static function labelFor(string $type): string
    {
        return self::types()[$type]['label'] ?? ucfirst($type);
    }

    /**
     * @return AbstractModel[]
     */
    private static function recentFor(string $type, int $clientId, int $limit): array
    {
        $model = self::types()[$type]['model'] ?? '';

        return $model !== '' ? ($model::repo()?->findRecentByClient($clientId, $limit) ?? []) : [];
    }

    private static function countFor(string $type, int $clientId): int
    {
        $model = self::types()[$type]['model'] ?? '';

        if ($clientId <= 0 || $model === '') {
            return 0;
        }

        return $model::repo()?->countByClient($clientId) ?? 0;
    }

    /**
     * Flatten a record to the row shape the panel renders.
     *
     * @return array{ref: string, url: string, statusLabel: string, statusSlug: string, meta: string, amount: string}
     */
    private static function rowFor(AbstractModel $model): array
    {
        return [
            'ref'         => (string) ($model->reference_number ?? ''),
            'url'         => method_exists($model, 'adminEditUrl') ? (string) $model->adminEditUrl() : '',
            'statusLabel' => $model->statusLabel(),
            'statusSlug'  => (string) ($model->status ?? ''),
            'meta'        => $model->modelLabel(),
            'amount'      => method_exists($model, 'formattedTotal')
                ? $model->formattedTotal()
                : '',
        ];
    }

    /**
     * The type's list page scoped to a client by name. Seeds both
     * the list filter (search) and the search box (s), which the
     * list reads from separate params, so the page opens filtered
     * with the name shown and clearable. Falls back to the unscoped
     * list when the client has no title.
     */
    private static function viewAllUrl(string $type, string $clientName): string
    {
        $slug = self::types()[$type]['listSlug'] ?? '';

        if ($slug === '') {
            return '';
        }

        $base = admin_url('admin.php?page=' . $slug);

        if ($clientName === '') {
            return $base;
        }

        $term = rawurlencode($clientName);

        return $base . '&search=' . $term . '&s=' . $term;
    }
}
