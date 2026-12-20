<?php
// src/Repository/MailItemRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\MailThreadTable;
use TSSG\Works\Model\MailItem;

/**
 * The emails Works holds a row for. A row is known by its place, the
 * mailbox, the folder and the number the server gave it there, which
 * the table's unique index guarantees is one row. No draft and no
 * trash: an email the server no longer has is marked gone, and a row
 * goes when its mailbox does.
 *
 * The statements that change many rows at once are written here: a
 * visit marks what left a folder, and takes the place from every row
 * of a folder its server renumbered.
 *
 * So are the steps of an email written in Works (Mail\Outbox). Each
 * moves a row from one state to the next in one statement that names
 * the state it leaves, so two requests that reach for the same email
 * cannot both have it, and each writes its own columns and no other,
 * so a visit that meets the email's copy in the mailbox at the same
 * moment undoes nothing.
 */
final class MailItemRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_mail_items';
    protected ?string $modelClass = MailItem::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Finding an email by what it says of itself

    /**
     * A mailbox's emails that carry one of these Message-IDs, the
     * newest first.
     *
     * @param list<string> $internetIds
     * @return MailItem[]
     */
    public function findByInternetIds(int $mailboxId, array $internetIds): array
    {
        $ids = self::distinct($internetIds);

        if ($ids === []) {
            return [];
        }

        return $this->execute(
            $this->query()
                ->filter('mailbox_id', $mailboxId)
                ->wherePrepared('internet_id IN (' . self::marks($ids, '%s') . ')', ...$ids)
                ->sortBy('id', 'DESC')
        );
    }

    /**
     * A mailbox's emails that answer one of these Message-IDs, the
     * newest first.
     *
     * @param list<string> $internetIds
     * @return MailItem[]
     */
    public function findAnswering(int $mailboxId, array $internetIds): array
    {
        $ids = self::distinct($internetIds);

        if ($ids === []) {
            return [];
        }

        return $this->execute(
            $this->query()
                ->filter('mailbox_id', $mailboxId)
                ->wherePrepared('in_reply_to IN (' . self::marks($ids, '%s') . ')', ...$ids)
                ->sortBy('id', 'DESC')
        );
    }

    /**
     * The emails that carry a Message-ID, in whichever mailbox, the
     * newest first: an answer may be written as another mailbox than
     * the one the email it answers came to. Bound as it is written,
     * as findDisplaced() binds one.
     *
     * @return MailItem[]
     */
    public function ofInternetId(string $internetId, int $limit = 5): array
    {
        if ($internetId === '') {
            return [];
        }

        return $this->execute(
            $this->query()
                ->wherePrepared('internet_id = %s', $internetId)
                ->sortBy('id', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * An email of the mailbox that is not where its row says, gone or
     * its place unknown, by its Message-ID: the row an email met
     * again in another place takes up. The id is bound as it is
     * written: a filter would clean its angle brackets away as a tag.
     */
    public function findDisplaced(int $mailboxId, string $internetId): ?MailItem
    {
        if ($internetId === '') {
            return null;
        }

        $rows = $this->execute(
            $this->query()
                ->filter('mailbox_id', $mailboxId)
                ->wherePrepared('internet_id = %s', $internetId)
                ->wherePrepared('(uid IS NULL OR state = %s)', MailItem::STATE_GONE)
                ->sortBy('id', 'DESC')
                ->limit(1)
        );

        return ($rows[0] ?? null) instanceof MailItem ? $rows[0] : null;
    }

    /**
     * The newest emails of a conversation.
     *
     * @return MailItem[]
     */
    public function ofThread(int $threadId, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->filter('thread_id', $threadId)
                ->sortBy('received_at', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit($limit)
        );
    }

    // -- A folder's rows, by the server's numbers

    /**
     * Which of these numbers the folder has a row for, gone or not.
     *
     * @param list<int> $uids
     * @return list<int>
     */
    public function heldUids(int $folderId, array $uids): array
    {
        $uids = self::distinct($uids);

        if ($uids === []) {
            return [];
        }

        $held = $this->db->get_col($this->db->prepare(
            'SELECT uid FROM %i WHERE folder_id = %d AND uid IN (' . self::marks($uids, '%d') . ')',
            $this->table,
            $folderId,
            ...$uids
        ));

        return array_map('intval', (array) $held);
    }

    /**
     * What Works holds for these emails of a folder, where they are
     * where their rows say: each row's id and its two flags, by the
     * server's number.
     *
     * @param list<int> $uids
     * @return array<int, array{id: int, seen: bool, answered: bool}>
     */
    public function placedAmong(int $folderId, array $uids): array
    {
        $uids = self::distinct($uids);

        if ($uids === []) {
            return [];
        }

        $rows = $this->db->get_results($this->db->prepare(
            'SELECT id, uid, seen, answered FROM %i
             WHERE folder_id = %d AND state <> %s AND uid IN (' . self::marks($uids, '%d') . ')',
            $this->table,
            $folderId,
            MailItem::STATE_GONE,
            ...$uids
        ), ARRAY_A);

        $placed = [];
        foreach ((array) $rows as $row) {
            $placed[(int) $row['uid']] = [
                'id'       => (int) $row['id'],
                'seen'     => (bool) $row['seen'],
                'answered' => (bool) $row['answered'],
            ];
        }

        return $placed;
    }

    /**
     * Mark gone the emails of a folder, from one number on, that the
     * server no longer lists: every row but those of the numbers it
     * does. One statement however many left, since a folder emptied
     * in another app leaves thousands at once.
     *
     * @param list<int> $listed the numbers the server has from $fromUid on
     */
    public function markGoneFrom(int $folderId, int $fromUid, array $listed, string $now): int
    {
        $listed = self::distinct($listed);

        if ($listed === []) {
            return (int) $this->db->query($this->db->prepare(
                'UPDATE %i SET state = %s, updated_at = %s
                 WHERE folder_id = %d AND uid >= %d AND state <> %s',
                $this->table,
                MailItem::STATE_GONE,
                $now,
                $folderId,
                $fromUid,
                MailItem::STATE_GONE
            ));
        }

        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET state = %s, updated_at = %s
             WHERE folder_id = %d AND uid >= %d AND state <> %s
               AND uid NOT IN (' . self::marks($listed, '%d') . ')',
            $this->table,
            MailItem::STATE_GONE,
            $now,
            $folderId,
            $fromUid,
            MailItem::STATE_GONE,
            ...$listed
        ));
    }

    /**
     * Write the two flags another mail app changed, the same pair on
     * every row named.
     *
     * @param list<int> $ids
     */
    public function keepFlags(array $ids, bool $seen, bool $answered, string $now): int
    {
        $ids = self::distinct($ids);

        if ($ids === []) {
            return 0;
        }

        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET seen = %d, answered = %d, updated_at = %s
             WHERE id IN (' . self::marks($ids, '%d') . ')',
            $this->table,
            (int) $seen,
            (int) $answered,
            $now,
            ...$ids
        ));
    }

    /**
     * Take the place from every row of a folder its server has
     * renumbered, or no longer has. The numbers are given out afresh,
     * so a row that kept its old one would stand in the way of the
     * email that is given it next.
     */
    public function losePlace(int $folderId, string $now): int
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET uid = NULL, updated_at = %s WHERE folder_id = %d AND uid IS NOT NULL',
            $this->table,
            $now,
            $folderId
        ));
    }

    /**
     * Mark gone the rows of a folder whose place is still unknown.
     * Called once a visit has read the folder to its end: an email it
     * did not meet again is not there.
     */
    public function markUnplacedGone(int $folderId, string $now): int
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET state = %s, updated_at = %s
             WHERE folder_id = %d AND uid IS NULL AND state <> %s',
            $this->table,
            MailItem::STATE_GONE,
            $now,
            $folderId,
            MailItem::STATE_GONE
        ));
    }

    // -- An email written here

    /**
     * A person's emails that have not left, in these mailboxes: the
     * drafts, the ones waiting for their time, one being sent and
     * the ones that failed. The one touched last comes first.
     *
     * @param list<int> $mailboxIds
     * @return MailItem[]
     */
    public function unsentOf(int $userId, array $mailboxIds, int $limit): array
    {
        $mailboxIds = self::distinct(array_map('intval', $mailboxIds));

        if ($mailboxIds === []) {
            return [];
        }

        $states = [MailItem::STATE_DRAFT, MailItem::STATE_OUTGOING, MailItem::STATE_SENDING, MailItem::STATE_FAILED];

        return $this->execute(
            $this->query()
                ->filter('sender_user_id', $userId)
                ->wherePrepared('mailbox_id IN (' . self::marks($mailboxIds, '%d') . ')', ...$mailboxIds)
                ->wherePrepared('state IN (' . self::marks($states, '%s') . ')', ...$states)
                ->sortBy('updated_at', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * The draft a person is writing in answer to an email, the newest
     * where there are two. It is known by the Message-ID it answers,
     * bound as it is written, as findDisplaced() binds one. An email
     * with no Message-ID Works kept is known by its row.
     */
    public function replyDraft(int $userId, MailItem $answered): ?MailItem
    {
        $query = $this->query()
            ->filter('sender_user_id', $userId)
            ->filter('state', MailItem::STATE_DRAFT)
            ->sortBy('id', 'DESC')
            ->limit(1);

        $internetId = (string) ($answered->internet_id ?? '');

        if ($internetId !== '') {
            $query->wherePrepared('in_reply_to = %s', $internetId);
        } else {
            $query->wherePrepared('quoted_item_id = %d AND in_reply_to IS NULL', (int) $answered->id);
        }

        $rows = $this->execute($query);

        return ($rows[0] ?? null) instanceof MailItem ? $rows[0] : null;
    }

    /**
     * The draft a person started from a record and has not sent, the
     * newest where there are two: what Send Email on that record opens
     * again (MAIL.md, Part 11, A draft waits on the record it was
     * started from).
     */
    public function recordDraft(int $userId, string $model, int $modelId): ?MailItem
    {
        if ($userId <= 0 || $model === '' || $modelId <= 0) {
            return null;
        }

        $rows = $this->execute(
            $this->query()
                ->filter('sender_user_id', $userId)
                ->filter('state', MailItem::STATE_DRAFT)
                ->wherePrepared('subject_model = %s AND subject_id = %d', $model, $modelId)
                ->sortBy('id', 'DESC')
                ->limit(1)
        );

        return ($rows[0] ?? null) instanceof MailItem ? $rows[0] : null;
    }

    /**
     * Hands a draft over to be sent: it waits until $sendAfter, under
     * the Message-ID it will leave by. $separately is whether it goes
     * as copies (Mail\Copies::apart()), so a draft whose switch was on
     * with one person in To leaves as one email, paced as one. True
     * where this call did it.
     */
    public function queue(int $id, string $sendAfter, string $internetId, bool $separately, string $now): bool
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i
             SET state = %s, send_after = %s, internet_id = %s, separately = %d, attempts = 0, leased_at = NULL, error_message = NULL, updated_at = %s
             WHERE id = %d AND state = %s',
            $this->table,
            MailItem::STATE_OUTGOING,
            $sendAfter,
            $internetId,
            $separately ? 1 : 0,
            $now,
            $id,
            MailItem::STATE_DRAFT
        )) === 1;
    }

    /**
     * Takes an email back to a draft: one still waiting for its
     * time, or one that failed and is to be put right. True where
     * this call did it, so an Undo that came too late says so. What
     * the server said of a failed one stays on the draft.
     */
    public function backToDraft(int $id, string $now): bool
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET state = %s, send_after = NULL, leased_at = NULL, updated_at = %s
             WHERE id = %d AND state IN (%s, %s)',
            $this->table,
            MailItem::STATE_DRAFT,
            $now,
            $id,
            MailItem::STATE_OUTGOING,
            MailItem::STATE_FAILED
        )) === 1;
    }

    /**
     * The lease: takes a waiting email whose time has come for the
     * one caller that will send it, and counts the try. True where
     * this caller has it. One statement, so two requests that both
     * found the email due cannot both send it.
     */
    public function lease(int $id, string $now): bool
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET state = %s, leased_at = %s, attempts = attempts + 1, updated_at = %s
             WHERE id = %d AND state = %s AND send_after <= %s',
            $this->table,
            MailItem::STATE_SENDING,
            $now,
            $now,
            $id,
            MailItem::STATE_OUTGOING,
            $now
        )) === 1;
    }

    /**
     * An email sent separately keeps the first person in its To once
     * its copies are made (Mail\Copies::split()), and the record it
     * was written from only where that person is the record's own
     * ('' and 0 leave it about nothing). Only while the caller holds
     * the lease, so a row nobody is sending is never narrowed. True
     * where this call did it.
     */
    public function keepFirst(int $id, string $toJson, string $model, int $modelId, string $now): bool
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i
             SET to_json = %s, subject_model = NULLIF(%s, %s), subject_id = NULLIF(%d, 0), updated_at = %s
             WHERE id = %d AND state = %s',
            $this->table,
            $toJson,
            $model,
            '',
            $modelId,
            $now,
            $id,
            MailItem::STATE_SENDING
        )) === 1;
    }

    /**
     * The server took the email. A visit may have met the copy in
     * the mailbox first and called the row sent already, which is
     * no reason to leave the moment it left unwritten.
     */
    public function markSent(int $id, string $now): bool
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i
             SET state = %s, sent_at = %s, received_at = %s, send_after = NULL, leased_at = NULL, error_message = NULL, updated_at = %s
             WHERE id = %d AND state IN (%s, %s)',
            $this->table,
            MailItem::STATE_SENT,
            $now,
            $now,
            $now,
            $id,
            MailItem::STATE_SENDING,
            MailItem::STATE_SENT
        )) === 1;
    }

    /** A try did not go, and the email waits for its next one, with what the server said. */
    public function waitUntil(int $id, string $sendAfter, string $words, string $now): bool
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET state = %s, send_after = %s, leased_at = NULL, error_message = %s, updated_at = %s
             WHERE id = %d AND state = %s',
            $this->table,
            MailItem::STATE_OUTGOING,
            $sendAfter,
            $words,
            $now,
            $id,
            MailItem::STATE_SENDING
        )) === 1;
    }

    /** The email will not go as it stands: it failed, with what the server said. */
    public function markFailed(int $id, string $words, string $now): bool
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET state = %s, send_after = NULL, leased_at = NULL, error_message = %s, updated_at = %s
             WHERE id = %d AND state = %s',
            $this->table,
            MailItem::STATE_FAILED,
            $words,
            $now,
            $id,
            MailItem::STATE_SENDING
        )) === 1;
    }

    /** Moves a waiting email's time, with no try spent: its mailbox has no room this hour. */
    public function putOff(int $id, string $sendAfter, string $now): bool
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET send_after = %s, updated_at = %s WHERE id = %d AND state = %s',
            $this->table,
            $sendAfter,
            $now,
            $id,
            MailItem::STATE_OUTGOING
        )) === 1;
    }

    /** A failed email is given its tries again, from now. True where this call did it. */
    public function tryAgain(int $id, string $now): bool
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET state = %s, send_after = %s, attempts = 0, leased_at = NULL, error_message = NULL, updated_at = %s
             WHERE id = %d AND state = %s',
            $this->table,
            MailItem::STATE_OUTGOING,
            $now,
            $now,
            $id,
            MailItem::STATE_FAILED
        )) === 1;
    }

    /**
     * The emails whose time has come, the longest waiting first, and
     * single emails before the copies of an email sent separately, as
     * the message queue walks single emails before a list's.
     *
     * @return list<int>
     */
    public function dueIds(string $now, int $limit): array
    {
        $ids = $this->db->get_col($this->db->prepare(
            'SELECT id FROM %i WHERE state = %s AND send_after <= %s ORDER BY separately ASC, send_after ASC, id ASC LIMIT %d',
            $this->table,
            MailItem::STATE_OUTGOING,
            $now,
            $limit
        ));

        return array_map('intval', (array) $ids);
    }

    /**
     * The emails a request took and never finished with, that have
     * had their tries: Mail\Outbox fails each, with its rows in the
     * Messages log.
     *
     * @return list<int>
     */
    public function staleSpentIds(string $before, int $mostTries): array
    {
        $ids = $this->db->get_col($this->db->prepare(
            'SELECT id FROM %i WHERE state = %s AND leased_at < %s AND attempts >= %d ORDER BY id ASC',
            $this->table,
            MailItem::STATE_SENDING,
            $before,
            $mostTries
        ));

        return array_map('intval', (array) $ids);
    }

    /**
     * Frees the emails a request took and never finished with, to
     * wait for their next try: it was cut short while it held them.
     * One that has had its tries is left for the caller to fail
     * (staleSpentIds()). The server may have taken an email whose
     * request died before it could say so, and that one leaves
     * twice, under the one Message-ID. $before is set well past any
     * real send to keep that rare.
     *
     * @return int how many were freed
     */
    public function freeStale(string $before, int $mostTries, string $words, string $now): int
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET state = %s, send_after = %s, leased_at = NULL, error_message = %s, updated_at = %s
             WHERE state = %s AND leased_at < %s AND attempts < %d',
            $this->table,
            MailItem::STATE_OUTGOING,
            $now,
            $words,
            $now,
            MailItem::STATE_SENDING,
            $before,
            $mostTries
        ));
    }

    /**
     * Gives a sent email its place, where the server said which
     * number it gave the copy in the Sent folder. Left alone where a
     * visit placed the row first, or keeps that number on a row of
     * its own.
     */
    public function place(int $id, int $folderId, int $uid, string $now): bool
    {
        if ($uid <= 0 || $this->heldUids($folderId, [$uid]) !== []) {
            return false;
        }

        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET folder_id = %d, uid = %d, updated_at = %s WHERE id = %d AND uid IS NULL',
            $this->table,
            $folderId,
            $uid,
            $now,
            $id
        )) === 1;
    }

    /** Names the conversation of an email that had none. */
    public function joinThread(int $id, int $threadId, string $now): bool
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET thread_id = %d, updated_at = %s WHERE id = %d AND thread_id IS NULL',
            $this->table,
            $threadId,
            $now,
            $id
        )) === 1;
    }

    /** An email has been answered from here. The other flag is left as it stands. */
    public function markAnswered(int $id, string $now): bool
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET answered = 1, updated_at = %s WHERE id = %d AND answered = 0',
            $this->table,
            $now,
            $id
        )) === 1;
    }

    /**
     * What a list shows of an email that has left: the start of its
     * words, its files by name, and who the server would not take it
     * for, where that was anyone. Empty values are written as none.
     */
    public function describe(int $id, string $snippet, ?string $attachmentsJson, ?string $notTaken, string $now): bool
    {
        return $this->db->update($this->table, [
            'snippet'          => $snippet !== '' ? $snippet : null,
            'attachments_json' => $attachmentsJson,
            'error_message'    => $notTaken,
            'updated_at'       => $now,
        ], ['id' => $id]) !== false;
    }

    // -- The timeline

    /**
     * The emails said in these conversations, the newest first, to a
     * bound: what arrived and what was sent, never one still being
     * written, one that failed or one the server no longer holds
     * (Mail\Correspondence).
     *
     * @param list<int> $threadIds
     * @return MailItem[]
     */
    public function saidIn(array $threadIds, int $limit): array
    {
        $threadIds = self::distinct(array_map('intval', $threadIds));

        if ($threadIds === []) {
            return [];
        }

        return $this->execute(
            $this->query()
                ->wherePrepared('thread_id IN (' . self::marks($threadIds, '%d') . ')', ...$threadIds)
                ->wherePrepared('state IN (%s, %s)', MailItem::STATE_RECEIVED, MailItem::STATE_SENT)
                ->sortBy('received_at', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * The emails written here that left, about a record or among these
     * ids, the newest first, to a bound: what the free edition, which
     * has no conversations, draws on a record's timeline.
     *
     * @param list<int> $ids
     * @return MailItem[]
     */
    public function sentAbout(string $model, int $modelId, array $ids, int $limit): array
    {
        $ids   = self::distinct(array_map('intval', $ids));
        $parts = ['(subject_model = %s AND subject_id = %d)'];
        $args  = [$model, $modelId];

        if ($ids !== []) {
            $parts[] = 'id IN (' . self::marks($ids, '%d') . ')';
            array_push($args, ...$ids);
        }

        return $this->execute(
            $this->query()
                ->wherePrepared('(' . implode(' OR ', $parts) . ')', ...$args)
                ->filter('direction', MailItem::DIRECTION_OUT)
                ->filter('state', MailItem::STATE_SENT)
                ->sortBy('received_at', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * How many emails each of these conversations holds, as its row on
     * a record's Conversation panel counts them: what arrived and what
     * was sent, never one still being written, one that failed or one
     * the server no longer holds. A conversation with none is left out.
     *
     * @param list<int> $threadIds
     * @return array<int, int> by thread id
     */
    public function countsIn(array $threadIds): array
    {
        $threadIds = self::distinct(array_map('intval', $threadIds));

        if ($threadIds === []) {
            return [];
        }

        $rows = (array) $this->db->get_results($this->db->prepare(
            'SELECT thread_id, COUNT(*) AS emails FROM %i WHERE thread_id IN (' . self::marks($threadIds, '%d') . ') AND state IN (%s, %s) GROUP BY thread_id',
            $this->table,
            ...[...$threadIds, MailItem::STATE_RECEIVED, MailItem::STATE_SENT]
        ), ARRAY_A);

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row['thread_id']] = (int) $row['emails'];
        }

        return $counts;
    }

    /**
     * Which of these Message-IDs are emails of a conversation in one of
     * these mailboxes, lower case: an automatic send the sync met again
     * in a Sent folder, which a record's Conversation panel lists as
     * its conversation and not a second time as a send.
     *
     * @param list<string> $internetIds
     * @param list<int>    $mailboxIds
     * @return array<string, true>
     */
    public function threadedAmong(array $internetIds, array $mailboxIds): array
    {
        $internetIds = self::distinct(array_map('strval', $internetIds));
        $mailboxIds  = self::distinct(array_map('intval', $mailboxIds));

        if ($internetIds === [] || $mailboxIds === []) {
            return [];
        }

        $found = (array) $this->db->get_col($this->db->prepare(
            'SELECT DISTINCT internet_id FROM %i WHERE internet_id IN (' . self::marks($internetIds, '%s') . ') AND mailbox_id IN (' . self::marks($mailboxIds, '%d') . ') AND thread_id IS NOT NULL AND state IN (%s, %s)',
            $this->table,
            ...[...$internetIds, ...$mailboxIds, MailItem::STATE_RECEIVED, MailItem::STATE_SENT]
        ));

        $threaded = [];

        foreach ($found as $internetId) {
            $threaded[strtolower((string) $internetId)] = true;
        }

        return $threaded;
    }

    // -- A person's mail, for a privacy request

    /**
     * The emails an address wrote or was sent, the newest first, to a
     * bound: what arrived and what was sent (Privacy\Sources\MailRecords).
     * The address is matched as the lists hold it, quoted whole.
     *
     * @return MailItem[]
     */
    public function ofAddress(string $address, int $limit): array
    {
        $address = strtolower(trim($address));

        if ($address === '') {
            return [];
        }

        $quoted = '%' . $this->db->esc_like('"' . $address . '"') . '%';

        return $this->execute(
            $this->query()
                ->wherePrepared('(LOWER(from_address) = %s OR LOWER(to_json) LIKE %s OR LOWER(cc_json) LIKE %s OR LOWER(bcc_json) LIKE %s)', $address, $quoted, $quoted, $quoted)
                ->wherePrepared('state IN (%s, %s)', MailItem::STATE_RECEIVED, MailItem::STATE_SENT)
                ->sortBy('received_at', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * Removes these conversations and their emails from Works, each
     * that is filed on no record and has no email still being written
     * or sent. The mailbox on its server is not touched.
     *
     * @param list<int> $threadIds
     * @return array{threads: int, emails: int} what was removed
     */
    public function forgetUnfiled(array $threadIds): array
    {
        $threadIds = self::distinct(array_map('intval', $threadIds));

        if ($threadIds === []) {
            return ['threads' => 0, 'emails' => 0];
        }

        $gone = array_map('intval', (array) $this->db->get_col($this->db->prepare(
            'SELECT t.id FROM %i t WHERE t.id IN (' . self::marks($threadIds, '%d') . ') AND t.filed = 0
             AND NOT EXISTS (SELECT 1 FROM %i i WHERE i.thread_id = t.id AND i.state IN (%s, %s, %s, %s))',
            MailThreadTable::tableName(),
            ...array_merge($threadIds, [$this->table, MailItem::STATE_DRAFT, MailItem::STATE_OUTGOING, MailItem::STATE_SENDING, MailItem::STATE_FAILED])
        )));

        if ($gone === []) {
            return ['threads' => 0, 'emails' => 0];
        }

        $marks  = self::marks($gone, '%d');
        $emails = (int) $this->db->query($this->db->prepare('DELETE FROM %i WHERE thread_id IN (' . $marks . ')', $this->table, ...$gone));

        $this->db->query($this->db->prepare('DELETE FROM %i WHERE id IN (' . $marks . ')', MailThreadTable::tableName(), ...$gone));

        return ['threads' => count($gone), 'emails' => $emails];
    }

    // -- Moving, backups and auto-clean (MAIL.md, Part 15)

    /**
     * A mailbox's emails its server no longer holds, after an id: what
     * the mailbox's export writes from Works' own copy. A draft or an
     * email still to leave is never gone.
     *
     * @return MailItem[]
     */
    public function keptCopies(int $mailboxId, int $afterId, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->filter('mailbox_id', $mailboxId)
                ->filter('state', MailItem::STATE_GONE)
                ->wherePrepared('id > %d', $afterId)
                ->sortBy('id', 'ASC')
                ->limit($limit)
        );
    }

    /**
     * The rows of a folder at these ids, where they still stand there:
     * what auto-clean is about to delete, as Works keeps it.
     *
     * @param list<int> $uids
     * @return MailItem[]
     */
    public function atUids(int $folderId, array $uids): array
    {
        $uids = self::distinct(array_map('intval', $uids));

        if ($uids === []) {
            return [];
        }

        return $this->execute(
            $this->query()
                ->filter('folder_id', $folderId)
                ->wherePrepared('uid IN (' . self::marks($uids, '%d') . ')', ...$uids)
                ->wherePrepared('state <> %s', MailItem::STATE_GONE)
        );
    }

    /**
     * Marks gone the rows of emails auto-clean deleted from their
     * server. The row stays, with whatever words Works keeps of it,
     * since a filed email's copy is a business record (MAIL.md, Part
     * 18) and the next visit learns nothing more of it.
     *
     * @param list<int> $uids
     */
    public function markGoneAt(int $folderId, array $uids, string $now): int
    {
        $uids = self::distinct(array_map('intval', $uids));

        if ($uids === []) {
            return 0;
        }

        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET state = %s, updated_at = %s WHERE folder_id = %d AND uid IN (' . self::marks($uids, '%d') . ') AND state <> %s',
            ...array_merge([$this->table, MailItem::STATE_GONE, $now, $folderId], $uids, [MailItem::STATE_GONE])
        ));
    }

    /**
     * Forgets the words of emails that arrived before a moment, where
     * the words are a cache (MAIL.md, Part 7, The store): an email of
     * no filed conversation, still on its server, so the next open
     * fetches them again. A filed email keeps its words, and so does
     * one whose server copy is gone, which nothing could fetch again.
     * The row keeps its stamp: nothing a person changed moved.
     *
     * @return int how many emails' words were forgotten
     */
    public function trimCache(string $before, int $limit): int
    {
        $ids = array_map('intval', (array) $this->db->get_col($this->db->prepare(
            'SELECT i.id FROM %i i WHERE i.body_kept = 0 AND i.state IN (%s, %s) AND i.uid IS NOT NULL AND i.received_at < %s
             AND (i.body_text IS NOT NULL OR i.body_html IS NOT NULL)
             AND NOT EXISTS (SELECT 1 FROM %i t WHERE t.id = i.thread_id AND t.filed = 1) ORDER BY i.id LIMIT %d',
            $this->table,
            MailItem::STATE_RECEIVED,
            MailItem::STATE_SENT,
            $before,
            MailThreadTable::tableName(),
            max(1, $limit)
        )));

        if ($ids === []) {
            return 0;
        }

        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET body_text = NULL, body_html = NULL, updated_at = updated_at WHERE id IN (' . self::marks($ids, '%d') . ') AND body_kept = 0',
            $this->table,
            ...$ids
        ));
    }

    // -- Lists in a statement

    /**
     * The values of a list once each, the empty ones left out.
     *
     * @param list<string|int> $values
     * @return list<string|int>
     */
    private static function distinct(array $values): array
    {
        return array_values(array_unique(array_filter(
            $values,
            static fn($value): bool => (string) $value !== '' && $value !== 0
        )));
    }

    /** A placeholder for each value of a list, for an IN clause. */
    private static function marks(array $values, string $mark): string
    {
        return implode(',', array_fill(0, count($values), $mark));
    }
}
