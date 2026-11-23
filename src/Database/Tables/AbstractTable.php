<?php
// src/Database/Tables/AbstractTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Base table class. Provides the dbDelta lifecycle and
 * shared FK helper so subclasses only define schema SQL.
 * The creation order lives in CoreTables and each app's
 * tables(); Tables::all() joins them for the installer.
 */
abstract class AbstractTable
{
    /**
     * Whether this table's declared schema defines a column.
     * Reads the same definition dbDelta installs, so the answer
     * tracks the code rather than whatever a drifted database
     * happens to contain.
     */
    public static function hasColumn(string $column): bool
    {
        static $cache = [];
        $key = static::class . ':' . $column;

        if (!isset($cache[$key])) {
            $cache[$key] = (bool) preg_match(
                '/^\s*' . preg_quote($column, '/') . '\s/m',
                (new static())->schema()
            );
        }

        return $cache[$key];
    }

    /** Column names from the declared schema, in declaration order; index and key lines are skipped. */
    public function declaredColumns(): array
    {
        $skip    = ['PRIMARY', 'UNIQUE', 'KEY', 'INDEX', 'FULLTEXT', 'SPATIAL', 'CONSTRAINT', 'FOREIGN', 'CHECK'];
        $columns = [];

        foreach (explode("\n", $this->schema()) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $name = str_replace('`', '', strtok($line, " \t("));
            if (in_array(strtoupper($name), $skip, true)) {
                continue;
            }

            $columns[] = $name;
        }

        return $columns;
    }

    /** Declared columns the live table lacks, read fresh; a table that does not exist lacks them all. */
    public function missingColumns(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection during install, prepared, no request input
        $have = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', static::tableName()));

        return array_values(array_diff($this->declaredColumns(), $have ?: []));
    }

    /**
     * ENUM columns whose live value set must carry every declared
     * value, as column => values. dbDelta widens an ENUM through its
     * usual CHANGE COLUMN and reports nothing when that ALTER fails,
     * so a table that widened one lists it here and DatabaseInstaller
     * checks the live column the way it checks for missing columns.
     */
    protected const ENUM_EXPECT = [];

    /**
     * Expected ENUM values the live column lacks, as "column (value,
     * ...)"; empty when every value is there. A column SHOW COLUMNS
     * does not report as an ENUM is left to missingColumns().
     *
     * @return string[]
     */
    public function missingEnumValues(): array
    {
        global $wpdb;

        $gaps = [];

        foreach (static::ENUM_EXPECT as $column => $values) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection during install, prepared, no request input
            $row  = $wpdb->get_row($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', static::tableName(), $column));
            $type = (string) ($row->Type ?? '');

            if (stripos($type, 'enum(') !== 0) {
                continue;
            }

            preg_match_all("/'([^']*)'/", $type, $matches);
            $missing = array_values(array_diff($values, $matches[1]));

            if ($missing) {
                $gaps[] = $column . ' (' . implode(', ', $missing) . ')';
            }
        }

        return $gaps;
    }

    /** The module that owns the table: 'crm' for the CRM module, 'works' for platform tables. */
    protected const MODULE = 'crm';

    /** Just the suffix after the module prefix (e.g. 'invoices' for the CRM module, 'activity_log' for the platform). */
    abstract protected static function tableSuffix(): string;

    /** Full prefixed table name for cross-table references. */
    public static function tableName(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'tssg_' . static::MODULE . '_' . static::tableSuffix();
    }

    /**
     * Column and index definitions (the SQL body between
     * CREATE TABLE parens). No trailing comma on last line.
     */
    abstract protected function schema(): string;

    public function up(): void
    {
        global $wpdb;

        $table   = static::tableName();
        $charset = $wpdb->get_charset_collate();

        // Strip blank lines -- dbDelta parses line-by-line
        // and interprets empty lines as malformed definitions
        $lines  = explode("\n", $this->schema());
        $lines  = array_filter($lines, fn($l) => trim($l) !== '');
        $schema = implode("\n", $lines);

        // dbDelta() lives in an admin helper file that is not loaded
        // on activation or cron requests.
        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        dbDelta("CREATE TABLE {$table} (\n{$schema}\n) {$charset};");

        $this->foreignKeys($wpdb, $table);
        $this->afterCreate($wpdb, $table);
    }

