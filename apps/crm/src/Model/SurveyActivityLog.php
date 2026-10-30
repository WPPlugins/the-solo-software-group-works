<?php
// src/Model/SurveyActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\ActivityLog;

/**
 * Survey-scoped activity log: the rows logged against a survey,
 * its questions and its responses in one combined feed, as
 * CrmApp::activityScopes() lists the classes.
 */
class SurveyActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_CREATED          = 'created';
    public const ACTION_SET_DEFAULT      = 'set_default';
    public const ACTION_CLEARED_DEFAULT  = 'cleared_default';
    public const ACTION_QUESTION_ADDED   = 'question_added';
    public const ACTION_QUESTION_EDITED  = 'question_edited';
    public const ACTION_QUESTION_DELETED = 'question_deleted';
    public const ACTION_SETTINGS_CHANGED = 'settings_changed';
    public const ACTION_REQUESTED        = 'requested';
    public const ACTION_SUBMITTED        = 'submitted';
    public const ACTION_EXPIRED          = 'expired';
    public const ACTION_CODE_ISSUED      = 'code_issued';
    public const ACTION_CTA_FOLLOWED     = 'cta_followed';

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_CREATED          => 'Survey Created',
                self::ACTION_SET_DEFAULT      => 'Set as Default',
                self::ACTION_CLEARED_DEFAULT  => 'Cleared Default',
                self::ACTION_QUESTION_ADDED   => 'Question Added',
                self::ACTION_QUESTION_EDITED  => 'Question Edited',
                self::ACTION_QUESTION_DELETED => 'Question Deleted',
                self::ACTION_SETTINGS_CHANGED => 'Settings Changed',
                self::ACTION_REQUESTED        => 'Response Requested',
                self::ACTION_SUBMITTED        => 'Response Submitted',
                self::ACTION_EXPIRED          => 'Response Expired',
                self::ACTION_CODE_ISSUED      => 'Promo Code Issued',
                self::ACTION_CTA_FOLLOWED     => 'Testimonial CTA Followed',
            ],
            default => [],
        };
    }
}
