<?php
// src/Repository/MessageLogRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Model\MessageLog;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\PreparedFilter;

/**
 * Message log repository.
 *
 * Logs are never drafted or trashed. No deleted_at or draft
 * columns -- scopeForViewMode is a no-op so the base
 * pagination methods work correctly.
 *
 * Cleanup is handled by the retention cron task.
 */
final class MessageLogRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_message_log';
    protected ?string $modelClass = MessageLog::class;

    /**
     * No draft or deleted_at columns -- no-op.
     */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        // Intentionally empty
    }

    /**
     * Narrows a list of the log to what the viewer may read (MAIL.md,
     * decision 211): every send of Works' own, and an email a person
     * wrote only where the viewer may open the mailbox it left through
     * (MessageLog::canActOn()). The Messages tab, the Sent log and
     * their next pages read through it (Paginator::scopeToViewer()).
     */
    public function scopeToMailboxes(FilterCollection $filters, int $userId): FilterCollection
    {
        $boxes = array_map(static fn (object $mailbox): int => (int) $mailbox->id, Mailboxes::openTo($userId));

        if ($boxes === []) {
            return $filters->add(new PreparedFilter(
                'mailbox_scope',
                $this->db->prepare('(source_type IS NULL OR source_type <> %s)', MessageLog::SOURCE_MAIL)
            ));
        }

        return $filters->add(new PreparedFilter(
            'mailbox_scope',
            $this->db->prepare(
                '(source_type IS NULL OR source_type <> %s OR mailbox_id IN (' . implode(',', array_fill(0, count($boxes), '%d')) . '))',
                MessageLog::SOURCE_MAIL,
                ...$boxes
            )
        ));
    }

    /**
     * Total count of all log entries.
     */
    public function totalCount(): int
    {
        return $this->executeCount($this->query());
    }

    /**
     * @return MessageLog[]
     */
    public function recent(int $limit = 50): array
    {
        return $this->execute(
            $this->query()
                ->sortBy('created_at', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * @return MessageLog[]
     */
    public function failed(int $limit = 50): array
    {
        return $this->execute(
            $this->query()
                ->filter('status', 'failed')
                ->sortBy('created_at', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * Delete log entries older than a cutoff date.
     */
    public function deleteOlderThan(string $cutoffDate): int
    {
        return $this->executeDelete(
            $this->query()
                ->filter('created_at', $cutoffDate, '<')
        );
    }

    /**
     * What was sent to a person, oldest first: by the address, and by
     * each record the address found as the recipient, which is how a
     * text to their number is known (Privacy\Sources\MessageRecords).
     *
     * @param list<array{0: string, 1: int}> $records recipient class and id
     * @return MessageLog[]
     */
    public function forPerson(string $email, array $records): array
    {
        $where = $this->personWhere($email, $records);

        return $where === null ? [] : $this->execute($where->sortBy('created_at', 'ASC'));
    }

    /** Delete what forPerson() finds; the number of rows deleted. */
    public function deleteForPerson(string $email, array $records): int
    {
        $where = $this->personWhere($email, $records);

        return $where === null ? 0 : $this->executeDelete($where);
    }

    /**
     * How many rows name a mailbox, since a time where one is given.
     * A row is one recipient, so the count since an hour ago is what
     * the mailbox sent in the hour (MAIL.md, Pacing), and the count
     * with no time says whether the log names the mailbox at all.
     */
    public function countForMailbox(int $mailboxId, ?string $since = null): int
    {
        $query = $this->query()->filter('mailbox_id', $mailboxId);

        if ($since !== null) {
            $query->filter('created_at', $since, '>=');
        }

        return $this->executeCount($query);
    }

    /**
     * How many rows name any of several mailboxes since a time: what
     * the mailboxes of one domain sent between them in the hour,
     * which is how a web host counts its cap (MAIL.md, decision 100).
     *
     * @param list<int> $mailboxIds
     */
    public function countForMailboxes(array $mailboxIds, string $since): int
    {
        $mailboxIds = array_values(array_unique(array_filter(array_map('intval', $mailboxIds))));

        if ($mailboxIds === []) {
            return 0;
        }

        $query = $this->query()
            ->wherePrepared(
                'mailbox_id IN (' . implode(', ', array_fill(0, count($mailboxIds), '%d')) . ')',
                ...$mailboxIds
            )
            ->filter('created_at', $since, '>=');

        return $this->executeCount($query);
    }

    /**
     * The emails that left a mailbox under one Message-ID, a row for
     * each person it went to: what a delivery report is matched
     * against (MAIL.md, Bounces).
     *
     * The id is bound as it is written. A filter cleans its value as
     * text a person typed, and that takes a Message-ID, which stands
     * in angle brackets, for a tag and leaves nothing of it.
     *
     * @return MessageLog[]
     */
    public function sentAs(string $internetId, int $mailboxId): array
    {
        if ($internetId === '') {
            return [];
        }

        return $this->execute(
            $this->query()
                ->wherePrepared('internet_id = %s', $internetId)
                ->filter('mailbox_id', $mailboxId)
                ->filter('type', 'email')
                ->sortBy('id', 'ASC')
        );
    }

    /**
     * The rows of the email that left under a Message-ID, through
     * whichever mailbox: what an answer is filed by (Mail\Filing), since
     * a reply to automatic email lands in another mailbox than the one
     * it left through. Bound as it is written, as sentAs() binds it.
     *
     * @return MessageLog[]
     */
    public function ofInternetId(string $internetId, int $limit = 5): array
    {
        if ($internetId === '') {
            return [];
        }

        return $this->execute(
            $this->query()
                ->wherePrepared('internet_id = %s', $internetId)
                ->filter('type', 'email')
                ->sortBy('id', 'ASC')
                ->limit($limit)
        );
    }

    /**
     * Which of these Message-IDs an email of Works' own left under,
     * through whichever mailbox or the site's mailer: what an
     * arriving email is asked, since one that answers mail Works
     * sent is never a stranger's (MAIL.md, Part 12, rule 2). A reply
     * to automatic email lands in another mailbox than the one it
     * left through, so no mailbox is asked for. Only an email that
     * left counts, one sent or since bounced: nobody could answer
     * one that is still queued or that failed.
     *
     * @param list<string> $internetIds
     * @return list<string> those of them the log holds
     */
    public function internetIdsAmong(array $internetIds): array
    {
        $ids = array_values(array_unique(array_filter($internetIds, static fn($id): bool => (string) $id !== '')));

        if ($ids === []) {
            return [];
        }

        $held = $this->db->get_col($this->db->prepare(
            'SELECT DISTINCT internet_id FROM %i
             WHERE internet_id IN (' . implode(',', array_fill(0, count($ids), '%s')) . ')
               AND type = %s AND status IN (%s, %s)',
            $this->table,
            ...array_merge($ids, ['email', 'sent', 'bounced'])
        ));

        return array_map('strval', (array) $held);
    }

    /**
     * The emails a delivery report turned to bounced since a time,
     * the latest first, to a bound: what the checkup reads for a
     * provider that is turning the business's mail away (MAIL.md,
     * Part 8). A report stamps the row as it marks it, so the time
     * is the row's last change.
     *
     * @return MessageLog[]
     */
    public function bouncedSince(string $since, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->filter('status', 'bounced')
                ->filter('type', 'email')
                ->filter('updated_at', $since, '>=')
                ->sortBy('updated_at', 'DESC')
                ->limit($limit)
        );
    }

    // -- The timeline

    /**
     * What left for or about a record, the newest first, to a bound
     * (Mail\Correspondence): the rows that name it as what they were
     * about, as their recipient where $toIt, and an email a person
     * wrote here to one of its addresses, whose rows name no record.
     * A row that failed or still waits was never said, so only what
     * left is listed.
     *
     * @param list<string> $addresses lower case
     * @return MessageLog[]
     */
    public function sentFor(string $model, int $id, bool $toIt, array $addresses, int $limit): array
    {
        $parts = ['(subject_model = %s AND subject_id = %d)'];
        $args  = [$model, $id];

        if ($toIt) {
            $parts[] = '(recipient_model = %s AND recipient_id = %d)';
            array_push($args, $model, $id);
        }

        if ($addresses !== []) {
            $parts[] = '(source_type = %s AND recipient_email IN (' . implode(',', array_fill(0, count($addresses), '%s')) . '))';
            array_push($args, MessageLog::SOURCE_MAIL, ...array_values($addresses));
        }

        return $this->execute(
            $this->query()
                ->wherePrepared('(' . implode(' OR ', $parts) . ')', ...$args)
                ->filter('status', 'sent')
                ->sortBy('sent_at', 'DESC')
                ->thenBy('id', 'DESC')
                ->limit($limit)
        );
    }

    private function personWhere(string $email, array $records): ?QueryBuilder
    {
        $parts = [];
        $args  = [];

        if ($email !== '') {
            $parts[] = 'recipient_email = %s';
            $args[]  = $email;
        }
        foreach ($records as [$class, $id]) {
            $parts[] = '(recipient_model = %s AND recipient_id = %d)';
            $args[]  = (string) $class;
            $args[]  = (int) $id;
        }
        if ($parts === []) {
            return null;
        }

        return $this->query()->wherePrepared('(' . implode(' OR ', $parts) . ')', ...$args);
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['subject_rendered', 'recipient_email', 'recipient_phone', 'status', 'created_at'],
            includeDeleted: true,
        );
    }
}
