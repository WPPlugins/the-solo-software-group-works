<?php
// src/Service/DashboardLayout.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\DashboardController;
use TSSG\Works\Settings\UserSettingKeys;
use TSSG\Works\Settings\UserSettings;

/**
 * The dashboard's panel registry and the order each person keeps
 * it in, one order per app (APPS.md, Dashboard).
 *
 * The registry is what the active app declares in
 * AbstractApp::dashboardPanels(), each entry built with
 * DashboardController::panel(), in the order the app sets as its
 * default, with core's calendar widget among them where the app
 * places it (DashboardController::calendar()) and first where it
 * does not. A pinned panel, Books' setup card, is drawn ahead of
 * the rest in the app's order and never moves.
 *
 * What is stored is a list of keys per app in the person's user
 * meta, written only through DashboardHandler. It is read against
 * the registry every time: a key the app no longer declares is
 * dropped, and a panel the list does not name, one a later release
 * added, takes its default place after the panel it follows in the
 * app's own order. A person who never moved anything stores
 * nothing and follows the default as it changes, and an order moved
 * back to the default is deleted for the same reason.
 *
 * A panel that draws nothing for the person today (Month end before
 * the 1st, Receipts to review with nothing waiting) is not on the
 * page to be moved, so a save names only what was drawn, and every
 * panel it leaves out keeps its place after the one it followed.
 */
final class DashboardLayout
{
    // -- The registry

    /**
     * Core's calendar widget and the app's panels, in the app's
     * default order. A string entry is a view from an app written
     * before the registry: it is read as a pinned panel, drawn ahead
     * of the rest and not moved, so a lock that pins such an app
     * still draws its dashboard.
     *
     * @param ?class-string $appClass
     * @return list<array{key: string, label: string, view: string, pinned: bool}>
     */
    public static function registry(?string $appClass): array
    {
        $panels = [];

        foreach ($appClass !== null ? $appClass::dashboardPanels() : [] as $panel) {
            $panels[] = is_string($panel)
                ? DashboardController::panel($panel, '', $panel, pinned: true)
                : $panel;
        }

        if (!in_array(DashboardController::CALENDAR, array_column($panels, 'key'), true)) {
            array_unshift($panels, DashboardController::calendar());
        }

        return $panels;
    }

    // -- Reading

    /**
     * The registry in the person's order: the pinned panels first,
     * as the app lists them, then the rest. A movable panel carries
     * its place in the default order, which Reset to default sorts
     * the page back to.
     *
     * @param list<array{key: string, label: string, view: string, pinned: bool}> $registry
     * @return list<array{key: string, label: string, view: string, pinned: bool, default: int}>
     */
    public static function arranged(string $app, array $registry, ?int $userId = null): array
    {
        $defaults = self::movableKeys($registry);
        $index    = array_flip($defaults);
        $byKey    = array_column($registry, null, 'key');
        $panels   = [];

        foreach ($registry as $panel) {
            if ($panel['pinned']) {
                $panels[] = $panel + ['default' => -1];
            }
        }

        foreach (self::place(self::stored($app, $userId), $defaults) as $key) {
            $panels[] = $byKey[$key] + ['default' => $index[$key]];
        }

        return $panels;
    }

    /**
     * Whether the person's order for this app's dashboard differs
     * from the default, read against the registry as it stands.
     *
     * @param list<array{key: string, label: string, view: string, pinned: bool}> $registry
     */
    public static function isCustom(string $app, array $registry, ?int $userId = null): bool
    {
        $defaults = self::movableKeys($registry);

        return self::place(self::stored($app, $userId), $defaults) !== $defaults;
    }

    // -- Writing

    /**
     * Keep the order of the panels the page drew, $keys top to
     * bottom, with every panel it did not draw after the one it
     * followed before. Answers whether the result differs from the
     * default; one that does not is forgotten.
     *
     * @param list<array{key: string, label: string, view: string, pinned: bool}> $registry
     * @param list<string> $keys
     */
    public static function save(string $app, array $registry, array $keys, ?int $userId = null): bool
    {
        $defaults = self::movableKeys($registry);
        $current  = self::place(self::stored($app, $userId), $defaults);
        $order    = self::place($keys, $current);
        $custom   = $order !== $defaults;

        self::write($app, $custom ? $order : null, $userId);

        return $custom;
    }

    public static function reset(string $app, ?int $userId = null): void
    {
        self::write($app, null, $userId);
    }

    // -- Internals

    /**
     * @param list<array{key: string, pinned: bool}> $registry
     * @return list<string>
     */
    private static function movableKeys(array $registry): array
    {
        return array_values(array_column(
            array_filter($registry, static fn (array $panel) => !$panel['pinned']),
            'key'
        ));
    }

    /** @return list<string> */
    private static function stored(string $app, ?int $userId): array
    {
        $all = UserSettings::get(UserSettingKeys::DASHBOARD_ORDER, [], $userId);

        return is_array($all) && is_array($all[$app] ?? null)
            ? array_values(array_filter($all[$app], 'is_string'))
            : [];
    }

    /** @param ?list<string> $order null forgets the app's order */
    private static function write(string $app, ?array $order, ?int $userId): void
    {
        $all = UserSettings::get(UserSettingKeys::DASHBOARD_ORDER, [], $userId);
        $all = is_array($all) ? $all : [];

        if ($order === null) {
            unset($all[$app]);
        } else {
            $all[$app] = $order;
        }

        if ($all === []) {
            UserSettings::delete(UserSettingKeys::DASHBOARD_ORDER, $userId);
            return;
        }

        UserSettings::set(UserSettingKeys::DASHBOARD_ORDER, $all, $userId);
    }

    /**
     * $ordered, held to the keys of $reference, with each key of
     * $reference it lacks put back after the key that comes before
     * it in $reference, or first where none does. Walking $reference
     * from the top places a run of missing keys in its own order.
     *
     * @param list<string> $ordered
     * @param list<string> $reference
     * @return list<string>
     */
    private static function place(array $ordered, array $reference): array
    {
        $result = array_values(array_unique(array_intersect($ordered, $reference)));

        foreach ($reference as $i => $key) {
            if (in_array($key, $result, true)) {
                continue;
            }

            $at = 0;

            for ($j = $i - 1; $j >= 0; $j--) {
                $before = array_search($reference[$j], $result, true);

                if ($before !== false) {
                    $at = $before + 1;
                    break;
                }
            }

            array_splice($result, $at, 0, [$key]);
        }

        return $result;
    }
}
