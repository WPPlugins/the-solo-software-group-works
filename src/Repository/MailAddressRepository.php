<?php
// src/Repository/MailAddressRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\MailAddress;

/**
 * What Works knows of an address, one row to an address, which the
 * table's unique index also guarantees. No draft and no trash.
 */
final class MailAddressRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_mail_addresses';
    protected ?string $modelClass = MailAddress::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    /**
     * The row of an address, given in lower case, or null. The
     * address is bound as it is written, since the one a mark was
     * kept under is the one it is asked for by, and a filter cleans
     * its value as text a person typed.
     */
    public function findByAddress(string $address): ?MailAddress
    {
        if ($address === '') {
            return null;
        }

        $rows = $this->execute(
            $this->query()
                ->wherePrepared('address = %s', $address)
                ->limit(1)
        );

        return ($rows[0] ?? null) instanceof MailAddress ? $rows[0] : null;
    }

    /**
     * The addresses marked bounced, the latest mark first, to a
     * bound: the ones the checkup names (MAIL.md, Part 8).
     *
     * @return MailAddress[]
     */
    public function bounced(int $limit): array
    {
        return $this->execute(
            $this->query()
                ->where('bounced_at IS NOT NULL')
                ->sortBy('bounced_at', 'DESC')
                ->limit($limit)
        );
    }

    /** How many addresses are marked bounced. */
    public function countBounced(): int
    {
        return $this->executeCount($this->query()->where('bounced_at IS NOT NULL'));
    }

    // -- The after-hours reply (MAIL.md, Part 14)

    /**
     * Claims an address for the after-hours reply: true where it was
     * last answered before a moment or never, written in the same
     * statement that asks, so two visits reading the same email at
     * once send one reply between them.
     */
    public function claimAutoReply(string $address, string $since, string $now): bool
    {
        if ($address === '') {
            return false;
        }

        $claimed = (int) $this->db->query($this->db->prepare(
            'UPDATE %i SET auto_replied_at = %s, updated_at = %s WHERE address = %s AND (auto_replied_at IS NULL OR auto_replied_at < %s)',
            $this->table,
            $now,
            $now,
            $address,
            $since
        ));

        if ($claimed > 0) {
            return true;
        }

        if ($this->findByAddress($address) !== null) {
            return false;
        }

        // The unique index refuses the second of two that both found no row
        return (int) $this->db->query($this->db->prepare(
            'INSERT INTO %i (address, auto_replied_at, created_at, updated_at) VALUES (%s, %s, %s, %s)',
            $this->table,
            $address,
            $now,
            $now,
            $now
        )) > 0;
    }

    /** Lets an address be answered again, where a reply was claimed and could not leave. */
    public function releaseAutoReply(string $address, string $now): void
    {
        $this->db->query($this->db->prepare(
            'UPDATE %i SET auto_replied_at = NULL, updated_at = %s WHERE address = %s AND auto_replied_at = %s',
            $this->table,
            $now,
            $address,
            $now
        ));
    }
}