    /** Override to add foreign key constraints after dbDelta. */
    protected function foreignKeys(\wpdb $wpdb, string $table): void {}

    /** Override for post-creation work (seeding, etc.). */
    protected function afterCreate(\wpdb $wpdb, string $table): void {}

    /**
     * Add a foreign key if it does not already exist.
     * Safe to call on every activation.
     *
     * A key is known by what it joins, this column to that table's
     * column, under whatever name it stands, so a site keeps the keys
     * it has. A new key takes $name where the database has no
     * constraint of that name (constraintName()).
     */
    protected static function addFk(
        \wpdb $wpdb,
        string $table,
        string $name,
        string $column,
        string $refTable,
        string $refColumn,
        string $onDelete
    ): void {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection during install, prepared, no request input
        $exists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT CONSTRAINT_NAME
                 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA           = DATABASE()
                   AND TABLE_NAME             = %s
                   AND COLUMN_NAME            = %s
                   AND REFERENCED_TABLE_NAME  = %s
                   AND REFERENCED_COLUMN_NAME = %s",
                $table,
                $column,
                $refTable,
                $refColumn
            )
        );

        if (!$exists) {
            $name = self::constraintName($wpdb, $table, $name);

            // Schema DDL. Every identifier is a class constant and is
            // bound as one; the ON DELETE action picks one of two
            // literal statements, the only two the tables declare.
            // phpcs:disable WordPress.DB.DirectDatabaseQuery -- schema DDL during install, prepared, no request input
            if ($onDelete === 'CASCADE') {
                $wpdb->query($wpdb->prepare(
                    'ALTER TABLE %i ADD CONSTRAINT %i FOREIGN KEY (%i) REFERENCES %i (%i) ON DELETE CASCADE',
                    $table, $name, $column, $refTable, $refColumn
                ));
            } elseif ($onDelete === 'SET NULL') {
                $wpdb->query($wpdb->prepare(
                    'ALTER TABLE %i ADD CONSTRAINT %i FOREIGN KEY (%i) REFERENCES %i (%i) ON DELETE SET NULL',
                    $table, $name, $column, $refTable, $refColumn
                ));
            } else {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a programming error, never rendered
                throw new \InvalidArgumentException("Unsupported ON DELETE action: {$onDelete}");
            }
            // phpcs:enable
        }
    }

    /**
     * The name a new key takes. A constraint's name is unique in the
     * whole database, not in its table, so a second WordPress in the
     * same database (another table prefix, a multisite's next site)
     * finds the plain name taken by the first one's table, and every
     * key it asked for failed with a duplicate (the 3.0.0 rehearsal,
     * 19 November 2026: a free install beside a paid one held none of
     * its 126). The plain name stands where it is free, which is
     * every site with one install; where it is taken the name is the
     * table's own name before it, cut to MySQL's 64 characters with
     * eight of its hash so the cut stays unique.
     */
    private static function constraintName(\wpdb $wpdb, string $table, string $name): string
    {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection during install, prepared, no request input
        $taken = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
                 WHERE CONSTRAINT_SCHEMA = DATABASE()
                   AND CONSTRAINT_NAME   = %s",
                $name
            )
        );

        if ($taken === 0) {
            return $name;
        }

        $qualified = $table . '_' . $name;

        return strlen($qualified) <= 64
            ? $qualified
            : substr($qualified, 0, 55) . '_' . substr(md5($qualified), 0, 8);
    }

    /** Whether this table has an index of this name. */
    public static function hasIndex(string $index): bool
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection during an upgrade, prepared, no request input
        return (bool) $wpdb->get_var($wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name = %s', static::tableName(), $index));
    }

    /**
     * Drop one of this table's indexes if it is still there. dbDelta
     * adds an index it does not find but never drops one, so an
     * index whose columns change, or that leaves the schema, needs
     * an explicit drop in an UpgradeRunner step. True when it
     * dropped one.
     */
    public static function dropIndexIfExists(string $index): bool
    {
        global $wpdb;

        $table = static::tableName();

        if (!static::hasIndex($index)) {
            return false;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- schema DDL during an upgrade, prepared, no request input
        $wpdb->query($wpdb->prepare('ALTER TABLE %i DROP INDEX %i', $table, $index));

        return true;
    }
}
