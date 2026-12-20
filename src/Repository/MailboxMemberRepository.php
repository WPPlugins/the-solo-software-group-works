<?php
// src/Repository/MailboxMemberRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\MailboxMember;

/**
 * Who is on which shared mailbox. One row to a mailbox and a person,
 * which the table's unique index also guarantees. No draft and no
 * trash: a person is on a mailbox or is not.
 *
 * Every page that draws mail asks whether its person is on a
 * mailbox, often of several rows in one request, so a person's
 * mailboxes are read once and kept for the request.
 */
final class MailboxMemberRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_mailbox_members';
    protected ?string $modelClass = MailboxMember::class;

    /** @var array<int, list<int>> user id => the ids of the mailboxes they are on */
    private static array $held = [];

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    public function isMember(int $mailboxId, int $userId): bool
    {
        return in_array($mailboxId, $this->mailboxIdsOf($userId), true);
    }

    /** @return list<int> the ids of the mailboxes a person is on */
    public function mailboxIdsOf(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        if (!isset(self::$held[$userId])) {
            $ids = $this->db->get_col($this->db->prepare(
                'SELECT mailbox_id FROM %i WHERE user_id = %d',
                $this->table,
                $userId
            ));

            self::$held[$userId] = array_map('intval', (array) $ids);
        }

        return self::$held[$userId];
    }

    /** @return list<int> the ids of the people on a mailbox, the first added first */
    public function userIdsOf(int $mailboxId): array
    {
        $ids = $this->db->get_col($this->db->prepare(
            'SELECT user_id FROM %i WHERE mailbox_id = %d ORDER BY id ASC',
            $this->table,
            $mailboxId
        ));

        return array_map('intval', (array) $ids);
    }

    /** Puts a person on a mailbox. True where they are on it afterwards, already there or not. */
    public function add(int $mailboxId, int $userId, int $addedBy): bool
    {
        if ($this->isMember($mailboxId, $userId)) {
            return true;
        }

        $added = $this->db->query($this->db->prepare(
            'INSERT IGNORE INTO %i (mailbox_id, user_id, added_by) VALUES (%d, %d, %d)',
            $this->table,
            $mailboxId,
            $userId,
            $addedBy
        ));

        unset(self::$held[$userId]);

        return $added !== false;
    }

    public function remove(int $mailboxId, int $userId): bool
    {
        $removed = $this->db->query($this->db->prepare(
            'DELETE FROM %i WHERE mailbox_id = %d AND user_id = %d',
            $this->table,
            $mailboxId,
            $userId
        ));

        unset(self::$held[$userId]);

        return $removed !== false;
    }

    /** Takes everyone off a mailbox: it became one person's work email. */
    public function removeMailbox(int $mailboxId): void
    {
        $this->db->query($this->db->prepare(
            'DELETE FROM %i WHERE mailbox_id = %d',
            $this->table,
            $mailboxId
        ));

        self::$held = [];
    }

    /** Takes a person off every mailbox: they hold no Works role any more. */
    public function removeUser(int $userId): void
    {
        $this->db->query($this->db->prepare(
            'DELETE FROM %i WHERE user_id = %d',
            $this->table,
            $userId
        ));

        unset(self::$held[$userId]);
    }
}
