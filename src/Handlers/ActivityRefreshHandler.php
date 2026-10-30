<?php
// src/Handlers/ActivityRefreshHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Repository\ActivityLogRepository;
use TSSG\Works\Utils\FormatUtils;

/**
 * Returns rendered activity panel HTML for any allowed model: the
 * ones each installed app lists in activityRefreshModels() (core
 * has none of its own). Called by JS after actions that stay on
 * the same page (send, resend, etc.) to refresh the sidebar
 * timeline.
 */
final class ActivityRefreshHandler extends AbstractAjaxHandler
{
    /** Core's models allowed to refresh activity via AJAX: none. */
    private const ALLOWED = [];
    
    protected static function nonceAction(): string
    {
        return 'tssg_activity_refresh';
    }

    /** Tier follows the posted activity model's module. */
    protected static function capability(): string
    {
        return self::capabilityFromPostedModel();
    }

    protected static function actions(): array
    {
        return ['tssg_activity_refresh' => 'handle'];
    }

    public static function handle(): array
    {
        $modelClass = self::requireModelClass();
        $modelId    = self::requireInt('model_id');

        if (!in_array($modelClass, self::allowed(), true)) {
            throw new AjaxException('Activity refresh not supported for this model.');
        }

        $repo    = new ActivityLogRepository();
        $entries = $repo->findForModelPaginated($modelClass, $modelId, 10);

        $html = tssg_works_render_view('admin.components.activity-panel', [
            'activity'        => $entries,
            'emptyText'       => 'No activity yet',
            'modelClass'      => $modelClass,
            'modelId'         => $modelId,
            'formatEventDate' => fn(string $d): string => FormatUtils::date($d, 'M j, g:i A'),
        ]);

        return ['html' => $html];
    }

    /** @return list<class-string> core's models, then each installed app's, built once */
    private static function allowed(): array
    {
        static $allowed = null;

        return $allowed ??= Apps::merged('activityRefreshModels', self::ALLOWED);
    }
}
