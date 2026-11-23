<?php
// src/Model/InvoiceActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\ActivityLog;

/**
 * Invoice-scoped activity log: the rows logged against an invoice,
 * as CrmApp::activityScopes() lists the classes.
 */
class InvoiceActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_CREATED              = 'created';
    public const ACTION_CREATED_FROM         = 'created_from';
    public const ACTION_DEPOSIT_CREATED      = 'deposit_created';
    public const ACTION_LINE_ITEMS_IMPORTED  = 'line_items_imported';
    public const ACTION_EDITED               = 'edited';
    public const ACTION_SENT                 = 'sent';
    public const ACTION_MARKED_SENT          = 'marked_sent';
    public const ACTION_RESENT               = 'resent';
    public const ACTION_VIEWED               = 'viewed';
    public const ACTION_PAYMENT_RECEIVED     = 'payment_received';
    public const ACTION_PAYMENT_MANUAL       = 'payment_manual';
    public const ACTION_PAID_IN_FULL         = 'paid_in_full';
    public const ACTION_DEPOSIT_APPLIED      = 'deposit_applied';
    public const ACTION_DEPOSIT_ALLOCATED    = 'deposit_allocated';
    public const ACTION_DEPOSIT_MOVED        = 'deposit_moved';
    public const ACTION_REOPENED             = 'reopened';
    public const ACTION_CREDIT_APPLIED       = 'credit_applied';
    public const ACTION_CREDIT_CREATED       = 'credit_created';
    public const ACTION_CREDIT_VOIDED        = 'credit_voided';
    public const ACTION_CREDIT_REMOVED       = 'credit_removed';
    public const ACTION_CREDIT_DRAWN         = 'credit_drawn';
    public const ACTION_STRIPE_UNRECORDED    = 'stripe_unrecorded';
    public const ACTION_OVERDUE              = 'overdue';
    public const ACTION_LATE_FEE_APPLIED     = 'late_fee_applied';
    public const ACTION_ADJUSTED             = 'adjusted';
    public const ACTION_PROMO_APPLIED        = 'promo_applied';
    public const ACTION_PROMO_REMOVED        = 'promo_removed';
    public const ACTION_REFUND_REQUESTED     = 'refund_requested';
    public const ACTION_REFUND_APPROVED      = 'refund_approved';
    public const ACTION_REFUND_DENIED        = 'refund_denied';
    public const ACTION_REFUND_PROCESSED     = 'refund_processed';
    public const ACTION_CANCELLED            = 'cancelled';
    public const ACTION_SUPERSEDED           = 'superseded';
    public const ACTION_CONSOLIDATED         = 'consolidated';
    public const ACTION_DUPLICATED           = 'duplicated';
    public const ACTION_CHANGE_ORDER         = 'change_order';
    public const ACTION_REMINDER_SENT        = 'reminder_sent';
    public const ACTION_RECEIPT_GENERATED    = 'receipt_generated';
    public const ACTION_RECEIPT_RESENT       = 'receipt_resent';
    public const ACTION_CARRY_FORWARD        = 'carry_forward';
    public const ACTION_CARRY_FORWARD_PAID   = 'carry_forward_paid';
    public const ACTION_FREQUENCY_CHANGED    = 'frequency_changed';
    public const ACTION_REFUND_MANUAL        = 'refund_manual';
    public const ACTION_OVERPAYMENT_REFUND   = 'overpayment_refund';
    public const ACTION_RECURRING_GENERATED  = 'recurring_generated';
    public const ACTION_RECURRING_SKIPPED    = 'recurring_skipped';
    public const ACTION_RECURRING_DISABLED   = 'recurring_disabled';
    public const ACTION_PAYMENTS_TRANSFERRED = 'payments_transferred';
    public const ACTION_SEND_FAILED          = 'send_failed';
    public const ACTION_BROUGHT_IN           = 'brought_in';
    public const ACTION_CHASE_RELEASED       = 'chase_released';

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_CREATED              => 'Created',
                self::ACTION_CREATED_FROM         => 'From Proposal',
                self::ACTION_DEPOSIT_CREATED      => 'Deposit Created',
                self::ACTION_LINE_ITEMS_IMPORTED  => 'Items Imported',
                self::ACTION_EDITED               => 'Edited',
                self::ACTION_SENT                 => 'Sent',
                self::ACTION_MARKED_SENT          => 'Marked as Sent',
                self::ACTION_RESENT               => 'Resent',
                self::ACTION_VIEWED               => 'Viewed',
                self::ACTION_PAYMENT_RECEIVED     => 'Payment Received',
                self::ACTION_PAYMENT_MANUAL       => 'Manual Payment',
                self::ACTION_PAID_IN_FULL         => 'Paid in Full',
                self::ACTION_DEPOSIT_APPLIED      => 'Deposit Applied',
                self::ACTION_DEPOSIT_ALLOCATED    => 'Deposit Allocated',
                self::ACTION_DEPOSIT_MOVED        => 'Deposit Moved',
                self::ACTION_REOPENED             => 'Reopened',
                self::ACTION_CREDIT_APPLIED       => 'Credit Applied',
                self::ACTION_CREDIT_CREATED       => 'Credit Created',
                self::ACTION_CREDIT_VOIDED        => 'Credit Voided',
                self::ACTION_CREDIT_REMOVED       => 'Credit Removed',
                self::ACTION_CREDIT_DRAWN         => 'Credit On Account Used',
                self::ACTION_STRIPE_UNRECORDED    => 'Stripe Payment Not Recorded',
                self::ACTION_OVERDUE              => 'Overdue',
                self::ACTION_LATE_FEE_APPLIED     => 'Late Fee',
                self::ACTION_ADJUSTED             => 'Adjusted',
                self::ACTION_PROMO_APPLIED        => 'Promo Applied',
                self::ACTION_PROMO_REMOVED        => 'Promo Removed',
                self::ACTION_REFUND_REQUESTED     => 'Refund Requested',
                self::ACTION_REFUND_APPROVED      => 'Refund Approved',
                self::ACTION_REFUND_DENIED        => 'Refund Denied',
                self::ACTION_REFUND_PROCESSED     => 'Refund Processed',
                self::ACTION_CANCELLED            => 'Cancelled',
                self::ACTION_SUPERSEDED           => 'Superseded',
                self::ACTION_CONSOLIDATED         => 'Consolidated',
                self::ACTION_DUPLICATED           => 'Duplicated',
                self::ACTION_CHANGE_ORDER         => 'Change Order',
                self::ACTION_REMINDER_SENT        => 'Reminder Sent',
                self::ACTION_RECEIPT_GENERATED    => 'Receipt Generated',
                self::ACTION_RECEIPT_RESENT       => 'Receipt Resent',
                self::ACTION_CARRY_FORWARD        => 'Carry Forward',
                self::ACTION_CARRY_FORWARD_PAID   => 'Carry Forward Paid',
                self::ACTION_FREQUENCY_CHANGED    => 'Frequency Changed',
                self::ACTION_REFUND_MANUAL        => 'Manual Refund',
                self::ACTION_OVERPAYMENT_REFUND   => 'Overpayment Refund',
                self::ACTION_RECURRING_GENERATED  => 'Recurring Generated',
                self::ACTION_RECURRING_SKIPPED    => 'Recurring Skipped',
                self::ACTION_RECURRING_DISABLED   => 'Recurring Disabled',
                self::ACTION_PAYMENTS_TRANSFERRED => 'Payments Transferred',
                self::ACTION_SEND_FAILED          => 'Send Failed',
                self::ACTION_BROUGHT_IN           => 'Imported',
                self::ACTION_CHASE_RELEASED       => 'Reminders Turned On',
            ],
            default => [],
        };
    }
}
