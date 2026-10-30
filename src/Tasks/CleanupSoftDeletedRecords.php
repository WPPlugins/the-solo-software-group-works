<?php
// src/Tasks/CleanupSoftDeletedRecords.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Model\File;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * Daily hard-delete of soft-deleted records past the retention window.
 */
class CleanupSoftDeletedRecords extends AbstractTask
{
    use DiscoversModels;

    protected static function hook(): string
    {
        return 'tssg_cleanup_soft_deleted';
    }

    protected static function handle(): void
    {
        $days = Settings::int(SettingKeys::SOFT_DELETE_RETENTION_DAYS, 30);
        $cutoff = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        $total  = self::cleanupDiscoveredModels('findSoftDeletedIdsBefore', $cutoff);
        $total += self::purgeSoftDeletedFiles($cutoff);

        if ($total > 0) {
            static::log("Permanently deleted {$total} records older than {$days} days");
        }
    }

    /**
     * Purge soft-deleted files past retention. forceDelete also
     * destroys the WP attachment, so detached files are cleaned
     * up here rather than through model discovery.
     */
    private static function purgeSoftDeletedFiles(string $cutoff): int
    {
        $repo = File::repo();
        if (!$repo) {
            return 0;
        }

        $purged = 0;
        foreach ($repo->findSoftDeletedIdsBefore($cutoff) as $id) {
            $file = File::find($id);
            if ($file && $file->forceDelete()) {
                $purged++;
            }
        }

        return $purged;
    }
}
