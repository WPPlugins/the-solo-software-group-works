<?php
// src/Tasks/CleanupDraftRecords.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * Daily cleanup of abandoned draft records past the retention window.
 */
class CleanupDraftRecords extends AbstractTask
{
    use DiscoversModels;

    protected static function hook(): string
    {
        return 'tssg_cleanup_drafts';
    }

    protected static function handle(): void
    {
        $hours = Settings::int(SettingKeys::DRAFT_RETENTION_HOURS, 24);

        // created_at is the site's clock (current_time('mysql')), so
        // the cutoff is too; a UTC one shortened the window by the
        // site's offset, to 20 hours on Eastern daylight time.
        $cutoff = wp_date('Y-m-d H:i:s', time() - $hours * HOUR_IN_SECONDS);
        $total = self::cleanupDiscoveredModels('findDraftIdsBefore', $cutoff);

        if ($total > 0) {
            static::log("Deleted {$total} abandoned drafts");
        }
    }
}
