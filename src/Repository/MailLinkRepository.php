<?php
// src/Repository/MailLinkRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\MailItemTable;
use TSSG\Works\Database\Tables\MailThreadTable;
use TSSG\Works\Model\MailLink;

/**
 * Which records a conversation is filed on (MAIL.md, Part 11,
 * Filing), written by Mail\Filing alone. One row to a conversation
 * and a record, which the table's unique index also guarantees. No
 * draft and no trash: a conversation is filed on a record or is not.
 *
 * A conversation's filed mark and its emails' body_kept follow its
 * links (markFiled()), so a list and the trim of the cache read one
 * column each and never this table.
 */
final class MailLinkRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_mail_links';
    protected ?string $modelClass = MailLink::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- One conversation

    /**
     * Files a conversation on a record. True where it is filed there
     * afterwards, by this call or an earlier one: two requests that
     * file one pair at once both find it there, since the unique
     * index lets one row in.
     */
    public function link(int $threadId, string $model, int $modelId, string $how, string $now): bool
    {
        if ($this->has($threadId, $model, $modelId)) {
            return true;
        }

        $made = $this->db->insert(
            $this->table,
            ['thread_id' => $threadId, 'model' => $model, 'model_id' => $modelId, 'how' => $how, 'created_at' => $now],
            ['%d', '%s', '%d', '%s', '%s']
        );

        return $made !== false || $this->has($threadId, $model, $modelId);
    }

    public function unlink(int $threadId, string $model, int $modelId): bool
    {
        return $this->db->query($this->db->prepare(
            'DELETE FROM %i WHERE thread_id = %d AND model = %s AND model_id = %d',
            $this->table,
            $threadId,
            $model,
            $modelId
        )) !== false;
    }

    public function has(int $threadId, string $model, int $modelId): bool
    {
        return $this->db->get_var($this->db->prepare(
            'SELECT id FROM %i WHERE thread_id = %d AND model = %s AND model_id = %d LIMIT 1',
            $this->table,
            $threadId,
            $model,
            $modelId
        )) !== null;
    }

    /**
     * The records a conversation is filed on, the first filed first.
     *
     * @return list<array{model: string, id: int, how: string}>
     */
    public function of(int $threadId): array
    {
        $rows = $this->db->get_results($this->db->prepare(
            'SELECT model, model_id, how FROM %i WHERE thread_id = %d ORDER BY id ASC',
            $this->table,
            $threadId
        ), ARRAY_A);

        return array_map(
            static fn (array $row): array => ['model' => (string) $row['model'], 'id' => (int) $row['model_id'], 'how' => (string) $row['how']],
            (array) $rows
        );
    }

    // -- One record

    /**
     * The conversations filed on one record, the one with the newest
     * email first.
     *
     * @return list<int> thread ids
     */
    public function threadsOf(string $model, int $modelId, int $limit): array
    {
        $ids = $this->db->get_col($this->db->prepare(
            'SELECT l.thread_id FROM %i l INNER JOIN %i t ON t.id = l.thread_id WHERE l.model = %s AND l.model_id = %d ORDER BY t.last_item_at DESC, l.thread_id DESC LIMIT %d',
            $this->table,
            MailThreadTable::tableName(),
            $model,
            $modelId,
            max(1, $limit)
        ));

        return array_map('intval', (array) $ids);
    }

    /**
     * Moves one record's links to another: a person saved as a
     * client takes their conversations along. A conversation already
     * filed on the new record keeps that link, and each moved link
     * keeps how and when it was filed. The copy is written before
     * the old links are removed, so a move cut short between the two
     * leaves a conversation filed on both and is finished by running
     * it again.
     *
     * @return int how many conversations the old record had, all now on the new one
     */
    public function moveParty(string $fromModel, int $fromId, string $toModel, int $toId): int
    {
        $copied = $this->db->query($this->db->prepare(
            'INSERT INTO %i (thread_id, model, model_id, how, created_at) SELECT f.thread_id, %s, %d, f.how, f.created_at FROM %i f LEFT JOIN %i n ON n.thread_id = f.thread_id AND n.model = %s AND n.model_id = %d WHERE f.model = %s AND f.model_id = %d AND n.id IS NULL',
            $this->table,
            $toModel,
            $toId,
            $this->table,
            $this->table,
            $toModel,
            $toId,
            $fromModel,
            $fromId
        ));

        if ($copied === false) {
            return 0;
        }

        return (int) $this->db->query($this->db->prepare(
            'DELETE FROM %i WHERE model = %s AND model_id = %d',
            $this->table,
            $fromModel,
            $fromId
        ));
    }

    /**
     * Sets or clears a conversation's filed mark, and with it whether
     * its emails keep their words through a trim of the cache
     * (MAIL.md, Part 7, The store).
     */
    public function markFiled(int $threadId, bool $filed, string $now): bool
    {
        $thread = $this->db->query($this->db->prepare(
            'UPDATE %i SET filed = %d, updated_at = %s WHERE id = %d AND filed <> %d',
            MailThreadTable::tableName(),
            (int) $filed,
            $now,
            $threadId,
            (int) $filed
        ));

        $emails = $this->db->query($this->db->prepare(
            'UPDATE %i SET body_kept = %d, updated_at = %s WHERE thread_id = %d AND body_kept <> %d',
            MailItemTable::tableName(),
            (int) $filed,
            $now,
            $threadId,
            (int) $filed
        ));

        return $thread !== false && $emails !== false;
    }
}
