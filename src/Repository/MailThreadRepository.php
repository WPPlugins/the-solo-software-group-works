<?php
// src/Repository/MailThreadRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\MailboxFolderTable;
use TSSG\Works\Database\Tables\MailItemTable;
use TSSG\Works\Database\Tables\MailLinkTable;
use TSSG\Works\Model\MailboxFolder;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Model\MailThread;

/**
 * The conversations of the business's mailboxes. No draft and no
 * trash: a conversation goes when its mailbox does.
 *
 * A conversation's row says in one read what a list draws of it, so
 * what it holds of its emails is counted here each time one of them
 * changes (recount()). Where it stands and which tab it is listed
 * under are each written by a statement that names that column
 * alone, so a visit reading the mailbox and a person pressing Done
 * at the same moment undo nothing of each other's.
 *
 * The questions asked of a conversation's emails are written here as
 * well, beside the answers they change: which conversations the
 * emails a visit is about to mark belong to, where a conversation's
 * emails lie, and the emails of one sender the judge looks at again
 * once that sender is saved.
 */
final class MailThreadRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_mail_threads';
    protected ?string $modelClass = MailThread::class;

    /** The most unread emails a conversation's row counts: what its column holds. */
    private const MOST_UNREAD = 65535;

    /** How many of a conversation's emails are asked where they lie, the newest of them. */
    private const MOST_PLACES = 200;

    /** How many emails a conversation of the list is read for, at most, to find its newest. */
    private const MOST_ROW_EMAILS = 20;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- Finding a conversation

    /**
     * A mailbox's conversations under one subject whose newest email
     * falls between two times, the newest first. The subject is the
     * one Threader keeps, without what a reply adds to it, and it is
     * bound as it is written: a filter cleans its value as text a
     * person typed, and a stranger's subject would then stop matching
     * the row kept under it.
     *
     * @return MailThread[]
     */
    public function findBySubject(int $mailboxId, string $subject, string $from, string $to, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->filter('mailbox_id', $mailboxId)
                ->wherePrepared('subject = %s', $subject)
                ->wherePrepared('last_item_at BETWEEN %s AND %s', $from, $to)
                ->sortBy('last_item_at', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * A mailbox's conversations the judge has not looked at, the
     * newest first: the ones kept before Works judged a sender, and
     * one an email written here has begun. A conversation that holds
     * nothing but an email still being written is left out: who it
     * is with is not settled until that email leaves.
     *
     * @return MailThread[]
     */
    public function unjudged(int $mailboxId, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->filter('mailbox_id', $mailboxId)
                ->where('sender_kind IS NULL')
                ->wherePrepared(
                    'EXISTS (SELECT 1 FROM %i i WHERE i.thread_id = %i.id AND i.state IN (%s, %s, %s))',
                    MailItemTable::tableName(),
                    $this->table,
                    MailItem::STATE_RECEIVED,
                    MailItem::STATE_SENT,
                    MailItem::STATE_GONE
                )
                ->sortBy('last_item_at', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit($limit)
        );
    }

    // -- What a conversation's row keeps of its emails

    /**
     * Counts a conversation's row again from its emails: how many
     * are unread, whether any carries a file, whether one is still
     * being written or waits to leave, and who wrote the newest and
     * when. Whoever changes a conversation's emails calls it.
     *
     * An email that is gone counts for nothing, and a conversation
     * all of whose emails are gone keeps the newest it had, so it
     * stays where it was in a list.
     *
     * A conversation with no email that arrived is nothing to
     * answer, so one that stands open goes to Done: the one a person
     * began by writing, until its answer comes, and one whose emails
     * have all left the mailbox.
     */
    public function recount(int $threadId): void
    {
        if ($threadId <= 0) {
            return;
        }

        $items = MailItemTable::tableName();
        $now   = current_datetime()->format('Y-m-d H:i:s');

        $counted = $this->db->get_row($this->db->prepare(
            'SELECT
                 COALESCE(SUM(CASE WHEN direction = %s AND state = %s AND seen = 0 THEN 1 ELSE 0 END), 0) AS unread,
                 COALESCE(SUM(CASE WHEN direction = %s AND state = %s THEN 1 ELSE 0 END), 0) AS arrived,
                 COALESCE(MAX(CASE WHEN state <> %s AND attachments_json IS NOT NULL THEN 1 ELSE 0 END), 0) AS has_attachments,
                 COALESCE(MAX(CASE WHEN state IN (%s, %s, %s, %s) THEN 1 ELSE 0 END), 0) AS has_draft
             FROM %i WHERE thread_id = %d',
            MailItem::DIRECTION_IN,
            MailItem::STATE_RECEIVED,
            MailItem::DIRECTION_IN,
            MailItem::STATE_RECEIVED,
            MailItem::STATE_GONE,
            MailItem::STATE_DRAFT,
            MailItem::STATE_OUTGOING,
            MailItem::STATE_SENDING,
            MailItem::STATE_FAILED,
            $items,
            $threadId
        ), ARRAY_A);

        if (!is_array($counted)) {
            return;
        }

        $newest = $this->db->get_row($this->db->prepare(
            'SELECT from_name, from_address, received_at FROM %i
             WHERE thread_id = %d AND state IN (%s, %s) AND received_at IS NOT NULL
             ORDER BY received_at DESC, id DESC LIMIT 1',
            $items,
            $threadId,
            MailItem::STATE_RECEIVED,
            MailItem::STATE_SENT
        ), ARRAY_A);

        $counts = [
            min((int) $counted['unread'], self::MOST_UNREAD),
            (int) $counted['has_attachments'],
            (int) $counted['has_draft'],
        ];
        $back   = $this->backAt($threadId, $now);

        if (is_array($newest)) {
            $from = (string) ($newest['from_name'] ?? '') !== '' ? (string) $newest['from_name'] : (string) ($newest['from_address'] ?? '');

            // A conversation a reminder brought back keeps its place
            // at the top of the Inbox until newer mail moves it on
            $last = max((string) $newest['received_at'], $back);

            $this->db->query($this->db->prepare(
                'UPDATE %i SET unread = %d, has_attachments = %d, has_draft = %d, last_from = %s, last_item_at = %s, updated_at = %s WHERE id = %d',
                $this->table,
                ...array_merge($counts, [$from, $last, $now, $threadId])
            ));
        } else {
            $this->db->query($this->db->prepare(
                'UPDATE %i SET unread = %d, has_attachments = %d, has_draft = %d, updated_at = %s WHERE id = %d',
                $this->table,
                ...array_merge($counts, [$now, $threadId])
            ));
        }

        // A nudge that came due with no answer is the reason a
        // conversation of the business's own email stands open
        if ((int) $counted['arrived'] === 0 && $back === '') {
            $this->closeOpen($threadId, $now);
        }
    }

    // -- Where a conversation stands

    /**
     * Writes where a conversation stands, and nothing else of it.
     *
     * @return bool whether it stood elsewhere
     */
    public function keepState(int $threadId, string $state, string $now): bool
    {
        if (!in_array($state, MailThread::STATES, true)) {
            return false;
        }

        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET state = %s, updated_at = %s WHERE id = %d AND state <> %s',
            $this->table,
            $state,
            $now,
            $threadId,
            $state
        )) > 0;
    }

    /**
     * Moves an open conversation out of the Inbox, to Done unless
     * told where, and leaves one that stands anywhere else where it
     * is: where a person put it.
     *
     * @return bool whether it stood open
     */
    public function closeOpen(int $threadId, string $now, string $to = MailThread::STATE_DONE): bool
    {
        if ($to === MailThread::STATE_OPEN || !in_array($to, MailThread::STATES, true)) {
            return false;
        }

        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET state = %s, updated_at = %s WHERE id = %d AND state = %s',
            $this->table,
            $to,
            $now,
            $threadId,
            MailThread::STATE_OPEN
        )) > 0;
    }

    /**
     * Lists a conversation under a tab, where that is a step up: From
     * Clients beats Other Contacts, and either beats New Senders. So a
     * teammate copied in on a client's conversation leaves it with
     * the client, and a conversation is never put back among the new
     * senders by an email that joins it.
     *
     * @return bool whether the tab changed
     */
    public function raiseKind(int $threadId, string $kind, string $now): bool
    {
        $below = match ($kind) {
            MailThread::KIND_CLIENT => [MailThread::KIND_NEW, MailThread::KIND_OTHER],
            MailThread::KIND_OTHER  => [MailThread::KIND_NEW],
            MailThread::KIND_NEW    => [],
            default                 => null,
        };

        if ($below === null) {
            return false;
        }

        if ($below === []) {
            return (int) $this->db->query($this->db->prepare(
                'UPDATE %i SET sender_kind = %s, updated_at = %s WHERE id = %d AND sender_kind IS NULL',
                $this->table,
                $kind,
                $now,
                $threadId
            )) > 0;
        }

        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET sender_kind = %s, updated_at = %s
             WHERE id = %d AND (sender_kind IS NULL OR sender_kind IN (' . self::marks($below, '%s') . '))',
            $this->table,
            $kind,
            $now,
            $threadId,
            ...$below
        )) > 0;
    }

    /**
     * Where the emails that arrived in a conversation lie, the
     * newest first: the role of each one's folder, '' for one whose
     * folder is not known. An email that is gone lies nowhere and is
     * left out.
     *
     * @return list<string> MailboxFolder roles
     */
    public function places(int $threadId): array
    {
        $roles = $this->db->get_col($this->db->prepare(
            'SELECT f.role FROM %i i LEFT JOIN %i f ON f.id = i.folder_id
             WHERE i.thread_id = %d AND i.direction = %s AND i.state = %s
             ORDER BY i.received_at DESC, i.id DESC LIMIT %d',
            MailItemTable::tableName(),
            MailboxFolderTable::tableName(),
            $threadId,
            MailItem::DIRECTION_IN,
            MailItem::STATE_RECEIVED,
            self::MOST_PLACES
        ));

        return array_map(
            static fn($role): string => in_array((string) $role, MailboxFolder::ROLES, true) ? (string) $role : '',
            (array) $roles
        );
    }

    // -- The reminders (MAIL.md, Part 14)

    /**
     * When a reminder that has passed brought a conversation back:
     * the later of its snooze and its nudge that lie before now, or
     * '' for neither.
     */
    public function backAt(int $threadId, string $now): string
    {
        $row = $this->db->get_row($this->db->prepare(
            'SELECT snoozed_until, nudge_at FROM %i WHERE id = %d',
            $this->table,
            $threadId
        ), ARRAY_A);

        return is_array($row) ? self::passedOf($row, $now) : '';
    }

    /**
     * The later of a row's snooze and nudge that lie before now, or
     * ''. Read from the row a list already holds, so a chip asks
     * nothing more.
     *
     * @param array{snoozed_until?: ?string, nudge_at?: ?string} $row
     */
    public static function passedOf(array $row, string $now): string
    {
        $passed = '';

        foreach (['snoozed_until', 'nudge_at'] as $column) {
            $at = (string) ($row[$column] ?? '');

            if ($at !== '' && $at <= $now && $at > $passed) {
                $passed = $at;
            }
        }

        return $passed;
    }

    /** Snoozes a conversation until a time, or wakes it (null). */
    public function snooze(int $threadId, ?string $until, string $now): bool
    {
        return $this->remind('snoozed_until', $threadId, $until, $now);
    }

    /** Sets when a conversation comes back if nobody answers, or forgets it (null). */
    public function nudge(int $threadId, ?string $at, string $now): bool
    {
        return $this->remind('nudge_at', $threadId, $at, $now);
    }

    /**
     * Forgets a conversation's reminders: all of them when mail
     * arrives in it, only those that have passed when the business
     * writes in it, which leaves a nudge still to come.
     *
     * @return bool whether one was forgotten
     */
    public function forgetReminders(int $threadId, string $now, bool $all): bool
    {
        if ($all) {
            return (int) $this->db->query($this->db->prepare(
                'UPDATE %i SET snoozed_until = NULL, nudge_at = NULL, updated_at = %s
                 WHERE id = %d AND (snoozed_until IS NOT NULL OR nudge_at IS NOT NULL)',
                $this->table,
                $now,
                $threadId
            )) > 0;
        }

        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET
                 snoozed_until = CASE WHEN snoozed_until <= %s THEN NULL ELSE snoozed_until END,
                 nudge_at = CASE WHEN nudge_at <= %s THEN NULL ELSE nudge_at END,
                 updated_at = %s
             WHERE id = %d AND (snoozed_until <= %s OR nudge_at <= %s)',
            $this->table,
            $now,
            $now,
            $now,
            $threadId,
            $now,
            $now
        )) > 0;
    }

    /**
     * Conversations whose snooze or nudge has passed and that it has
     * not yet brought back, the earliest first. One in Spam or the
     * Trash stays where a person put it.
     *
     * @param 'snoozed_until'|'nudge_at' $column
     * @return array<int, string> the time each was for, by conversation
     */
    public function remindersDue(string $column, string $now, int $limit): array
    {
        $column = $column === 'nudge_at' ? 'nudge_at' : 'snoozed_until';
        $due    = [];

        $rows = $this->db->get_results($this->db->prepare(
            'SELECT id, %i AS due_at FROM %i
             WHERE %i IS NOT NULL AND %i <= %s AND (last_item_at IS NULL OR last_item_at < %i) AND state NOT IN (%s, %s)
             ORDER BY %i LIMIT %d',
            $column,
            $this->table,
            $column,
            $column,
            $now,
            $column,
            MailThread::STATE_SPAM,
            MailThread::STATE_TRASH,
            $column,
            max(1, $limit)
        ), ARRAY_A);

        foreach ((array) $rows as $row) {
            $due[(int) $row['id']] = (string) $row['due_at'];
        }

        return $due;
    }

    /**
     * Brings a conversation back to the top of the Inbox at the time
     * its reminder was for. A conversation newer mail has already
     * moved past that time is left where it is.
     *
     * @return bool whether it came back
     */
    public function bringBack(int $threadId, string $at, string $now): bool
    {
        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET state = %s, last_item_at = %s, updated_at = %s
             WHERE id = %d AND state NOT IN (%s, %s) AND (last_item_at IS NULL OR last_item_at < %s)',
            $this->table,
            MailThread::STATE_OPEN,
            $at,
            $now,
            $threadId,
            MailThread::STATE_SPAM,
            MailThread::STATE_TRASH,
            $at
        )) > 0;
    }

    /**
     * When the newest email sent from a conversation left, and when
     * the newest that arrived came, each '' for none.
     *
     * @return array{went: string, came: string}
     */
    public function lastEach(int $threadId): array
    {
        return $this->lastEachOf([$threadId])[$threadId] ?? ['went' => '', 'came' => ''];
    }

    /**
     * lastEach() for many conversations in one statement.
     *
     * @param list<int> $threadIds
     * @return array<int, array{went: string, came: string}>
     */
    public function lastEachOf(array $threadIds): array
    {
        $threadIds = array_values(array_unique(array_filter(array_map('intval', $threadIds))));

        if ($threadIds === []) {
            return [];
        }

        $rows = $this->db->get_results($this->db->prepare(
            'SELECT thread_id,
                 MAX(CASE WHEN direction = %s AND state = %s THEN received_at END) AS went,
                 MAX(CASE WHEN direction = %s AND state = %s THEN received_at END) AS came
             FROM %i WHERE thread_id IN (' . self::marks($threadIds, '%d') . ') GROUP BY thread_id',
            MailItem::DIRECTION_OUT,
            MailItem::STATE_SENT,
            MailItem::DIRECTION_IN,
            MailItem::STATE_RECEIVED,
            MailItemTable::tableName(),
            ...$threadIds
        ), ARRAY_A);

        $last = [];

        foreach ((array) $rows as $row) {
            $last[(int) $row['thread_id']] = ['went' => (string) ($row['went'] ?? ''), 'came' => (string) ($row['came'] ?? '')];
        }

        return $last;
    }

    /**
     * The client conversations of some mailboxes standing in the
     * Inbox whose newest email is one that arrived: what nobody has
     * answered, the longest waiting first. A snoozed one waits on
     * purpose and is left out.
     *
     * @param list<int> $mailboxIds
     * @return MailThread[]
     */
    public function unanswered(array $mailboxIds, string $now, int $limit): array
    {
        $mailboxIds = array_values(array_unique(array_filter(array_map('intval', $mailboxIds))));

        if ($mailboxIds === []) {
            return [];
        }

        $threads = $this->execute(
            $this->query()
                ->wherePrepared('mailbox_id IN (' . self::marks($mailboxIds, '%d') . ')', ...$mailboxIds)
                ->filter('state', MailThread::STATE_OPEN)
                ->filter('sender_kind', MailThread::KIND_CLIENT)
                ->where('last_item_at IS NOT NULL')
                ->wherePrepared('(snoozed_until IS NULL OR snoozed_until <= %s)', $now)
                ->sortBy('last_item_at', 'ASC')
                ->thenBy('id', 'ASC')
                ->limit(max(1, $limit) * 4)
        );

        $last = $this->lastEachOf(array_map(static fn(MailThread $thread): int => (int) $thread->id, $threads));

        $waiting = array_filter($threads, static function (MailThread $thread) use ($last): bool {
            $each = $last[(int) $thread->id] ?? ['went' => '', 'came' => ''];

            return $each['came'] !== '' && $each['came'] > $each['went'];
        });

        return array_slice(array_values($waiting), 0, max(1, $limit));
    }

    /** Writes one reminder's time, and nothing else of the row. */
    private function remind(string $column, int $threadId, ?string $at, string $now): bool
    {
        if ($at === null || $at === '') {
            return $this->db->query($this->db->prepare(
                'UPDATE %i SET %i = NULL, updated_at = %s WHERE id = %d',
                $this->table,
                $column,
                $now,
                $threadId
            )) !== false;
        }

        return $this->db->query($this->db->prepare(
            'UPDATE %i SET %i = %s, updated_at = %s WHERE id = %d',
            $this->table,
            $column,
            $at,
            $now,
            $threadId
        )) !== false;
    }

    // -- The conversations of emails a visit changes

    /**
     * The conversations these emails belong to.
     *
     * @param list<int> $itemIds
     * @return list<int>
     */
    public function ofItems(array $itemIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds))));

        if ($ids === []) {
            return [];
        }

        return array_map('intval', (array) $this->db->get_col($this->db->prepare(
            'SELECT DISTINCT thread_id FROM %i WHERE id IN (' . self::marks($ids, '%d') . ') AND thread_id IS NOT NULL',
            MailItemTable::tableName(),
            ...$ids
        )));
    }

    /**
     * The conversations of a folder's emails, from one number on,
     * that the server no longer lists: the rows
     * MailItemRepository::markGoneFrom() is about to mark, asked
     * first so that their conversations can be settled afterwards.
     *
     * @param list<int> $listed the numbers the server has from $fromUid on
     * @return array<int, bool> conversation id => whether an email that arrived is among them
     */
    public function leaving(int $folderId, int $fromUid, array $listed): array
    {
        $listed = array_values(array_unique(array_filter(array_map('intval', $listed))));
        $absent = $listed === [] ? '' : ' AND uid NOT IN (' . self::marks($listed, '%d') . ')';

        return self::arrivedByThread($this->db->get_results($this->db->prepare(
            'SELECT thread_id, MAX(CASE WHEN direction = %s THEN 1 ELSE 0 END) AS arrived FROM %i
             WHERE folder_id = %d AND uid >= %d AND state <> %s AND thread_id IS NOT NULL' . $absent . '
             GROUP BY thread_id',
            MailItem::DIRECTION_IN,
            MailItemTable::tableName(),
            $folderId,
            $fromUid,
            MailItem::STATE_GONE,
            ...$listed
        ), ARRAY_A));
    }

    /**
     * The conversations of a folder's emails whose place is unknown:
     * the rows MailItemRepository::markUnplacedGone() is about to
     * mark, which a folder read to its end did not give back.
     *
     * @return array<int, bool> conversation id => whether an email that arrived is among them
     */
    public function unplaced(int $folderId): array
    {
        return self::arrivedByThread($this->db->get_results($this->db->prepare(
            'SELECT thread_id, MAX(CASE WHEN direction = %s THEN 1 ELSE 0 END) AS arrived FROM %i
             WHERE folder_id = %d AND uid IS NULL AND state <> %s AND thread_id IS NOT NULL
             GROUP BY thread_id',
            MailItem::DIRECTION_IN,
            MailItemTable::tableName(),
            $folderId,
            MailItem::STATE_GONE
        ), ARRAY_A));
    }

    /**
     * @param mixed $rows thread_id and arrived, as the database answers them
     * @return array<int, bool>
     */
    private static function arrivedByThread(mixed $rows): array
    {
        $threads = [];

        foreach ((array) $rows as $row) {
            $threads[(int) $row['thread_id']] = (bool) $row['arrived'];
        }

        return $threads;
    }

    // -- One sender's emails, once that sender is saved

    /**
     * The conversations an address wrote in, the newest first.
     *
     * @return list<int>
     */
    public function idsWithSender(string $address, int $limit): array
    {
        if ($address === '') {
            return [];
        }

        return array_map('intval', (array) $this->db->get_col($this->db->prepare(
            'SELECT DISTINCT thread_id FROM %i
             WHERE from_address = %s AND direction = %s AND thread_id IS NOT NULL
             ORDER BY thread_id DESC LIMIT %d',
            MailItemTable::tableName(),
            $address,
            MailItem::DIRECTION_IN,
            $limit
        )));
    }

    /**
     * The emails an address sent as a stranger are a known sender's
     * from now on. One the server's sender check found was not sent
     * from the address takes the impostor warning with it, as the
     * judge gives it to a party's address that fails (SECURITY.md,
     * SEC-145): the address being somebody's now does not make the
     * email theirs.
     */
    public function knowSender(string $address, string $now): int
    {
        if ($address === '') {
            return 0;
        }

        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET judged = %s, impostor = CASE WHEN auth = %s THEN 1 ELSE impostor END, updated_at = %s
             WHERE from_address = %s AND direction = %s AND judged = %s',
            MailItemTable::tableName(),
            MailItem::JUDGED_KNOWN,
            MailItem::AUTH_FAIL,
            $now,
            $address,
            MailItem::DIRECTION_IN,
            MailItem::JUDGED_STRANGER
        ));
    }

    /**
     * The names an address's emails carry the impostor warning
     * under, where the warning is about the name: one the server's
     * sender check earned is not a name's to take back.
     *
     * @return list<string>
     */
    public function flaggedNames(string $address, int $limit): array
    {
        if ($address === '') {
            return [];
        }

        return array_map('strval', (array) $this->db->get_col($this->db->prepare(
            'SELECT DISTINCT from_name FROM %i
             WHERE from_address = %s AND direction = %s AND impostor = 1 AND (auth IS NULL OR auth <> %s) LIMIT %d',
            MailItemTable::tableName(),
            $address,
            MailItem::DIRECTION_IN,
            MailItem::AUTH_FAIL,
            $limit
        )));
    }

    /** Takes the impostor warning back from an address's emails under one name. */
    public function unflag(string $address, string $name, string $now): int
    {
        if ($address === '') {
            return 0;
        }

        return (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET impostor = 0, updated_at = %s
             WHERE from_address = %s AND from_name = %s AND direction = %s AND impostor = 1 AND (auth IS NULL OR auth <> %s)',
            MailItemTable::tableName(),
            $now,
            $address,
            $name,
            MailItem::DIRECTION_IN,
            MailItem::AUTH_FAIL
        ));
    }

    // -- The Mail page

    /**
     * The conversations one page of the Mail page lists, the newest
     * first, and how many there are in all (MAIL.md, Part 10). A
     * conversation that holds nothing but an email still being
     * written has no newest email and is listed nowhere, and one in
     * its mailbox's Trash is listed only in the Trash view, where
     * Restore takes it back (decision 158).
     *
     * @param array{mailboxes: list<int>, own: list<int>, view: string, tab: string, mine: bool, search: string, user: int} $scope
     * @return array{items: MailThread[], total: int}
     */
    public function listed(array $scope, int $page, int $perPage): array
    {
        $query = $this->scoped($scope);

        if ($query === null) {
            return ['items' => [], 'total' => 0];
        }

        [$sql, $params] = $query->toCountSql();
        $total = (int) $this->db->get_var($this->db->prepare($sql, $params));

        $items = $this->execute(
            $query->sortBy('last_item_at', 'DESC')
                ->thenBy('id', 'DESC')
                ->paginate($perPage, max(1, $page))
        );

        return ['items' => $items, 'total' => $total];
    }

    /**
     * How many conversations in the Inbox hold an email nobody has
     * read, by the tab each is listed under: the counts beside the
     * three tabs by kind, whose sum is All's
     * (MailController::unreadByTab()). Search narrows the list and not
     * the counts, which say what waits whatever is typed.
     *
     * @param array{mailboxes: list<int>, own: list<int>, mine: bool, user: int} $scope
     * @return array{client: int, new: int, other: int}
     */
    public function unreadByKind(array $scope): array
    {
        $counts = [MailThread::KIND_CLIENT => 0, MailThread::KIND_NEW => 0, MailThread::KIND_OTHER => 0];
        $query  = $this->scoped(['view' => 'inbox', 'tab' => '', 'search' => '', 'filed' => null] + $scope);

        if ($query === null) {
            return $counts;
        }

        $query->where('unread > 0');

        foreach (MailThread::KINDS as $kind) {
            [$sql, $params] = (clone $query)->wherePrepared(
                $kind === MailThread::KIND_OTHER ? '(sender_kind = %s OR sender_kind IS NULL)' : 'sender_kind = %s',
                $kind
            )->toCountSql();

            $counts[$kind] = (int) $this->db->get_var($this->db->prepare($sql, $params));
        }

        return $counts;
    }

    /**
     * The envelope's figure: the conversations in the Inbox of these
     * mailboxes that hold an email nobody has read.
     *
     * @param list<int> $mailboxIds
     */
    public function unreadInInbox(array $mailboxIds): int
    {
        $query = $this->scoped(['mailboxes' => $mailboxIds, 'view' => 'inbox']);

        if ($query === null) {
            return 0;
        }

        [$sql, $params] = $query->where('unread > 0')->toCountSql();

        return (int) $this->db->get_var($this->db->prepare($sql, $params));
    }

    /**
     * What a row of the list shows of each conversation's newest
     * email, beyond what the conversation's own row keeps: the start
     * of its words, who wrote it and how the judge took it, whether
     * any email of the conversation came through a website form
     * (decision 101), and the email itself, which the row menu's Reply
     * and Forward answer (decision 151).
     *
     * @param list<int> $threadIds
     * @return array<int, array{id: int, from_name: string, from_address: string, snippet: string, judged: string, direction: string, form: bool}>
     */
    public function newestOf(array $threadIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $threadIds))));

        if ($ids === []) {
            return [];
        }

        $rows = (array) $this->db->get_results($this->db->prepare(
            'SELECT id, thread_id, from_name, from_address, snippet, judged, direction FROM %i
             WHERE thread_id IN (' . self::marks($ids, '%d') . ') AND state IN (%s, %s) AND received_at IS NOT NULL
             ORDER BY received_at DESC, id DESC LIMIT %d',
            MailItemTable::tableName(),
            ...[...$ids, MailItem::STATE_RECEIVED, MailItem::STATE_SENT, count($ids) * self::MOST_ROW_EMAILS]
        ), ARRAY_A);

        $forms = array_map('intval', (array) $this->db->get_col($this->db->prepare(
            'SELECT DISTINCT thread_id FROM %i WHERE thread_id IN (' . self::marks($ids, '%d') . ') AND judged = %s',
            MailItemTable::tableName(),
            ...[...$ids, MailItem::JUDGED_FORM]
        )));

        $newest = [];

        foreach ($rows as $row) {
            $threadId = (int) $row['thread_id'];

            if (isset($newest[$threadId])) {
                continue;
            }

            $newest[$threadId] = [
                'id'           => (int) $row['id'],
                'from_name'    => (string) ($row['from_name'] ?? ''),
                'from_address' => (string) ($row['from_address'] ?? ''),
                'snippet'      => (string) ($row['snippet'] ?? ''),
                'judged'       => (string) ($row['judged'] ?? ''),
                'direction'    => (string) ($row['direction'] ?? ''),
                'form'         => in_array($threadId, $forms, true),
            ];
        }

        return $newest;
    }

    /**
     * Assign: whose the conversation is to answer, or nobody's. A
     * statement of its own, as where it stands is (keepState()).
     */
    public function assign(int $threadId, int $userId, string $now): bool
    {
        if ($userId > 0) {
            return $this->db->query($this->db->prepare(
                'UPDATE %i SET assigned_to = %d, updated_at = %s WHERE id = %d',
                $this->table,
                $userId,
                $now,
                $threadId
            )) !== false;
        }

        return $this->db->query($this->db->prepare(
            'UPDATE %i SET assigned_to = NULL, updated_at = %s WHERE id = %d',
            $this->table,
            $now,
            $threadId
        )) !== false;
    }

    /**
     * The query behind a view of the Mail page, or null where the
     * person opens no mailbox. Inbox, Done, Spam and Trash are where a
     * conversation stands; Snoozed is what the Inbox leaves out until
     * its snooze ends; Sent is every conversation that holds an email
     * written here and sent, wherever it stands but the Trash. Mine is
     * the person's own work email and whatever is assigned to them in
     * a shared one. Search reads who wrote and the subject, and in the
     * Inbox it finds a snoozed conversation too.
     *
     * A record named as filed is the list a record's Conversation panel
     * leads to (MAIL.md, decision 213): every conversation filed on it
     * in these mailboxes, wherever it stands but Spam and the Trash,
     * with no view, tab or Mine. Search still narrows it.
     *
     * @param array{mailboxes?: list<int>, own?: list<int>, view?: string, tab?: string, mine?: bool, search?: string, user?: int, filed?: ?array{model: string, id: int}} $scope
     */
    private function scoped(array $scope): ?QueryBuilder
    {
        $mailboxes = array_values(array_unique(array_filter(array_map('intval', $scope['mailboxes'] ?? []))));

        if ($mailboxes === []) {
            return null;
        }

        $items = MailItemTable::tableName();
        $query = $this->query()
            ->wherePrepared('mailbox_id IN (' . self::marks($mailboxes, '%d') . ')', ...$mailboxes)
            ->where('last_item_at IS NOT NULL');

        $search = trim((string) ($scope['search'] ?? ''));
        $filed  = is_array($scope['filed'] ?? null) ? $scope['filed'] : null;

        if ($filed !== null) {
            $query->wherePrepared('state IN (%s, %s)', MailThread::STATE_OPEN, MailThread::STATE_DONE)
                ->wherePrepared(
                    'id IN (SELECT thread_id FROM %i WHERE model = %s AND model_id = %d)',
                    MailLinkTable::tableName(),
                    (string) ($filed['model'] ?? ''),
                    (int) ($filed['id'] ?? 0)
                );

            $scope['mine'] = false;
            $scope['view'] = 'filed';
        }

        switch ((string) ($scope['view'] ?? 'inbox')) {
            case 'filed':
                break;
            case 'snoozed':
                $query->filter('state', MailThread::STATE_OPEN)
                    ->wherePrepared('snoozed_until > %s', current_time('mysql'));
                break;
            case 'done':
                $query->filter('state', MailThread::STATE_DONE);
                break;
            case 'spam':
                $query->filter('state', MailThread::STATE_SPAM);
                break;
            case 'trash':
                $query->filter('state', MailThread::STATE_TRASH);
                break;
            case 'sent':
                $query->wherePrepared('state <> %s', MailThread::STATE_TRASH)
                    ->wherePrepared(
                        'id IN (SELECT thread_id FROM %i WHERE direction = %s AND state = %s AND sender_user_id IS NOT NULL AND thread_id IS NOT NULL)',
                        $items,
                        MailItem::DIRECTION_OUT,
                        MailItem::STATE_SENT
                    );
                break;
            default:
                $query->filter('state', MailThread::STATE_OPEN);

                // A snoozed conversation is out of the Inbox until its
                // time. A search finds it all the same: whoever searches
                // for a conversation means to find it, snoozed or not
                if ($search === '') {
                    $query->wherePrepared('(snoozed_until IS NULL OR snoozed_until <= %s)', current_time('mysql'));
                }

                $tab = (string) ($scope['tab'] ?? '');

                if ($tab === MailThread::KIND_OTHER) {
                    $query->wherePrepared('(sender_kind = %s OR sender_kind IS NULL)', MailThread::KIND_OTHER);
                } elseif (in_array($tab, MailThread::KINDS, true)) {
                    $query->filter('sender_kind', $tab);
                }
        }

        if (!empty($scope['mine'])) {
            $own  = array_values(array_unique(array_filter(array_map('intval', $scope['own'] ?? []))));
            $user = (int) ($scope['user'] ?? 0);

            $own === []
                ? $query->wherePrepared('assigned_to = %d', $user)
                : $query->wherePrepared('(mailbox_id IN (' . self::marks($own, '%d') . ') OR assigned_to = %d)', ...[...$own, $user]);
        }

        if ($search !== '') {
            $like = '%' . $this->db->esc_like($search) . '%';

            $query->wherePrepared(
                '(subject LIKE %s OR last_from LIKE %s OR id IN (SELECT thread_id FROM %i WHERE (from_address LIKE %s OR from_name LIKE %s) AND thread_id IS NOT NULL))',
                $like,
                $like,
                $items,
                $like,
                $like
            );
        }

        return $query;
    }

    // -- Spam and Trash past their days (MAIL.md, Part 12, rule 5)

    /**
     * Conversations in Spam or Trash whose newest email came before a
     * moment, and that were put there before it, filed on no record,
     * the oldest first: what Works' own Spam and Trash let go of once
     * their days are up. A conversation deleted today stays its days in
     * the Trash view however old its emails are, so Restore can take it
     * back (decision 158); a state is stamped as it changes
     * (keepState()). MailItemRepository::forgetUnfiled() asks again, of
     * each, before it removes anything.
     *
     * @return list<int>
     */
    public function idsPast(string $before, int $limit): array
    {
        return array_map('intval', (array) $this->db->get_col($this->db->prepare(
            'SELECT id FROM %i WHERE state IN (%s, %s) AND filed = 0 AND last_item_at IS NOT NULL AND last_item_at < %s AND updated_at < %s ORDER BY last_item_at LIMIT %d',
            $this->table,
            MailThread::STATE_SPAM,
            MailThread::STATE_TRASH,
            $before,
            $before,
            max(1, $limit)
        )));
    }

    // -- Lists in a statement

    /** A placeholder for each value of a list, for an IN clause. */
    private static function marks(array $values, string $mark): string
    {
        return implode(',', array_fill(0, count($values), $mark));
    }
}
