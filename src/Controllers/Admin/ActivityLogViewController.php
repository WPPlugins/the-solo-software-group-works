<?php
// src/Controllers/Admin/ActivityLogViewController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Controllers\Admin\Abstract\AbstractViewController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\ActivityLog;

/**
 * Read-only view for a single activity log entry.
 *
 * Back link returns to the referring activity list page,
 * resolved from the ?back= query param.
 */
class ActivityLogViewController extends AbstractViewController
{
    protected function modelClass(): string
    {
        return ActivityLog::class;
    }

    /**
     * The page opens at the core tier, the lowest any scoped
     * activity list that links here opens at, and each entry then
     * answers for itself (gatesRecordAccess()).
     */
    protected function capability(): string
    {
        return Access::CAP_CORE;
    }

    /**
     * One page shows every module's entries, so the entry decides
     * who reads it: ActivityLog::canActOn() asks the tier and the
     * app of the scoped log its record belongs to, the same question
     * that log's own page asks. The base answers a refusal as a real
     * 403 on admin_init, in the words it uses for a missing id, so
     * entry ids cannot be probed. Until pass 5 this page asked the
     * core tier and nothing else.
     */
    protected function gatesRecordAccess(): bool
    {
        return true;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.logs.activity-log-view';
    }

    protected function pageTitle(): string
    {
        return 'Activity Details';
    }

    protected function menuTitle(): string
    {
        return '';
    }

    protected function menuSlug(): string
    {
        return 'tssg-activity-log-view';
    }

    /**
     * Core's pages that link into this view, so Back can only return
     * to one of them: the logs hub (the row partial's default) and
     * the sent log. Each installed app's activityReturnSlugs() add
     * the module lists whose activity tabs pass their own slug and
     * the module activity pages themselves (returnSlugs()).
     */
    private const RETURN_SLUGS = [
        'tssg-logs',
        'tssg-sent-log',
    ];

    protected function backSlug(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page, matched against returnSlugs()
        $slug = sanitize_key($_GET['back'] ?? '');

        return in_array($slug, self::returnSlugs(), true) ? $slug : 'tssg-logs';
    }

    /** @return list<string> core's return slugs, then each installed app's, built once */
    private static function returnSlugs(): array
    {
        static $slugs = null;

        return $slugs ??= Apps::merged('activityReturnSlugs', self::RETURN_SLUGS);
    }

    protected function modelLabel(): string
    {
        return 'Activity log';
    }
}
