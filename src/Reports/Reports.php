<?php
// src/Reports/Reports.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;

/**
 * The report registry: every installed app's reports(), keyed by
 * their key, in the order each app lists them, which is the order
 * of the Reports page's tabs and of the cards inside them. A class
 * the build stripped is dropped. Core has no report of its own;
 * register() lists one beside the apps', as Events::listen() binds
 * a listener beside theirs.
 *
 * forUser() is what the page lists: a report of the app given, or
 * of core, that ReportRunner would run for the person. url() builds
 * a report's address, and every link to a report is built there.
 * keyOf() reads the report back out of one and followed() is the
 * link as a person may follow it: a dataset is cached once for
 * everyone (REPORTS.md, One door), so it names the same links
 * whoever asks, and what draws it leaves out the ones the reader
 * would be refused at.
 */
final class Reports
{
    public const PAGE = 'tssg-reports';

    /** @var list<class-string<AbstractReport>> */
    private static array $registered = [];

    /** @return array<string, class-string<AbstractReport>> key => class */
    public static function all(): array
    {
        $reports = [];
        foreach (array_merge(Apps::merged('reports'), self::$registered) as $class) {
            if (class_exists($class) && is_subclass_of($class, AbstractReport::class)) {
                $reports[$class::key()] = $class;
            }
        }

        return $reports;
    }

    /**
     * Lists a report no app does. The smoke fixtures under
     * bin/smoke/reports/, which no zip carries, reach a development
     * site's page this way.
     *
     * @param class-string<AbstractReport> $class
     */
    public static function register(string $class): void
    {
        if (!in_array($class, self::$registered, true)) {
            self::$registered[] = $class;
        }
    }

    /** @return ?class-string<AbstractReport> */
    public static function find(string $key): ?string
    {
        return self::all()[$key] ?? null;
    }

    /** @return array<string, class-string<AbstractReport>> the reports the person may open in an app, key => class */
    public static function forUser(string $app, ?int $userId = null): array
    {
        $open = [];
        foreach (self::all() as $key => $class) {
            if ($class::app() !== $app && $class::app() !== '') {
                continue;
            }
            if (ReportRunner::allows($class, $userId)) {
                $open[$key] = $class;
            }
        }

        return $open;
    }

    /**
     * The same reports under their tabs: a tab's key is its group's
     * name in lower case, and a tab is there only while it holds a
     * report the person may open.
     *
     * @return array<string, array{label: string, reports: array<string, class-string<AbstractReport>>}> tab key => its tab
     */
    public static function tabsFor(string $app, ?int $userId = null): array
    {
        $tabs = [];
        foreach (self::forUser($app, $userId) as $key => $class) {
            $tab = self::tabKey($class);
            $tabs[$tab] ??= ['label' => $class::group() !== '' ? $class::group() : 'Reports', 'reports' => []];
            $tabs[$tab]['reports'][$key] = $class;
        }

        return $tabs;
    }

    /** @param class-string<AbstractReport> $class */
    public static function tabKey(string $class): string
    {
        $key = sanitize_key(str_replace(' ', '_', $class::group()));

        return $key !== '' ? $key : 'reports';
    }

    /**
     * A report's address with its arguments, or the index's with no
     * key. Arguments that are empty are left out, so a link carries
     * only what narrows the view.
     *
     * @param array<string, scalar> $args
     */
    public static function url(string $key = '', array $args = []): string
    {
        $query = ['page' => self::PAGE];
        if ($key !== '') {
            $query['report'] = $key;
        }

        foreach ($args as $name => $value) {
            if (is_scalar($value) && (string) $value !== '') {
                $query[(string) $name] = rawurlencode((string) $value);
            }
        }

        return add_query_arg($query, admin_url('admin.php'));
    }

    /** The key of the report an address opens, or '' for any other address. */
    public static function keyOf(string $url): string
    {
        if (!str_starts_with($url, admin_url('admin.php') . '?')) {
            return '';
        }

        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);

        if (($query['page'] ?? '') !== self::PAGE || !is_string($query['report'] ?? null)) {
            return '';
        }

        return sanitize_key($query['report']);
    }

    /**
     * A link as a person may follow it: the address as given, or ''
     * where it opens a report ReportRunner would refuse them. A row,
     * a cell and a headline figure are drawn through here.
     */
    public static function followed(string $url, ?int $userId = null): string
    {
        $key = $url === '' ? '' : self::keyOf($url);
        if ($key === '') {
            return $url;
        }

        $class = self::find($key);

        return $class !== null && ReportRunner::allows($class, $userId) ? $url : '';
    }
}
