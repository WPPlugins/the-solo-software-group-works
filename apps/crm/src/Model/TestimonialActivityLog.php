<?php
// src/Model/TestimonialActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\ActivityLog;

/**
 * Testimonial-scoped activity log: the rows logged against a
 * testimonial, as CrmApp::activityScopes() lists the classes.
 */
class TestimonialActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_REQUESTED       = 'requested';
    public const ACTION_CREATED_VIA_CTA = 'created_via_cta';
    public const ACTION_SUBMITTED       = 'submitted';
    public const ACTION_APPROVED        = 'approved';
    public const ACTION_REJECTED        = 'rejected';
    public const ACTION_UNAPPROVED      = 'unapproved';
    public const ACTION_RECONSIDERED    = 'reconsidered';
    public const ACTION_RESENT          = 'resent';
    public const ACTION_MANUAL_CREATED  = 'manual_created';
    public const ACTION_PHOTO_ATTACHED  = 'photo_attached';
    public const ACTION_PHOTO_DETACHED  = 'photo_detached';
    public const ACTION_CODE_ISSUED     = 'code_issued';

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_REQUESTED       => 'Requested',
                self::ACTION_CREATED_VIA_CTA => 'Started from Survey',
                self::ACTION_SUBMITTED       => 'Submitted',
                self::ACTION_APPROVED        => 'Approved',
                self::ACTION_REJECTED        => 'Rejected',
                self::ACTION_UNAPPROVED      => 'Unapproved',
                self::ACTION_RECONSIDERED    => 'Reconsidered',
                self::ACTION_RESENT          => 'Resent',
                self::ACTION_MANUAL_CREATED  => 'Manual Created',
                self::ACTION_PHOTO_ATTACHED  => 'Photo Attached',
                self::ACTION_PHOTO_DETACHED  => 'Photo Detached',
                self::ACTION_CODE_ISSUED     => 'Promo Code Issued',
            ],
            default => [],
        };
    }
}
