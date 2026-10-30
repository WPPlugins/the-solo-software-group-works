<?php
// src/Tasks/CleanupImportFiles.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\ImportExport\ImportContext;
use TSSG\Works\Utils\UploadProtection;

/**
 * Hourly purge of import leftovers: staged files, .norm encoding
 * siblings, and .report sidecars older than 24 hours under the
 * private imports directory, plus any expired run-state options
 * a crashed or abandoned run left behind. finalize handles the
 * normal path; this covers the wizard that never returned.
 */
class CleanupImportFiles extends AbstractTask
{
    private const MAX_AGE_SECONDS = 86400;

    protected static function hook(): string
    {
        return 'tssg_cleanup_import_files';
    }

    protected static function intervalSeconds(): int
    {
        return 3600;
    }

    protected static function handle(): void
    {
        $removed = self::purgeFiles() + self::purgeState();

        if ($removed > 0) {
            static::log("Removed {$removed} abandoned import artifacts");
        }
    }

    private static function purgeFiles(): int
    {
        $dir = UploadProtection::privateBaseDir() . '/imports';

        if (!is_dir($dir)) {
            return 0;
        }

        $removed = 0;
        $cutoff  = time() - self::MAX_AGE_SECONDS;

        foreach ((array) glob($dir . '/*') as $path) {
            if (is_file($path) && filemtime($path) < $cutoff) {
                wp_delete_file($path);
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Expired state options clear themselves on read; touching
     * each one through readState is the purge.
     */
    private static function purgeState(): int
    {
        global $wpdb;

        // The prefix is the one ImportContext writes, so a rename
        // there cannot leave this purge matching nothing again.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_col($wpdb->prepare(
            'SELECT option_name FROM %i WHERE option_name LIKE %s',
            $wpdb->options,
            $wpdb->esc_like(ImportContext::STATE_PREFIX) . '%'
        ));

        $removed = 0;

        foreach ((array) $rows as $name) {
            $token = substr((string) $name, strlen(ImportContext::STATE_PREFIX));

            if (ImportContext::readState($token) === null) {
                $removed++;
            }
        }

        return $removed;
    }
}
