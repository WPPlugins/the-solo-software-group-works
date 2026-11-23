<?php
// src/Apps/Apps.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Apps;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\DefaultTaxRates;
use TSSG\Works\Contracts\TaxRates;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettingKeys;
use TSSG\Works\Settings\UserSettings;

/**
 * The one place that knows which apps exist. APPS is presence
 * tolerant like Ajax::HANDLERS: a class-string never autoloads,
 * and an app whose class the build does not carry, or whose
 * REQUIRES names an absent app, is left out and reported by
 * unmet(), so a zip composed without the CRM shows one note on
 * Settings > System instead of a fatal.
 *
 * merged() is how every closed list in core becomes open: the
 * consumer keeps its own entries as the core argument and the
 * apps' are appended in app order. active() is the app the shell
 * renders in for the signed-in person, stored per person and
 * flipped by page ownership (APPS.md). templateRoots() and
 * componentDirs() are WordPress-free, because bootstrap-blade.php
 * and the build gates read them without WordPress loaded.
 */
final class Apps
{
    private const APPS = [
        \TSSG\Works\Crm\CrmApp::class,
        \TSSG\Works\Af\AfApp::class,
    ];

    /** Core's own providers, registered after every app's so an app's wins. */
    private const DEFAULT_PROVIDERS = [
        TaxRates::class => DefaultTaxRates::class,
    ];

    /** @var ?array<string, class-string<AbstractApp>> */
    private static ?array $all = null;

    /** @var ?array<string, string> */
    private static ?array $unmet = null;

    /** @var array<string, ?object> */
    private static array $providers = [];

    private static ?string $active = null;

    // -- The installed apps

    /**
     * The installed apps, slug => class, in dependency order with
     * APPS order as the tiebreak: an app follows every app it
     * requires.
     *
     * @return array<string, class-string<AbstractApp>>
     */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $present = [];
        foreach (self::APPS as $class) {
            if (class_exists($class) && is_subclass_of($class, AbstractApp::class) && $class::SLUG !== '') {
                $present[$class::SLUG] = $class;
            }
        }

        // Each pass admits the apps whose requirements are all in
        // already, in APPS order, until nothing more fits. What is
        // left requires something absent.
        $ordered = [];
        do {
            $added = false;
            foreach ($present as $slug => $class) {
                if (isset($ordered[$slug])) {
                    continue;
                }
                if (array_diff($class::REQUIRES, array_keys($ordered)) !== []) {
                    continue;
                }
                $ordered[$slug] = $class;
                $added          = true;
            }
        } while ($added);

        self::$unmet = [];
        foreach ($present as $slug => $class) {
            if (!isset($ordered[$slug])) {
                $missing = array_diff($class::REQUIRES, array_keys($ordered));
                self::$unmet[$slug] = (string) reset($missing);
            }
        }

