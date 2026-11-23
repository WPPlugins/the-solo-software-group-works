<?php
// src/Repository/FileRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\File;

/**
 * Repository for file attachments.
 *
 * Polymorphic via attachable_type/attachable_id columns.
 */
class FileRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_files';
    protected ?string $modelClass = File::class;

    /**
     * All non-deleted files for a specific model.
     *
     * @return File[]
     */
    public function findForModel(string $modelClass, int $modelId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('attachable_type', $modelClass)
                ->filter('attachable_id', $modelId)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * The same files in the order they were uploaded, first first:
     * the order a photo email tells the visit in, the before shot
     * ahead of the after. By id, since a batch uploaded together can
     * share its created_at second.
     *
     * @return File[]
     */
    public function findForModelInUploadOrder(string $modelClass, int $modelId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('attachable_type', $modelClass)
                ->filter('attachable_id', $modelId)
                ->sortBy('id', 'ASC')
        );
    }

    /**
     * Resolve a file by its per-file streaming token.
     */
    public function findByAccessToken(string $token): ?File
    {
        $token = trim($token);

        if ($token === '') {
            return null;
        }

        return $this->findOneBy('access_token', $token);
    }

    /**
     * Whether another files row names the same WordPress attachment,
     * in the trash or out of it, since a trashed row can come back.
     * What File asks before it destroys an attachment.
     */
    public function sharesAttachment(int $attachmentId, int $exceptId): bool
    {
        if ($attachmentId <= 0) {
            return false;
        }

        $count = (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE attachment_id = %d AND id <> %d',
            $this->table,
            $attachmentId,
            $exceptId
        ));

        return $count > 0;
    }

    /**
     * Count files grouped by owner ID for a given type.
     * Returns [owner_id => count] for batch display.
     * GROUP BY requires raw SQL.
     *
     * @param int[] $ownerIds
     * @return array<int, int>
     */
    public function countByOwners(string $ownerType, array $ownerIds): array
    {
        if (empty($ownerIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ownerIds), '%d'));
        $params = array_merge([$this->table, $ownerType], $ownerIds);

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT attachable_id, COUNT(*) AS file_count
                 FROM %i
                 WHERE attachable_type = %s
                   AND attachable_id IN ($placeholders)
                   AND deleted_at IS NULL
                 GROUP BY attachable_id",
                ...$params
            ),
            ARRAY_A
        );

        $counts = [];
        foreach ($rows ?: [] as $row) {
            $counts[(int) $row['attachable_id']] = (int) $row['file_count'];
        }

        return $counts;
    }
}
