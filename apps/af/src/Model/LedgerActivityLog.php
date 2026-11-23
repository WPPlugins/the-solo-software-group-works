<?php
// src/Model/LedgerActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ActivityLog;

/**
 * Ledger-scoped activity log: the rows logged against an account, a
 * journal entry or a period, as AfApp::activityScopes() lists the
 * classes (modules/ledger.md 8). Every post by the engine is recorded
 * with the system actor and the source's revision in meta; every
 * action a person takes with the person.
 */
class LedgerActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_POSTED           = 'posted';
    public const ACTION_REVERSED         = 'reversed';
    public const ACTION_MANUAL_POSTED    = 'manual_posted';
    public const ACTION_OPENING_POSTED   = 'opening_posted';
    public const ACTION_CLOSING_POSTED   = 'closing_posted';
    public const ACTION_YEAR_REOPENED    = 'year_reopened';
    public const ACTION_LOCK_MOVED       = 'lock_moved';
    public const ACTION_ACCOUNT_CREATED  = 'account_created';
    public const ACTION_ACCOUNT_EDITED   = 'account_edited';
    public const ACTION_ACCOUNT_ARCHIVED = 'account_archived';
    public const ACTION_ACCOUNT_RESTORED = 'account_restored';
    public const ACTION_PRESET_APPLIED   = 'preset_applied';
    public const ACTION_WALK_RUN         = 'walk_run';

    /** Finish on the Books setup wizard, logged on Accounts Receivable as the starting chart is, with the start date, the chart and the currency in meta (modules/setup.md 8). */
    public const ACTION_SETUP_FINISHED = 'setup_finished';

    /** A saved Schedule C review, kept on the fiscal year's last period with its notes in meta (modules/taxes.md 9). */
    public const ACTION_SCHEDULE_C_REVIEWED = 'schedule_c_reviewed';

    /** The account a Library item posts to was set or cleared, logged on the account with the item in meta (modules/reports.md 8). */
    public const ACTION_ITEM_ACCOUNT_SET = 'item_account_set';

    /** The accountant package was taken, logged on the month its period ends in with the range, the basis and the files in meta (modules/reports.md 8). */
    public const ACTION_PACKAGE_DOWNLOADED = 'package_downloaded';

    /** A saved handoff note, kept on the month its range ends in with the note in meta (modules/reports.md 8). */
    public const ACTION_HANDOFF_SAVED = 'handoff_saved';

    /** One run of a Books card of the move, logged on Accounts Receivable as the starting chart is, with the card, the file's name and the counts in meta (modules/setup.md 8). */
    public const ACTION_MOVE_RAN = 'move_ran';

    /** These are Works' own on the Opening balances card: the gap of each side the person called Works' own, logged on Accounts Receivable with the OK in meta (modules/setup.md 8). */
    public const ACTION_MOVE_OWNED = 'move_owned';

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_POSTED           => 'Posted',
                self::ACTION_REVERSED         => 'Reversed',
                self::ACTION_MANUAL_POSTED    => 'Manual entry posted',
                self::ACTION_OPENING_POSTED   => 'Opening balances posted',
                self::ACTION_CLOSING_POSTED   => 'Year closed',
                self::ACTION_YEAR_REOPENED    => 'Year reopened',
                self::ACTION_LOCK_MOVED       => 'Lock date moved',
                self::ACTION_ACCOUNT_CREATED  => 'Account created',
                self::ACTION_ACCOUNT_EDITED   => 'Account edited',
                self::ACTION_ACCOUNT_ARCHIVED => 'Account archived',
                self::ACTION_ACCOUNT_RESTORED => 'Account restored',
                self::ACTION_PRESET_APPLIED   => 'Starting chart applied',
                self::ACTION_WALK_RUN         => 'Posting check ran',
                self::ACTION_SETUP_FINISHED   => 'Books setup finished',
                self::ACTION_SCHEDULE_C_REVIEWED => 'Schedule C review saved',
                self::ACTION_ITEM_ACCOUNT_SET    => 'Item account set',
                self::ACTION_PACKAGE_DOWNLOADED  => 'Accountant package downloaded',
                self::ACTION_HANDOFF_SAVED       => 'Handoff note saved',
                self::ACTION_MOVE_RAN            => 'Imported from another product',
                self::ACTION_MOVE_OWNED          => 'Opening difference called Works\' own',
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
     * Record with the actor the ledger knows: the person when an id is
     * given, the system otherwise (the engine and the walk).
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
