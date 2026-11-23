<?php
// src/Model/TaxActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ActivityLog;

/**
 * Taxes-scoped activity log: the rows logged against an agency, a
 * rate or a filing period, as AfApp::activityScopes() lists the
 * classes (modules/taxes.md 8). A part is logged against its rate,
 * since a part has no page of its own. Every entry the engine posts
 * stays LedgerActivityLog::ACTION_POSTED against the entry; the rows
 * here say what the person did: the percentage that changed and the
 * day, the figures a filing froze, the account a payment left and the
 * difference, the reason a period was reopened. A 1099 export is
 * logged on each exported vendor's own trail, never here.
 */
class TaxActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_AGENCY_CREATED  = 'agency_created';
    public const ACTION_AGENCY_EDITED   = 'agency_edited';
    public const ACTION_AGENCY_ARCHIVED = 'agency_archived';
    public const ACTION_AGENCY_RESTORED = 'agency_restored';
    public const ACTION_RATE_CREATED    = 'rate_created';
    public const ACTION_RATE_RENAMED    = 'rate_renamed';
    public const ACTION_RATE_DEFAULT    = 'rate_default';
    public const ACTION_RATE_ARCHIVED   = 'rate_archived';
    public const ACTION_RATE_RESTORED   = 'rate_restored';
    public const ACTION_PART_ADDED      = 'part_added';
    public const ACTION_PART_CHANGED    = 'part_changed';
    public const ACTION_PART_ENDED      = 'part_ended';
    public const ACTION_PART_REMOVED    = 'part_removed';
    public const ACTION_PERIOD_FILED    = 'period_filed';
    public const ACTION_PERIOD_PAID     = 'period_paid';
    public const ACTION_PAYMENT_UNDONE  = 'payment_undone';
    public const ACTION_PERIOD_REOPENED = 'period_reopened';
    public const ACTION_ASSIGNED        = 'assigned';

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_AGENCY_CREATED  => 'Agency created',
                self::ACTION_AGENCY_EDITED   => 'Agency edited',
                self::ACTION_AGENCY_ARCHIVED => 'Agency archived',
                self::ACTION_AGENCY_RESTORED => 'Agency restored',
                self::ACTION_RATE_CREATED    => 'Rate created',
                self::ACTION_RATE_RENAMED    => 'Rate renamed',
                self::ACTION_RATE_DEFAULT    => 'Default rate changed',
                self::ACTION_RATE_ARCHIVED   => 'Rate archived',
                self::ACTION_RATE_RESTORED   => 'Rate restored',
                self::ACTION_PART_ADDED      => 'Part added',
                self::ACTION_PART_CHANGED    => 'Percentage changed',
                self::ACTION_PART_ENDED      => 'Part ended',
                self::ACTION_PART_REMOVED    => 'Part removed',
                self::ACTION_PERIOD_FILED    => 'Period filed',
                self::ACTION_PERIOD_PAID     => 'Payment recorded',
                self::ACTION_PAYMENT_UNDONE  => 'Payment undone',
                self::ACTION_PERIOD_REOPENED => 'Period reopened',
                self::ACTION_ASSIGNED        => 'Tax assigned',
            ],
            default => [],
        };
    }

    /** The badge on a row reads as the filter does, never the action key humanised. */
    public function actionLabel(): string
    {
        return self::getFilterOptions('action')[(string) ($this->action ?? '')] ?? parent::actionLabel();
    }

    /**
     * Record with the actor the module knows: the person when an id is
     * given, the system otherwise (the daily refresh, the setup's
     * Assign run by a task).
     */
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
