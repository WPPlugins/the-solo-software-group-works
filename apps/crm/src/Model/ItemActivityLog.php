<?php
// src/Model/ItemActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\ActivityLog;

/**
 * Item-scoped activity log: the rows logged against an item of the
 * catalog, as CrmApp::activityScopes() lists the class (CRM_V2.md,
 * section 12). An item is created, edited, trashed and restored; an
 * edit that moves the rate names both rates, since the rate is what
 * the next line picked from the item starts at.
 */
class ItemActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_EDITED   = 'edited';
    public const ACTION_TRASHED  = 'trashed';
    public const ACTION_RESTORED = 'restored';

    // -- Filters

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_CREATED  => 'Created',
                self::ACTION_EDITED   => 'Edited',
                self::ACTION_TRASHED  => 'Trashed',
                self::ACTION_RESTORED => 'Restored',
            ],
            default => [],
        };
    }
}
