<?php
// src/Model/VendorActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ActivityLog;

/**
 * Vendor-scoped activity log: the rows logged against a vendor, an
 * alias among them since an alias is logged against the vendor it
 * points at, as AfApp::activityScopes() lists the class
 * (modules/vendors.md 8). A tax id row carries the kind and the last
 * four digits and never more; a debug line carries none.
 */
class VendorActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_VENDOR_CREATED  = 'vendor_created';
    public const ACTION_VENDOR_EDITED   = 'vendor_edited';
    public const ACTION_VENDOR_ARCHIVED = 'vendor_archived';
    public const ACTION_VENDOR_RESTORED = 'vendor_restored';
    public const ACTION_VENDOR_TRASHED  = 'vendor_trashed';
    public const ACTION_ALIAS_ADDED     = 'alias_added';
    public const ACTION_ALIAS_REMOVED   = 'alias_removed';
    public const ACTION_TAX_ID_SET      = 'tax_id_set';
    public const ACTION_TAX_ID_CLEARED  = 'tax_id_cleared';
    /** The 1099 export decrypted the number for a Works Admin (modules/taxes.md 8): the year in meta, never a digit. */
    public const ACTION_TAX_ID_EXPORTED = 'tax_id_exported';

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_VENDOR_CREATED  => 'Vendor created',
                self::ACTION_VENDOR_EDITED   => 'Vendor edited',
                self::ACTION_VENDOR_ARCHIVED => 'Vendor archived',
                self::ACTION_VENDOR_RESTORED => 'Vendor restored',
                self::ACTION_VENDOR_TRASHED  => 'Vendor trashed',
                self::ACTION_ALIAS_ADDED     => 'Alias added',
                self::ACTION_ALIAS_REMOVED   => 'Alias removed',
                self::ACTION_TAX_ID_SET      => 'Tax ID set',
                self::ACTION_TAX_ID_CLEARED  => 'Tax ID cleared',
                self::ACTION_TAX_ID_EXPORTED => 'Tax ID exported',
            ],
            default => [],
        };
    }

    /** The badge on a row reads as the filter does, never the action key humanised. */
    public function actionLabel(): string
    {
        return self::getFilterOptions('action')[(string) ($this->action ?? '')] ?? parent::actionLabel();
    }

    /** Record with the person when an id is given, the system otherwise (a seed, a task). */
    public static function recordFor(AbstractModel $model, string $action, string $desc, array $meta = [], ?int $actorId = null): ?ActivityLog
    {
        return self::record(
            $model,
            $action,
            $desc,
            $meta === [] ? null : $meta,
            $actorId !== null && $actorId > 0 ? 'admin' : 'system',
            $actorId !== null && $actorId > 0 ? $actorId : null
        );
    }
}
