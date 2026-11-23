<?php
// src/Database/Transaction.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database;

defined('ABSPATH') || exit;

/**
 * One database transaction around a set of writes, for work that
 * lands whole or not at all: a journal entry with its lines, a
 * posting row with the entries it produced (the Books repo's
 * modules/ledger.md 5, POSTING.md 4). run() opens the transaction,
 * runs the work, commits, and on any Throwable rolls back and
 * rethrows. Every $wpdb statement in between rides the same
 * connection, so no repository changes to take part.
 *
 * Nesting is safe: MySQL commits an open transaction the moment
 * START TRANSACTION runs again, so only the outermost run() opens
 * and closes, and each run() inside it marks a savepoint. An inner
 * run() that throws undoes its own writes alone and rethrows. An
 * exception nobody catches still rolls the whole thing back, level
 * by level; one a caller catches on the way leaves the transaction
 * around it standing, with what that caller wrote before intact and
 * what it writes after inside it. The ledger's poster is that
 * caller (LedgerPoster::commit() answers FAILED and the walk posts
 * again), inside a payment's, a credit's or a credit note's own
 * transaction. Until 18 November 2026 an inner failure rolled back
 * the outer transaction too and left the depth at zero: the caller
 * that caught it went on writing with no transaction open, so a
 * vendor credit split whose first posting failed left entries in
 * the ledger for two credits whose rows had just been undone, and
 * answered "No transaction is open to commit" (SECURITY.md, SEC-34).
 *
 * The database can drop the transaction itself under an open run()
 * (a deadlock rolls all of it back, savepoints with it). The inner
 * run() learns that when its savepoint is gone: it opens a new
 * transaction to hold whatever the callers above still write, no
 * further run() starts inside it, and the outermost rolls it back
 * and throws, so nothing of a lost transaction lands in part.
 *
 * START TRANSACTION, COMMIT and ROLLBACK are the statements
 * bin/review-gate.php accepts unprepared beside dbDelta() (rule 3,
 * listed residue): they carry no identifier and no value, and
 * wpdb::prepare() refuses a statement with no placeholder. A
 * savepoint has a name, bound as %i. Every Works table is InnoDB; on
 * an engine without transactions the statements are accepted and do
 * nothing, and the writes stand on their own as they did before
 * this class.
 */
final class Transaction
{
    /** A nested run()'s savepoint is this and the depth it was marked at. */
    private const SAVEPOINT = 'tssg_works_sp_';

    /** How many run() calls are open; the outermost opens the transaction and each one inside it marks a savepoint. */
    private static int $depth = 0;

    /** True from the moment the database is found to have dropped the transaction until the outermost run() ends. */
    private static bool $lost = false;

    /**
     * Run the work inside the transaction and return what it returns.
     *
     * @template T
     * @param  callable(): T $work
     * @return T
     */
    public static function run(callable $work): mixed
    {
        $savepoint = self::begin();

        try {
            $result = $work();
        } catch (\Throwable $e) {
            self::rollBack($savepoint);
            throw $e;
        }

        self::commit($savepoint);

        return $result;
    }

    public static function isOpen(): bool
    {
        return self::$depth > 0;
    }

    /** The savepoint an inner run() marked, or null for the outermost, which opened the transaction. */
    private static function begin(): ?string
    {
        global $wpdb;

        if (self::$depth === 0) {
            if ($wpdb->query('START TRANSACTION') === false) {
                throw new \RuntimeException('The database refused to open a transaction.');
            }

            self::$depth = 1;
            self::$lost  = false;

            return null;
        }

        if (self::$lost) {
            throw new \RuntimeException('The transaction was lost; nothing more is written inside it.');
        }

        $savepoint = self::SAVEPOINT . self::$depth;

        if ($wpdb->query($wpdb->prepare('SAVEPOINT %i', $savepoint)) === false) {
            throw new \RuntimeException('The database refused a savepoint.');
        }

        self::$depth++;

        return $savepoint;
    }

    private static function commit(?string $savepoint): void
    {
        global $wpdb;

        if (self::$depth === 0) {
            throw new \LogicException('No transaction is open to commit.');
        }

        self::$depth--;

        // An inner run()'s writes join the transaction around it.
        if ($savepoint !== null) {
            $wpdb->query($wpdb->prepare('RELEASE SAVEPOINT %i', $savepoint));

            return;
        }

        if (self::$lost) {
            self::$lost = false;
            $wpdb->query('ROLLBACK');

            throw new \RuntimeException('The database rolled the transaction back before it finished; nothing was written.');
        }

        $wpdb->query('COMMIT');
    }

    /**
     * The outermost run() undoes everything. An inner one undoes its
     * own writes, back to its savepoint, and leaves the transaction
     * around it open for whoever catches what the work threw.
     */
    private static function rollBack(?string $savepoint): void
    {
        global $wpdb;

        if (self::$depth === 0) {
            return;
        }

        if ($savepoint === null) {
            self::$depth = 0;
            self::$lost  = false;
            $wpdb->query('ROLLBACK');

            return;
        }

        self::$depth--;

        if (self::$lost || $wpdb->query($wpdb->prepare('ROLLBACK TO SAVEPOINT %i', $savepoint)) !== false) {
            return;
        }

        // The savepoint is gone, so the database dropped the
        // transaction under this work. Whatever is still open is
        // rolled back, and a new transaction holds what the callers
        // above write from here until the outermost run() rolls it
        // back and throws.
        self::$lost = true;
        $wpdb->query('ROLLBACK');
        $wpdb->query('START TRANSACTION');
    }
}
