<?php
// src/Model/ClientActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\ActivityLog;

/**
 * Client-scoped activity log: the rows logged against a client,
 * as CrmApp::activityScopes() lists the classes.
 *
 * Meeting actions share constants with JobActivityLog since
 * MeetingService dual-records job-context meeting events
 * against the client.
 */
class ClientActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_CREATED             = 'created';
    public const ACTION_UPDATED             = 'updated';
    public const ACTION_ARCHIVED            = 'archived';
    public const ACTION_RESTORED            = 'restored';
    public const ACTION_SMS_OPTIN_GRANTED   = 'sms_optin_granted';
    public const ACTION_SMS_OPTIN_REVOKED   = 'sms_optin_revoked';
    public const ACTION_SMS_OPTIN_REQUESTED       = 'sms_optin_requested';
    public const ACTION_SMS_OPTIN_LINK_GENERATED  = 'sms_optin_link_generated';
    public const ACTION_MARKETING_OPTIN_REQUESTED = 'marketing_optin_requested';
    public const ACTION_MARKETING_OPTIN_GRANTED   = 'marketing_optin_granted';
    public const ACTION_MARKETING_OPTIN_REVOKED   = 'marketing_optin_revoked';
    public const ACTION_INBOUND_SMS               = 'inbound_sms';
    public const ACTION_WELCOME_SENT              = 'welcome_sent';
    public const ACTION_EMAIL_BOUNCED             = 'email_bounced';
    public const ACTION_EMAIL_TRIED_AGAIN         = 'email_tried_again';
    public const ACTION_SAVED_FROM_EMAIL          = 'saved_from_email';
    public const ACTION_PHOTOS_FROM_EMAIL         = 'photos_from_email';

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_CREATED             => 'Created',
                self::ACTION_UPDATED             => 'Updated',
                self::ACTION_ARCHIVED            => 'Archived',
                self::ACTION_RESTORED            => 'Restored',
                self::ACTION_SMS_OPTIN_GRANTED   => 'SMS Opt-In Granted',
                self::ACTION_SMS_OPTIN_REVOKED   => 'SMS Opt-Out',
                self::ACTION_SMS_OPTIN_REQUESTED       => 'SMS Opt-In Requested',
                self::ACTION_SMS_OPTIN_LINK_GENERATED  => 'SMS Opt-In Link Generated',
                self::ACTION_MARKETING_OPTIN_REQUESTED => 'Marketing Opt-In Requested',
                self::ACTION_MARKETING_OPTIN_GRANTED   => 'Marketing Opt-In Granted',
                self::ACTION_MARKETING_OPTIN_REVOKED   => 'Marketing Opt-Out',
                self::ACTION_INBOUND_SMS               => 'Inbound SMS',
                self::ACTION_WELCOME_SENT              => 'Welcome Sent',
                self::ACTION_EMAIL_BOUNCED             => 'Email Bounced',
                self::ACTION_EMAIL_TRIED_AGAIN         => 'Email Tried Again',
                self::ACTION_SAVED_FROM_EMAIL          => 'Saved as Lead from an Email',
                self::ACTION_PHOTOS_FROM_EMAIL         => 'Photos Saved from an Email',
                JobActivityLog::ACTION_MEETING_SENT        => 'Meeting Sent',
                JobActivityLog::ACTION_MEETING_ACCEPTED    => 'Meeting Accepted',
                JobActivityLog::ACTION_MEETING_REJECTED    => 'Meeting Declined',
                JobActivityLog::ACTION_MEETING_RESCHEDULED => 'Meeting Rescheduled',
                JobActivityLog::ACTION_MEETING_CONFIRMED   => 'Meeting Confirmed',
                JobActivityLog::ACTION_MEETING_CANCELLED   => 'Meeting Cancelled',
            ],
            default => [],
        };
    }
}
