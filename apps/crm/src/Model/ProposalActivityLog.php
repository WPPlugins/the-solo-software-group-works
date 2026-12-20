<?php
// src/Model/ProposalActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\ActivityLog;

/**
 * Proposal-scoped activity log: the rows logged against a proposal
 * of any type, as CrmApp::activityScopes() lists the classes.
 */
class ProposalActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_CREATED          = 'created';
    public const ACTION_SENT             = 'sent';
    public const ACTION_MARKED_SENT      = 'marked_sent';
    public const ACTION_RESENT           = 'resent';
    public const ACTION_VIEWED           = 'viewed';
    public const ACTION_ACCEPTED         = 'accepted';
    public const ACTION_REJECTED         = 'rejected';
    public const ACTION_EXPIRED          = 'expired';
    public const ACTION_REVISED          = 'revised';
    public const ACTION_ADDENDUM_CREATED = 'addendum_created';
    public const ACTION_DUPLICATED       = 'duplicated';
    public const ACTION_PROMO_APPLIED    = 'promo_applied';
    public const ACTION_PROMO_REMOVED    = 'promo_removed';
    public const ACTION_CONVERTED        = 'converted';
    public const ACTION_JOB_CREATED      = 'job_created';
    public const ACTION_PROVISIONED      = 'provisioned';
    public const ACTION_PHOTOS_FROM_EMAIL = 'photos_from_email';

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_CREATED          => 'Created',
                self::ACTION_SENT             => 'Sent',
                self::ACTION_MARKED_SENT      => 'Marked as Sent',
                self::ACTION_RESENT           => 'Resent',
                self::ACTION_VIEWED           => 'Viewed',
                self::ACTION_ACCEPTED         => 'Accepted',
                self::ACTION_REJECTED         => 'Rejected',
                self::ACTION_EXPIRED          => 'Expired',
                self::ACTION_REVISED          => 'Revised',
                self::ACTION_ADDENDUM_CREATED => 'Change Order',
                self::ACTION_DUPLICATED       => 'Duplicated',
                self::ACTION_PROMO_APPLIED    => 'Promo Applied',
                self::ACTION_PROMO_REMOVED    => 'Promo Removed',
                self::ACTION_CONVERTED        => 'Converted',
                self::ACTION_JOB_CREATED      => 'Job Created',
                self::ACTION_PROVISIONED      => 'Provisioned',
                self::ACTION_PHOTOS_FROM_EMAIL => 'Photos Saved from an Email',
            ],
            default => [],
        };
    }
}
