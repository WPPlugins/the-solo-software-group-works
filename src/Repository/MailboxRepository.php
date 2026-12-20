<?php
// src/Repository/MailboxRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\Mailbox;

/**
 * Repository for the business's mailboxes. A connected mailbox is a
 * row out of the trash; a disconnected one stays in it while the
 * Messages log names it, so every read here says which of the two it
 * wants. find() answers either, as it does for every model.
 *
 * What reading knows of a mailbox is written by statements of its
 * own that leave the row's stamp where it is. Mailbox::isResting()
 * reads updated_at as the moment a send's rest began, and a visit
 * that moved it every minute would keep a mailbox resting for good.
 * Whose a mailbox is, what it is called, a take over and a new
 * password are written the same way (keep()): none of them is a
 * send, so none may lengthen a rest or start one.
 */
final class MailboxRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_mailboxes';
    protected ?string $modelClass = Mailbox::class;

    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        // Mailboxes are listed by Mail\Mailboxes, never by a list page.
    }

    /** @return Mailbox[] the connected mailboxes, oldest first */
    public function connected(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->sortBy('id', 'ASC')
        );
    }

    /** The connected mailbox at an address, or null. */
    public function connectedAt(string $address): ?Mailbox
    {
        $rows = $this->execute(
            $this->query()
                ->filter('address', $address)
                ->excludeDeleted()
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * The newest disconnected row at an address, or null. Connecting
     * the address again takes that row back out of the trash, so the
     * sends the log holds for it and the ones to come name one
     * mailbox.
     */
    public function disconnectedAt(string $address): ?Mailbox
    {
        $rows = $this->execute(
            $this->query()
                ->filter('address', $address)
                ->where('deleted_at IS NOT NULL')
                ->sortBy('id', 'DESC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * Every row whose address is on a domain, the trash included: a
     * mailbox disconnected within the hour sent what it sent, and its
     * host counted it (Mailboxes::roomThisHour()).
     *
     * @return Mailbox[]
     */
    public function atDomain(string $domain): array
    {
        if ($domain === '') {
            return [];
        }

        return $this->execute(
            $this->query()
                ->wherePrepared('address LIKE %s', '%@' . $this->db->esc_like($domain))
                ->sortBy('id', 'ASC')
        );
    }

    /**
     * The mailboxes a person holds as their own, the oldest first.
     * $connected leaves out the trash, where a row waits to be
     * connected again as whose it was.
     *
     * @return Mailbox[]
     */
    public function heldBy(int $userId, bool $connected = true): array
    {
        if ($userId <= 0) {
            return [];
        }

        $query = $this->query()
            ->filter('kind', Mailbox::KIND_PERSONAL)
            ->filter('user_id', $userId)
            ->sortBy('id', 'ASC');

        return $this->execute($connected ? $query->excludeDeleted() : $query);
    }

    // -- Whose it is, and what only Mail\Mailboxes writes

    /** Keep whose the mailbox is: shared with nobody named, or personal with its holder, null where it waits for one. */
    public function keepHolder(int $id, string $kind, ?int $userId): bool
    {
        return $this->keep($id, [
            'kind'      => $kind,
            'user_id'   => $kind === Mailbox::KIND_PERSONAL && $userId > 0 ? $userId : null,
            // A take over was of the holder there was
            'opened_by' => null,
            'opened_at' => null,
        ]);
    }

    /** Keep the last take over: who, and when on the site's clock. */
    public function keepTakeOver(int $id, int $by, string $at): bool
    {
        return $this->keep($id, ['opened_by' => $by, 'opened_at' => $at]);
    }

    /**
     * Keep what a Works Admin set on the mailbox's own page: any of
     * display_name, signature, sent_copy and auto_clean_months, an
     * empty name or signature as none.
     *
     * @param array<string, string> $changes
     */
    public function keepProfile(int $id, array $changes): bool
    {
        $columns = [];

        foreach (['display_name', 'signature', 'sent_copy', 'auto_clean_months'] as $column) {
            if (array_key_exists($column, $changes)) {
                $columns[$column] = (string) $changes[$column] === '' ? null : (string) $changes[$column];
            }
        }

        return $columns === [] || $this->keep($id, $columns);
    }

    /** Marks a mailbox with the key of the app that takes its mail, or clears the mark with null. */
    public function keepConsumer(int $id, ?string $key): bool
    {
        return $this->keep($id, ['consumer' => $key !== null && $key !== '' ? $key : null]);
    }

    /**
     * Keep a mailbox's new password, as Crypt wrote it. Its server
     * holds the new one from this moment, so the mailbox is in
     * working order again and reading is tried again with it.
     */
    public function keepPassword(int $id, string $stored): bool
    {
        return $this->keep($id, [
            'password'   => $stored,
            'status'     => Mailbox::STATUS_ACTIVE,
            'last_error' => null,
            'sync_error' => null,
            'sync_after' => null,
        ]);
    }

    /**
     * Writes columns of one row and leaves its stamp where it is. A
     * null is written as NULL, a whole number as one, anything else
     * as text. The column names are this class's own, never a
     * request's.
     *
     * @param array<string, int|string|null> $columns
     */
    private function keep(int $id, array $columns): bool
    {
        $sets = [];
        $args = [$this->table];

        foreach ($columns as $column => $value) {
            $args[] = $column;

            if ($value === null) {
                $sets[] = '%i = NULL';
                continue;
            }

            $sets[] = is_int($value) ? '%i = %d' : '%i = %s';
            $args[] = $value;
        }

        $args[] = $id;

        return $this->db->query($this->db->prepare(
            'UPDATE %i SET ' . implode(', ', $sets) . ', updated_at = updated_at WHERE id = %d',
            ...$args
        )) !== false;
    }

    // -- Reading

    /**
     * The connected mailboxes whose reading is due: none that rests
     * after a fault and none whose pace has it wait (keepVisit()),
     * the one visited longest ago first and one never visited before
     * any.
     *
     * @return Mailbox[]
     */
    public function dueToRead(string $now): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->wherePrepared('(sync_after IS NULL OR sync_after <= %s)', $now)
                ->sortBy('last_synced_at', 'ASC')
                ->thenBy('id', 'ASC')
        );
    }

    /** Keep the server a mailbox is read by, once it has been found. */
    public function keepReadingServer(int $id, string $host, int $port, string $security): void
    {
        $this->db->query($this->db->prepare(
            'UPDATE %i SET imap_host = %s, imap_port = %d, imap_security = %s, updated_at = updated_at WHERE id = %d',
            $this->table,
            $host,
            $port,
            $security,
            $id
        ));
    }

    /** Keep the moment reading began: nothing that arrived before it is read. */
    public function keepReadSince(int $id, string $since): void
    {
        $this->db->query($this->db->prepare(
            'UPDATE %i SET read_since = %s, updated_at = updated_at WHERE id = %d',
            $this->table,
            $since,
            $id
        ));
    }

    /**
     * A visit ended well: nothing stands in the way of reading. $next
     * is the moment the mailbox is due again, null for the next run
     * (MailSync::nextVisit()). The row then holds a time to wait for
     * and no fault, which is how a pace is told from a rest.
     */
    public function keepVisit(int $id, string $at, ?string $next = null): void
    {
        if ($next === null) {
            $this->db->query($this->db->prepare(
                'UPDATE %i SET last_synced_at = %s, sync_error = NULL, sync_after = NULL, updated_at = updated_at WHERE id = %d',
                $this->table,
                $at,
                $id
            ));

            return;
        }

        $this->db->query($this->db->prepare(
            'UPDATE %i SET last_synced_at = %s, sync_error = NULL, sync_after = %s, updated_at = updated_at WHERE id = %d',
            $this->table,
            $at,
            $next,
            $id
        ));
    }

    /** Reading rests until a time, for the reason given. */
    public function keepReadingRest(int $id, string $why, string $until): void
    {
        $this->db->query($this->db->prepare(
            'UPDATE %i SET sync_error = %s, sync_after = %s, updated_at = updated_at WHERE id = %d',
            $this->table,
            $why,
            $until,
            $id
        ));
    }

    /**
     * Forget the server a mailbox was read by and any rest, so the
     * next visit looks for it again. What was read stays read.
     */
    public function forgetReadingServer(int $id): void
    {
        $this->db->query($this->db->prepare(
            'UPDATE %i SET imap_host = NULL, imap_port = NULL, imap_security = NULL,
                sync_error = NULL, sync_after = NULL, updated_at = updated_at
             WHERE id = %d',
            $this->table,
            $id
        ));
    }
}
