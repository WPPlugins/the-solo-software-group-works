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
 * private imports directory, and a working folder of the same age
 * (an app's, such as Books' accountant package, built there so this
 * purge reaches it), plus any expired run-state options a crashed or
 * abandoned run left behind. finalize handles the normal path; this
 * covers the wizard that never returned.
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
            if (!is_string($path) || filemtime($path) >= $cutoff) {
                continue;
            }

            if (is_file($path)) {
                wp_delete_file($path);
                $removed++;
            } elseif (is_dir($path)) {
                foreach ((array) glob($path . '/*') as $inner) {
                    if (is_string($inner) && is_file($inner)) {
                        wp_delete_file($inner);
                    }
                }
                // A folder that is still not empty stays for the next run.
                if ((glob($path . '/*') ?: []) === [] && rmdir($path)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- an empty folder in the plugin's private imports directory, emptied by wp_delete_file() above; WP_Filesystem can ask for credentials a cron run has no one to give
                    $removed++;
                }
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
        $removed = 0;

        // The tokens are ImportContext's own to list, by the prefix
        // it writes, so a rename there cannot leave this purge
        // matching nothing again.
        foreach (ImportContext::tokens() as $token) {
            if (ImportContext::readState($token) === null) {
                $removed++;
            }
        }

        return $removed;
    }
}
