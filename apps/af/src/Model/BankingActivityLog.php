<?php
// src/Model/BankingActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ActivityLog;

/**
 * Banking-scoped activity log: the rows logged against an account, a
 * statement, a line, a rule, a format or a reconciliation, as
 * AfApp::activityScopes() lists the classes (modules/banking.md 8).
 * Every entry the engine posts for a line stays
 * LedgerActivityLog::ACTION_POSTED against the entry with the line in
 * its meta; the rows here say what the person did, with the counts an
 * import answered, the decision a confirmation took and the reason a
 * reconciliation was reopened. A rule's application is not a row: the
 * line's rule_id is the record.
 */
class BankingActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_ACCOUNT_CREATED          = 'account_created';
    public const ACTION_ACCOUNT_EDITED           = 'account_edited';
    public const ACTION_ACCOUNT_ARCHIVED         = 'account_archived';
    public const ACTION_ACCOUNT_RESTORED         = 'account_restored';
    public const ACTION_SOURCE_SAVED             = 'source_saved';
    public const ACTION_IMPORTED                 = 'imported';
    public const ACTION_PULLED                   = 'pulled';
    public const ACTION_PULL_FAILED              = 'pull_failed';
    public const ACTION_FORMAT_SAVED             = 'format_saved';
    public const ACTION_FORMAT_DELETED           = 'format_deleted';
    public const ACTION_LINE_CONFIRMED           = 'line_confirmed';
    public const ACTION_LINE_EXCLUDED            = 'line_excluded';
    public const ACTION_LINE_UNDONE              = 'line_undone';
    public const ACTION_BULK_CONFIRMED           = 'bulk_confirmed';
    public const ACTION_RULE_CREATED             = 'rule_created';
    public const ACTION_RULE_EDITED              = 'rule_edited';
    public const ACTION_RULE_TOGGLED             = 'rule_toggled';
    public const ACTION_RULE_DELETED             = 'rule_deleted';
    public const ACTION_TRANSFER_RECORDED        = 'transfer_recorded';
    public const ACTION_RECONCILED               = 'reconciled';
    public const ACTION_RECONCILIATION_REOPENED  = 'reconciliation_reopened';

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_ACCOUNT_CREATED         => 'Account created',
                self::ACTION_ACCOUNT_EDITED          => 'Account edited',
                self::ACTION_ACCOUNT_ARCHIVED        => 'Account archived',
                self::ACTION_ACCOUNT_RESTORED        => 'Account restored',
                self::ACTION_SOURCE_SAVED            => 'Source saved',
                self::ACTION_IMPORTED                => 'Statement imported',
                self::ACTION_PULLED                  => 'Lines pulled',
                self::ACTION_PULL_FAILED             => 'Pull failed',
                self::ACTION_FORMAT_SAVED            => 'Import format saved',
                self::ACTION_FORMAT_DELETED          => 'Import format deleted',
                self::ACTION_LINE_CONFIRMED          => 'Line confirmed',
                self::ACTION_LINE_EXCLUDED           => 'Line excluded',
                self::ACTION_LINE_UNDONE             => 'Line undone',
                self::ACTION_BULK_CONFIRMED          => 'Lines confirmed in bulk',
                self::ACTION_RULE_CREATED            => 'Rule created',
                self::ACTION_RULE_EDITED             => 'Rule edited',
                self::ACTION_RULE_TOGGLED            => 'Rule activated or deactivated',
                self::ACTION_RULE_DELETED            => 'Rule deleted',
                self::ACTION_TRANSFER_RECORDED       => 'Transfer recorded',
                self::ACTION_RECONCILED              => 'Reconciled',
                self::ACTION_RECONCILIATION_REOPENED => 'Reconciliation reopened',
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
     * given, the system otherwise (the nightly pull, the walk).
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
