<?php
// src/Handlers/UpdateHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Service\UpdateStatus;

/**
 * Check for updates, from the About panel on Settings > System.
 *
 * One action. It clears the cached answers and lets core ask its
 * channel again, then returns the full UpdateStatus payload so
 * about-actions.js repaints the panel in place. The update itself
 * is never run from here: the panel's Update button is a link to
 * core's own upgrade screen.
 *
 * Forcing a site-wide plugin check is an updater-level action, so
 * the WP update_plugins capability is required on top of the CRM
 * admin tier the handler map grants.
 */
final class UpdateHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_update';
    }

    protected static function actions(): array
    {
        return [
            'tssg_update_check' => 'check',
        ];
    }

    public static function check(): array
    {
        if (!current_user_can('update_plugins')) {
            throw new AjaxException('Only a user who can update plugins can check for updates.', 403);
        }

        $status = UpdateStatus::refresh();

        $status['message'] = $status['hasUpdate']
            ? 'Version ' . $status['available'] . ' is available.'
            : 'You are on the latest version.';

        return $status;
    }
}
