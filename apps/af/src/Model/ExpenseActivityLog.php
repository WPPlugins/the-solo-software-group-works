<?php
// src/Model/ExpenseActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ActivityLog;

/**
 * Expenses-scoped activity log: the rows logged against an expense, a
 * bill, a payment, a credit, a trip, an inbox item or a mileage rate,
 * as AfApp::activityScopes() lists the classes (modules/expenses.md
 * 8). Every post by the engine stays LedgerActivityLog::ACTION_POSTED
 * against the entry with the source in its meta; the document's own
 * row here says what the person did, the created row carrying the
 * source and an edited row the old and new values.
 */
class ExpenseActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_EDITED              = 'edited';
    public const ACTION_TRASHED             = 'trashed';
    public const ACTION_RESTORED            = 'restored';
    public const ACTION_BILL_VOIDED         = 'bill_voided';
    public const ACTION_PAYMENT_RECORDED    = 'payment_recorded';
    public const ACTION_PAYMENT_APPLIED     = 'payment_applied';
    public const ACTION_PAYMENT_VOIDED      = 'payment_voided';
    public const ACTION_CREDIT_ISSUED       = 'credit_issued';
    public const ACTION_CREDIT_APPLIED      = 'credit_applied';
    public const ACTION_CREDIT_VOIDED       = 'credit_voided';
    public const ACTION_BILLED              = 'billed';
    public const ACTION_RELEASED            = 'released';
    public const ACTION_RECEIPT_RECEIVED    = 'receipt_received';
    public const ACTION_RECEIPT_READ        = 'receipt_read';
    public const ACTION_RECEIPT_CONFIRMED   = 'receipt_confirmed';
    public const ACTION_RECEIPT_IGNORED     = 'receipt_ignored';
    public const ACTION_RECURRING_GENERATED = 'recurring_generated';
    public const ACTION_RECURRING_SKIPPED   = 'recurring_skipped';
    public const ACTION_RECURRING_STOPPED   = 'recurring_stopped';
    public const ACTION_RATE_CHANGED        = 'rate_changed';
    public const ACTION_BROUGHT_IN          = 'brought_in';

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_CREATED             => 'Created',
                self::ACTION_EDITED              => 'Edited',
                self::ACTION_TRASHED             => 'Trashed',
                self::ACTION_RESTORED            => 'Restored',
                self::ACTION_BILL_VOIDED         => 'Bill voided',
                self::ACTION_PAYMENT_RECORDED    => 'Payment recorded',
                self::ACTION_PAYMENT_APPLIED     => 'Payment applied',
                self::ACTION_PAYMENT_VOIDED      => 'Payment voided',
                self::ACTION_CREDIT_ISSUED       => 'Vendor credit issued',
                self::ACTION_CREDIT_APPLIED      => 'Vendor credit applied',
                self::ACTION_CREDIT_VOIDED       => 'Vendor credit voided',
                self::ACTION_BILLED              => 'Billed',
                self::ACTION_RELEASED            => 'Released from the invoice',
                self::ACTION_RECEIPT_RECEIVED    => 'Receipt received',
                self::ACTION_RECEIPT_READ        => 'Receipt read',
                self::ACTION_RECEIPT_CONFIRMED   => 'Receipt confirmed',
                self::ACTION_RECEIPT_IGNORED     => 'Receipt ignored',
                self::ACTION_RECURRING_GENERATED => 'Generated from a repeat',
                self::ACTION_RECURRING_SKIPPED   => 'Repeat skipped',
                self::ACTION_RECURRING_STOPPED   => 'Repeat stopped',
                self::ACTION_RATE_CHANGED        => 'Mileage rate changed',
                self::ACTION_BROUGHT_IN          => 'Imported from another product',
            ],
            default => [],
        };
    }

    /** The badge on a row reads as the filter does, never the action key humanised. */
    public function actionLabel(): string
    {
        return self::getFilterOptions('action')[(string) ($this->action ?? '')] ?? parent::actionLabel();
    }

    /** Record with the person when an id is given, the system otherwise (the walk, a seed, a task). */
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