        return self::$all = $ordered;
    }

    public static function has(string $slug): bool
    {
        return isset(self::all()[$slug]);
    }

    /** @return ?class-string<AbstractApp> */
    public static function get(string $slug): ?string
    {
        return self::all()[$slug] ?? null;
    }

    /**
     * Apps the build carries but could not install, slug => the
     * missing requirement; shown on Settings > System.
     *
     * @return array<string, string>
     */
    public static function unmet(): array
    {
        self::all();

        return self::$unmet ?? [];
    }

    /**
     * The slugs a person may enter (Access::hasApp()), in app order.
     *
     * @return list<string>
     */
    public static function forUser(?int $userId = null): array
    {
        $slugs = [];
        foreach (array_keys(self::all()) as $slug) {
            if (Access::hasApp($slug, $userId)) {
                $slugs[] = $slug;
            }
        }

        return $slugs;
    }

    // -- Setup

    /**
     * The wizard an installed app names and the page it opens at, or
     * null for an app with none: no wizard, no setup key, or a
     * controller the build does not carry.
     *
     * @return ?array{slug: string, key: string, url: string}
     */
    public static function setupOf(string $slug): ?array
    {
        $app = self::get($slug);
        if ($app === null) {
            return null;
        }

        $wizard = $app::setupWizard();
        $key    = $app::setupCompletedKey();

        if ($wizard === null || $key === '' || !class_exists($wizard) || !defined($wizard . '::SLUG')) {
            return null;
        }

        return [
            'slug' => (string) $wizard::SLUG,
            'key'  => $key,
            'url'  => admin_url('admin.php?page=' . $wizard::SLUG),
        ];
    }

    /** Whether an app has a wizard that has not finished. */
    public static function needsSetup(string $slug): bool
    {
        $setup = self::setupOf($slug);

        return $setup !== null && !Settings::bool($setup['key'], false);
    }

    /**
     * Whether a Works Admin said Not now to an app's setup, which
     * stops the offer and the checklist row for everyone. The app
     * stays in the grid, and opening it starts setup all the same.
     */
    public static function setupDeclined(string $slug): bool
    {
        return Settings::bool(SettingKeys::APP_SETUP_DECLINED_PREFIX . $slug, false);
    }

    // -- Ownership

    /** @var array<string, list<string>> page slug => the apps whose pages() registered it */
    private static array $pageOwners = [];

    /**
     * AdminMenu records each page it registers for an app, as it
     * instantiates the controller anyway; ownership never builds a
     * controller a second time to ask its slug.
     */
    public static function recordPage(string $pageSlug, string $app): void
    {
        if (!in_array($app, self::$pageOwners[$pageSlug] ?? [], true)) {
            self::$pageOwners[$pageSlug][] = $app;
        }
    }

    /**
     * The apps that registered a page slug through pages() or
     * placed it through nav(), in app order; [] for a core page.
     *
     * @return list<string>
     */
    public static function ownersOf(string $pageSlug): array
    {
        $owners = self::$pageOwners[$pageSlug] ?? [];
        foreach (self::all() as $slug => $class) {
            foreach ($class::nav() as $item) {
                if (($item['slug'] ?? '') === $pageSlug) {
                    $owners[] = $slug;
                    break;
                }
            }
        }

        return array_values(array_intersect(array_keys(self::all()), array_unique($owners)));
    }

    /** @var array<string, string> page slug => the list it sits under, as its controller answers underSlug() */
    private static array $pageLists = [];

    /** AdminMenu records the list each app page sits under as it registers the page. */
    public static function recordUnder(string $pageSlug, string $listSlug): void
    {
        self::$pageLists[$pageSlug] = $listSlug;
    }

    /**
     * Whether an app wears a page it does not own. An app wears the
     * pages under a list it places in its bar: Books places Invoices,
     * so an invoice opened from Books keeps Books' bar, its highlight
     * and its way back, where the page's owner alone would flip the
     * shell to the CRM and leave the person there on every device.
     * A view under a sub-list under a list is followed up to the
     * list. Wearing is dress only: who may open the page is still
     * its owner's grant (AbstractController::appAllowed()).
     */
    public static function wears(string $app, string $pageSlug): bool
    {
        $class = self::get($app);
        if ($class === null) {
            return false;
        }

        $placed = array_column($class::nav(), 'slug');

        for ($slug = $pageSlug, $hops = 0; isset(self::$pageLists[$slug]) && $hops < 4; $hops++) {
            $slug = self::$pageLists[$slug];
            if (in_array($slug, $placed, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the person may open a page as far as apps go: a page
     * no app owns opens for everyone, and a page apps own opens for a
     * person who holds the grant of one of them (Access::hasApp()).
     * It is the rule a page refuses by
     * (AbstractController::appAllowed()), asked ahead of the click by
     * whatever would lead there: a list row, a pill, a way back.
     */
    public static function opens(string $pageSlug): bool
    {
        $owners = self::ownersOf($pageSlug);

        if ($owners === []) {
            return true;
        }

        foreach ($owners as $slug) {
            if (Access::hasApp($slug)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the person holds the grant of the app a class belongs
     * to; true for a class of core's. The list and autosave handlers
     * refuse by it, so a list asks it before it offers a delete. The
     * assistant acts for a person who may not be the one signed in
     * (a text, an AI app's token), so it names them.
     */
    public static function holds(string $class, ?int $userId = null): bool
    {
        $owner = self::ownerOfClass($class);

        return $owner === null || Access::hasApp($owner, $userId);
    }

    /**
     * The nearest list above a page that the person may open, '' when
     * there is none: where a refusal sends a person who reached a
     * record of an app they do not hold from a list their own app
     * places.
     */
    public static function listAbove(string $pageSlug): string
    {
        for ($slug = $pageSlug, $hops = 0; isset(self::$pageLists[$slug]) && $hops < 4; $hops++) {
            $slug = self::$pageLists[$slug];
            if (self::opens($slug)) {
                return $slug;
            }
        }

        return '';
    }

    /** The sole owner of a page slug, else null (a core page, or a shared one). */
    public static function ownerOf(string $pageSlug): ?string
    {
        $owners = self::ownersOf($pageSlug);

        return count($owners) === 1 ? $owners[0] : null;
    }

    /** @var array<string, array<string, string>> seam method => listed class => app slug */
    private static array $listOwners = [];

    /**
     * The app whose NAMESPACE holds a class; null for core's own
     * classes and for an app that declares no namespace, since an
     * empty prefix would claim every class. The separator is part of
     * the match, so no app's namespace claims a sibling's. Letter
     * case is no part of it: PHP reads a class name in any case, so
     * a request that names an app's class in lower case names that
     * app's class, and matching by case answered "core's" for it,
     * which is the answer that asks no grant.
     */
    public static function ownerOfClass(string $class): ?string
    {
        $class = ltrim($class, '\\');

        foreach (self::all() as $slug => $app) {
            $namespace = trim((string) $app::NAMESPACE, '\\');
            if ($namespace !== '' && stripos($class, $namespace . '\\') === 0) {
                return $slug;
            }
        }

        return null;
    }

    /** The app owning a class when it keeps its files to staff (AbstractApp::STAFF_FILES); null otherwise. */
    public static function staffFilesOwnerOf(string $class): ?string
    {
        $slug = self::ownerOfClass($class);
        $app  = $slug === null ? null : self::get($slug);

        return $app !== null && $app::STAFF_FILES ? $slug : null;
    }

    /**
     * The app whose handlers() registered an AJAX handler class;
     * null for core's. The dispatch envelope refuses a person
     * without that app's grant (ROLES.md).
     */
    public static function ownerOfHandler(string $class): ?string
    {
        return self::ownerIn('handlers', $class);
    }

    /** The app whose aiTools() registered a tool class; null for core's. AIToolRegistry asks. */
    public static function ownerOfAiTool(string $class): ?string
    {
        return self::ownerIn('aiTools', $class);
    }

    /** The first app whose $method() lists a class, memoized per seam. */
    private static function ownerIn(string $method, string $class): ?string
    {
        if (!isset(self::$listOwners[$method])) {
            $owners = [];
            foreach (self::all() as $slug => $app) {
                foreach ($app::$method() as $listed) {
                    $owners[$listed] ??= $slug;
                }
            }
            self::$listOwners[$method] = $owners;
        }

        return self::$listOwners[$method][$class] ?? null;
    }

    // -- The active app

    /**
     * The app the shell renders in for this person, memoized per
     * request (APPS.md, The active app). The page decides first: a
     * page one app owns flips the stored choice to that app, so a
     * link from a Books report into a CRM-only page dresses as the
     * CRM. A core page and a shared page flip nothing, and neither
     * does a page the stored app wears (wears(): an invoice opened
     * from Books' Invoices), so the stored choice holds; with none
     * stored, or one the person may no longer enter, the first app
     * they may enter is taken and remembered. '' for a person with no app: the bar is core's
     * pages alone. The explicit switch is AppSwitch::maybeSwitch(),
     * which runs on admin_init before anything reads this.
     */
    public static function active(): string
    {
        if (self::$active !== null) {
            return self::$active;
        }

        $allowed = self::forUser();

        if ($allowed === []) {
            return self::$active = '';
        }

        $stored = UserSettings::string(UserSettingKeys::ACTIVE_APP);
        $page   = sanitize_key((string) ($GLOBALS['plugin_page'] ?? ''));
        $owner  = $page !== '' ? self::ownerOf($page) : null;
        $keeps  = $page !== '' && in_array($stored, $allowed, true) && self::wears($stored, $page);

        if ($owner !== null && $owner !== $stored && !$keeps && in_array($owner, $allowed, true)) {
            return self::remember($owner);
        }

        if (in_array($stored, $allowed, true)) {
            return self::$active = $stored;
        }

        return self::remember($allowed[0]);
    }

    /**
     * The sole app whose settingsTabs() holds a tab key, else null: a
     * core tab, an unknown key, or one two apps both list. A link to
     * an app's Settings tab from another app names its owner through
     * this (AppSwitch::settingsTabUrl(); APPS.md, Settings).
     */
    public static function ownerOfSettingsTab(string $tab): ?string
    {
        if ($tab === '') {
            return null;
        }

        $owners = [];
        foreach (self::all() as $slug => $app) {
            if (array_key_exists($tab, $app::settingsTabs())) {
                $owners[] = $slug;
            }
        }

        return count($owners) === 1 ? $owners[0] : null;
    }

    /**
     * Make an app a person's active one; false when it is not
     * installed or not theirs. The signed-in person's choice takes
     * effect on this request as well.
     */
    public static function switchTo(string $slug, ?int $userId = null): bool
    {
        if (!in_array($slug, self::forUser($userId), true)) {
            return false;
        }

        UserSettings::set(UserSettingKeys::ACTIVE_APP, $slug, $userId);

        if ($userId === null || $userId === get_current_user_id()) {
            self::$active = $slug;
        }

        return true;
    }

    private static function remember(string $slug): string
    {
        UserSettings::set(UserSettingKeys::ACTIVE_APP, $slug);

        return self::$active = $slug;
    }

    // -- Cross-app reach

    /**
     * The first provider of a contract interface in app order, or
     * core's default, or null when nothing provides it. One
     * instance per interface per request.
     */
    public static function provider(string $interface): ?object
    {
        if (array_key_exists($interface, self::$providers)) {
            return self::$providers[$interface];
        }

        $class = null;
        foreach (self::all() as $app) {
            $provided = $app::provides()[$interface] ?? null;
            if ($provided !== null && class_exists($provided)) {
                $class = $provided;
                break;
            }
        }
        $class ??= self::DEFAULT_PROVIDERS[$interface] ?? null;

        return self::$providers[$interface] = ($class !== null && class_exists($class)) ? new $class() : null;
    }

    /**
     * The core entries followed by each app's $method() result, in
     * app order. A string key already present is kept, so core's
     * own entry wins and an app cannot override it; a list entry is
     * appended.
     */
    public static function merged(string $method, array $core = []): array
    {
        $out = $core;
        foreach (self::all() as $class) {
            foreach ($class::$method() as $key => $value) {
                if (is_int($key)) {
                    $out[] = $value;
                } elseif (!array_key_exists($key, $out)) {
                    $out[$key] = $value;
                }
            }
        }

        return $out;
    }

    // -- Roots, for the Blade bootstrap and the gates

    /** @return list<string> each installed app's templates/ directory, in app order */
    public static function templateRoots(): array
    {
        $roots = [];
        foreach (self::all() as $class) {
            $dir = $class::dir() . 'templates';
            if (is_dir($dir)) {
                $roots[] = $dir;
            }
        }

        return $roots;
    }

    /** @return array<string, string> each installed app's src/Components/ directory => its components namespace */
    public static function componentDirs(): array
    {
        $dirs = [];
        foreach (self::all() as $class) {
            $dir = $class::dir() . 'src/Components';
            if (is_dir($dir)) {
                $dirs[$dir] = $class::NAMESPACE . 'Components\\';
            }
        }

        return $dirs;
    }
}
