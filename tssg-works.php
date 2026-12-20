<?php
/**
 * Plugin Name:       The Solo Software Group Works
 * Plugin URI:        https://thesolosoftwaregroup.com
 * Description:       A CRM for freelancers, contractors, and small businesses. Clients, quotes, invoices, and jobs on your own site.
 * Version:           3.1.1
 * Requires at least: 6.4
 * Requires PHP:      8.3
 * Author:            The Solo Software Group
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       the-solo-software-group-works
 *
 * @package TSSG_Works
 */

if (!defined('ABSPATH')){exit;}

// Another edition of The Solo Software Group Works may share this
// site. The wordpress.org plugin and Pro share every class name and
// constant, so two copies must never both boot on one request. A
// copy that finds the paid copy active stands down and retires
// itself; a copy loaded second stands down and, if it is the one
// being activated, undoes that. No copy ever deactivates another
// one. Nothing in this block declares a function or defines a
// constant, because it runs in whichever copy loads second as well
// as the first. The notice that explains a retirement is
// src/Bootstrap/EditionSwitch.php; what the surviving edition does
// on its first load is UpgradeRunner's job.
$tssg_works_self = plugin_basename(__FILE__);
// Edition::PAID_SLUG; both build scripts assert the two agree.
$tssg_works_pro  = 'tssg-works-pro/tssg-works.php';

if ($tssg_works_self !== $tssg_works_pro) {
    // Core's own lists of the plugins it is loading, as full paths
    // of files that exist: the network-activated ones on a
    // multisite, then the ones active on this site.
    $tssg_works_pro_path    = WP_PLUGIN_DIR . '/' . $tssg_works_pro;
    $tssg_works_pro_network = is_multisite() && function_exists('wp_get_active_network_plugins')
        && in_array($tssg_works_pro_path, wp_get_active_network_plugins(), true);
    $tssg_works_pro_active  = $tssg_works_pro_network
        || in_array($tssg_works_pro_path, wp_get_active_and_valid_plugins(), true);

    if ($tssg_works_pro_active) {
        // The paid copy is active here and carries every record, so
        // this copy stands down now and retires itself on the next
        // admin request, where deactivate_plugins() exists. A copy
        // active for the whole network under a paid copy active on one
        // site only stands down for that site and leaves the notice.
        if (is_admin()) {
            add_action('admin_init', static function () use ($tssg_works_pro_network): void {
                if (is_plugin_active_for_network(plugin_basename(__FILE__)) && !$tssg_works_pro_network) {
                    set_transient('tssg_works_edition_refused', plugin_basename(__FILE__), 5 * MINUTE_IN_SECONDS);
                    return;
                }

                deactivate_plugins(plugin_basename(__FILE__), true, is_plugin_active_for_network(plugin_basename(__FILE__)));
                set_transient('tssg_works_edition_refused', plugin_basename(__FILE__), 5 * MINUTE_IN_SECONDS);
            }, 1);
        }

        return;
    }

    if (defined('TSSG_WORKS_VERSION')) {
        // Another copy of this edition is already loaded (or a paid
        // copy in a folder this file does not know). This copy does
        // nothing. If it is the one being activated right now, undo
        // that once core has written the option (activated_plugin
        // fires after the write, so the deactivation sticks) and leave
        // a note for the Plugins screen.
        add_action('activated_plugin', static function (string $plugin): void {
            if ($plugin !== plugin_basename(__FILE__)) {
                return;
            }

            deactivate_plugins(plugin_basename(__FILE__), true, is_plugin_active_for_network(plugin_basename(__FILE__)));
            set_transient('tssg_works_edition_refused', plugin_basename(__FILE__), 5 * MINUTE_IN_SECONDS);
        });

        return;
    }
} elseif (defined('TSSG_WORKS_VERSION')) {
    // The paid copy, loaded after the free copy on the request that
    // activates it. It stands down for this request; on the next one
    // the free copy sees it active and retires itself, and Pro boots.
    return;
}

// The WordPress.org build. See src/Bootstrap/Edition.php.
define('TSSG_WORKS_EDITION', 'free');

define( 'TSSG_WORKS_VERSION', '3.1.1' );
define( 'TSSG_WORKS_PLUGIN_FILE', __FILE__ );
define( 'TSSG_WORKS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TSSG_WORKS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/vendor/autoload.php'; // autoloader
require_once __DIR__ . '/bootstrap-blade.php'; // blade
require_once __DIR__ . '/src/Bootstrap/TSSGWorks.php';  // boot

\TSSG\Works\Bootstrap\TSSGWorks::instance();    // boot
