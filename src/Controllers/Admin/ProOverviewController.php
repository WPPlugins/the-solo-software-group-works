<?php
// src/Controllers/Admin/ProOverviewController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Edition;
use TSSG\Works\Controllers\Admin\Abstract\AbstractController;
use TSSG\Works\Utils\Vendor;

/**
 * The one Pro page on a build that does not carry the paid modules.
 *
 * On the wordpress.org build the paid controller files are gone, so
 * nothing would answer their slugs and WordPress would show "you
 * are not allowed to access this page" to anyone holding an old
 * bookmark. register() fills that gap, and fills it with one page
 * rather than eight: every stub slug renders the same Pro overview.
 * The dashboard's Pro card and the Plugins row link lead to it, and
 * with this page that is the whole upsell surface of the free
 * plugin; the nav bar carries no Pro entry.
 *
 * Presence is the test rather than the edition constant, so a paid
 * checkout running with TSSG_WORKS_EDITION set (the free preview)
 * still renders module pages through the real controllers. The
 * per-module locked page a paid install shows on a lapsed license
 * lives in LicenseLockedPage, which the free build strips.
 */
final class ProOverviewController
{
    /** Slug of the one Pro page on the free build. */
    public const PRO_SLUG = 'tssg-pro';

    /**
     * slug => [feature, the controller that owns the slug when
     * shipped, capability], core's one row; each installed app's
     * lockedPages() adds its own through stubs(). Capabilities
     * mirror the nav and model tiers the real controllers declare.
     * Only slugs that kept code can still link to belong here.
     *
     * @var array<string, array{0: string, 1: class-string, 2: string}>
     */
    private const STUBS = [
        'tssg-message-mms' => [Access::FEATURE_SMS, Messaging\MmsEditController::class, Access::CAP_ADMIN],
    ];

    public static function register(): void
    {
        if (!self::stripped()) {
            return;
        }

        add_submenu_page(
            AbstractController::HIDDEN_PARENT,
            Edition::proName(),
            '',
            Access::CAP_ADMIN,
            self::PRO_SLUG,
            [self::class, 'renderOverview']
        );

        foreach (self::stubs() as $slug => [$feature, $controller, $capability]) {
            if (class_exists($controller)) {
                continue;
            }

            add_submenu_page(
                AbstractController::HIDDEN_PARENT,
                Access::featureTitle($feature),
                '',
                $capability,
                $slug,
                [self::class, 'renderOverview']
            );
        }
    }

    /**
     * Whether this build lacks the paid modules: true on the
     * wordpress.org build, false on any paid checkout, whatever
     * its license says. Memoized because the nav, the tiles, and
     * every Add New menu ask.
     */
    public static function stripped(): bool
    {
        static $stripped = null;

        if ($stripped !== null) {
            return $stripped;
        }

        foreach (self::stubs() as [, $controller]) {
            if (!class_exists($controller)) {
                return $stripped = true;
            }
        }

        return $stripped = false;
    }

    /**
     * Core's stub rows and each installed app's, built once.
     *
     * @return array<string, array{0: string, 1: class-string, 2: string}>
     */
    private static function stubs(): array
    {
        static $stubs = null;

        return $stubs ??= Apps::merged('lockedPages', self::STUBS);
    }

    /**
     * Whether this build answers the slug with the Pro page rather
     * than a real controller. Enqueue asks so such a page loads
     * only the global stack, not a module's editor bundle; the Add
     * New menus ask so they drop the option instead of locking it.
     */
    public static function handles(string $slug): bool
    {
        if ($slug === self::PRO_SLUG) {
            return self::stripped();
        }

        $stubs = self::stubs();

        if (!isset($stubs[$slug])) {
            return false;
        }

        return !class_exists($stubs[$slug][1]);
    }

    /** URL of the Pro page. */
    public static function proUrl(): string
    {
        return admin_url('admin.php?page=' . self::PRO_SLUG);
    }

    /**
     * The one Pro page: what the paid plugin adds, where to buy it,
     * and the three steps that follow a purchase.
     */
    public static function renderOverview(): void
    {
        // The page is registered under this capability and core
        // refuses the request before this runs; the check is restated
        // here, where the request is read.
        if (!current_user_can(Access::CAP_ADMIN)) {
            wp_die('You do not have permission to access this page.', 'Access denied', ['response' => 403]);
        }

        tssg_works_display_view('admin.partials.pro-overview', [
            'pageTitle'  => Edition::proName(),
            'state'      => 'free',
            'features'   => Access::features(),
            'upgradeUrl'  => Vendor::PRICING_URL,
            'downloadUrl' => Vendor::DOWNLOAD_URL,
            'uploadUrl'   => admin_url('plugin-install.php?tab=upload'),
        ]);
    }
}
