<?php
// src/Bootstrap/DatabaseInstaller.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Database\MessageSeeder;
use TSSG\Works\Database\Tables;
use TSSG\Works\Database\Tables\AbstractTable;
use TSSG\Works\Utils\Log;

/**
 * Creates and updates the tables on activation and on every forced
 * runner pass, then runs the seeders and stamps the schema. The
 * table classes come from Tables::all(), core's and every installed
 * app's, through the autoloader; the schema fingerprint over their
 * files is what tells a forced pass whether dbDelta has anything
 * to do, and the same fingerprint is the build's witness that a
 * table change was acknowledged (SCHEMA_FINGERPRINT).
 */
final class DatabaseInstaller
{
    private const VERSION_OPTION = 'tssg_works_db_version';
    // A fingerprint of the table classes the last completed run
    // installed, so a forced pass can skip dbDelta. See run().
    private const SCHEMA_OPTION = 'tssg_works_db_schema';
    // The plugin version that last changed a table class, in any
    // root. Compared by equality only, so it tracks the plugin
    // version rather than counting on its own.
    private const CURRENT_VERSION = '2.0.0';

    /**
     * The fingerprint of the table classes as last acknowledged:
     * what bin/schema-hash.php prints for the tree. The release
     * build fails when the staged tree hashes to anything else,
     * which is how a table change in an app repo, which the old
     * git diff on src/Database/Tables/ could not see, still forces
     * the CURRENT_VERSION bump (BUILD.md, Tables, fingerprint,
     * uninstall). Nothing reads it at runtime.
     */
    public const SCHEMA_FINGERPRINT = 'f33497873603e0172dcc3d63ccbeb508';

    public static function register(): void
    {
        register_activation_hook(
            TSSG_WORKS_PLUGIN_DIR . 'tssg-works.php',
            [self::class, 'activate']
        );
    }

    /**
     * The activation callback. WordPress passes $network_wide as
     * the callback's first argument, so binding run() directly
     * would force the pass on a network activation.
     *
     * A failure is caught rather than left to abort the
     * activation: an uncaught throw here leaves the plugin
     * inactive, skips the activation hooks registered after this
     * one, and records nothing, so the System tab and the
     * checklist row built for the failure could never show it.
     * UpgradeRunner records it and leaves the catch-up owed, so a
     * runner pass retries it. An activation that completes lets
     * the next admin request retry any standing failure at once.
     */
    public static function activate(): void
    {
        try {
            self::run(false);
        } catch (\Throwable $e) {
            Log::debug('[DatabaseInstaller] activation failed: ' . $e->getMessage());
            UpgradeRunner::recordActivationFailure($e);
            return;
        }

        UpgradeRunner::retryNow();
    }

    /**
     * $force skips the CURRENT_VERSION guard. UpgradeRunner passes
     * true, so dbDelta and the seeders run on every runner pass,
     * not only after a hand-bumped CURRENT_VERSION: a forgotten
     * bump lost a schema change in 0.1.8, and a free-to-Pro switch
     * at one version never seeded PromoCodeSeeder, CampaignSeeder
     * or SurveySeeder because both editions share the constant.
     *
     * A forced pass skips dbDelta itself when no table class has
     * changed since the last completed run and no declared column
     * is missing. dbDelta is not idempotent against these schemas:
     * its type match expects one space after the column name and
     * compares the type case-sensitively, so every aligned,
     * uppercase column reads as changed and is ALTERed again, about
     * 700 statements a call. The seeders and the column check still
     * run on every pass. Activation never skips, so cycling the
     * plugin on dev stays a full schema refresh.
     */
    public static function run(bool $force = false): void
    {
        // Comment out for dev
        if (!$force && get_option(self::VERSION_OPTION) === self::CURRENT_VERSION) { return; }

        $tables = [];
        foreach (Tables::all() as $fqcn) {
            $tables[] = new $fqcn();
        }

        // With the table classes as last installed and every
        // column in place, dbDelta would only repeat its needless
        // ALTERs (see above).
        $schemaHash = self::schemaHash();
        $unchanged  = $force
            && !self::tablesChanged($schemaHash)
            && !self::columnGaps($tables)
            && !self::enumGaps($tables);

        if (!$unchanged) {
            foreach ($tables as $table) {
                $table->up();
            }
        }

        // dbDelta reports nothing when an ALTER fails, so a column
        // that did not land would otherwise be stamped and
        // forgotten. The throw comes before the seeders and the
        // stamps (these and UpgradeRunner's), so the next pass
        // retries.
        $gaps = self::columnGaps($tables);

        if ($gaps) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- recorded by UpgradeRunner, escaped where it is shown
            throw new \RuntimeException('Columns missing after the schema update: ' . implode('; ', $gaps));
        }

