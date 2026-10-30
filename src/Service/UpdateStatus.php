<?php
// src/Service/UpdateStatus.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\UpdateChecker;

/**
 * What core knows about this plugin's next version, for the About
 * panel on Settings > System.
 *
 * Deliberately channel-blind. Core decides where an update comes
 * from by the host in the Update URI header: wordpress.org for the
 * free build, our own hostname filter for the paid one. This class
 * only reads back what core filed in the update_plugins transient
 * and links to core's own upgrader, so it ships unchanged in both
 * builds and never speaks to the Worker itself.
 *
 * UpdateChecker is the one paid-only class it names, and only
 * behind class_exists(), because the free build strips that file.
 */
final class UpdateStatus
{
    /**
     * The panel's view of the current state.
     *
     * @return array{
     *     installed: string,
     *     available: string,
     *     hasUpdate: bool,
     *     canUpdate: bool,
     *     updateUrl: string,
     *     detailsUrl: string,
     *     checkedAt: string,
     *     statusState: string,
     *     statusLabel: string
     * }
     */
    public static function current(): array
    {
        $file      = plugin_basename(TSSG_WORKS_PLUGIN_FILE);
        $transient = get_site_transient('update_plugins');
        $row       = null;
        $checked   = 0;

        if (is_object($transient)) {
            $checked = (int) ($transient->last_checked ?? 0);

            if (isset($transient->response[$file]) && is_object($transient->response[$file])) {
                $row = $transient->response[$file];
            }
        }

        $available = $row !== null ? trim((string) ($row->new_version ?? '')) : '';
        $hasUpdate = $available !== ''
            && version_compare($available, TSSG_WORKS_VERSION, '>');
        $canUpdate = current_user_can('update_plugins');

        // Core's own upgrade screen, nonced the way the plugins
        // list nonces it. Built with add_query_arg rather than
        // wp_nonce_url so the string is a plain URL the JS can
        // drop straight into an href.
        $updateUrl = '';

        if ($canUpdate) {
            $updateUrl = add_query_arg([
                'action'   => 'upgrade-plugin',
                'plugin'   => $file,
                '_wpnonce' => wp_create_nonce('upgrade-plugin_' . $file),
            ], self_admin_url('update.php'));
        }

        // The version-details page answers for whichever slug the
        // channel offered, so the slug comes from the row, not
        // from a constant. plugin-install.php is behind the
        // install cap, not the update cap.
        $detailsUrl = '';
        $slug       = $row !== null ? trim((string) ($row->slug ?? '')) : '';

        if ($hasUpdate && $slug !== '' && current_user_can('install_plugins')) {
            $detailsUrl = add_query_arg([
                'tab'    => 'plugin-information',
                'plugin' => $slug,
            ], self_admin_url('plugin-install.php'));
        }

        if ($hasUpdate) {
            $state = 'warning';
            $label = 'Update available';
        } elseif ($checked === 0) {
            $state = 'idle';
            $label = 'Not checked yet';
        } else {
            $state = 'ok';
            $label = 'Up to date';
        }

        return [
            'installed'   => TSSG_WORKS_VERSION,
            'available'   => $hasUpdate ? $available : '',
            'hasUpdate'   => $hasUpdate,
            'canUpdate'   => $canUpdate,
            'updateUrl'   => $updateUrl,
            'detailsUrl'  => $detailsUrl,
            'checkedAt'   => $checked > 0 ? human_time_diff($checked) . ' ago' : '',
            'statusState' => $state,
            'statusLabel' => $label,
        ];
    }

    /**
     * Force a fresh check and return the new state. This is the
     * documented wp-cli one-liner in code: forget the checker's
     * cached answer, forget core's, and let core ask again.
     * Core only re-runs the hostname filter when it refreshes,
     * which is why the site transient has to go too.
     */
    public static function refresh(): array
    {
        if (class_exists(UpdateChecker::class)) {
            delete_transient(UpdateChecker::TRANSIENT);
        }

        delete_site_transient('update_plugins');
        wp_update_plugins();

        return self::current();
    }
}