        // The same for an ENUM a release widened: the CHANGE COLUMN
        // dbDelta issues for it fails as silently as an ADD COLUMN.
        $enumGaps = self::enumGaps($tables);

        if ($enumGaps) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- recorded by UpgradeRunner, escaped where it is shown
            throw new \RuntimeException('ENUM values missing after the schema update: ' . implode('; ', $enumGaps));
        }

        // Idempotent seeders. MessageSeeder ships in every build and
        // seeds only the templates whose content file exists; each
        // installed app's seeders() follow it, in the order the app
        // gives them, and a seeder the free build does not carry is
        // skipped.
        MessageSeeder::seed();

        foreach (Apps::merged('seeders') as $seeder) {
            if (class_exists($seeder)) {
                $seeder::seed();
            }
        }

        // The stamp comes last, as it does in UpgradeRunner: a
        // seeder that throws must leave the install looking behind
        // so the next activation runs the whole sequence again.
        update_option(self::SCHEMA_OPTION, $schemaHash, false);
        update_option(self::VERSION_OPTION, self::CURRENT_VERSION);
    }

    /**
     * Whether the last completed run stamped this schema version or
     * a later one. A feature whose tables arrived in a given release
     * asks this before touching them, so a request that lands
     * between the plugin update and the runner's catch-up answers
     * cleanly instead of querying a table that is not there yet.
     */
    public static function installedAtLeast(string $version): bool
    {
        return version_compare((string) get_option(self::VERSION_OPTION, '0'), $version, '>=');
    }

    /**
     * The fingerprint of the table classes: AbstractTable's file and
     * every table class file, each by its name and content hash, in
     * creation order. Hashing the files rather than the schema text
     * also catches a changed foreign key or seed, so a forgotten
     * CURRENT_VERSION bump still cannot lose a change. No table
     * class is stripped from the free build, so both editions hash
     * alike, and bin/schema-hash.php prints the same value for a
     * tree without WordPress.
     */
    public static function schemaFingerprint(): string
    {
        $parts = [];

        foreach (array_merge([AbstractTable::class], Tables::all()) as $class) {
            $file    = (new \ReflectionClass($class))->getFileName();
            $parts[] = $class . ':' . ($file !== false && is_readable($file) ? (string) md5_file($file) : '');
        }

        return md5(implode('|', $parts));
    }

    /**
     * Whether the table classes differ from the ones the last
     * completed run installed.
     */
    private static function tablesChanged(string $schemaHash): bool
    {
        return get_option(self::SCHEMA_OPTION) !== $schemaHash;
    }

    /**
     * The fingerprint with the charset the tables are created with,
     * which is what the stamp records.
     */
    private static function schemaHash(): string
    {
        global $wpdb;

        return md5($wpdb->get_charset_collate() . '|' . self::schemaFingerprint());
    }

    /**
     * Each table that lacks a declared column, as "table (column,
     * ...)"; empty when none does.
     *
     * @param AbstractTable[] $tables
     * @return string[]
     */
    private static function columnGaps(array $tables): array
    {
        $gaps = [];

        foreach ($tables as $table) {
            $missing = $table->missingColumns();

            if ($missing) {
                $gaps[] = $table::tableName() . ' (' . implode(', ', $missing) . ')';
            }
        }

        return $gaps;
    }

    /**
     * Each table whose live ENUM columns lack a declared value, as
     * "table (column (value, ...))"; empty when none does.
     *
     * @param AbstractTable[] $tables
     * @return string[]
     */
    private static function enumGaps(array $tables): array
    {
        $gaps = [];

        foreach ($tables as $table) {
            $missing = $table->missingEnumValues();

            if ($missing) {
                $gaps[] = $table::tableName() . ' (' . implode(', ', $missing) . ')';
            }
        }

        return $gaps;
    }
}
