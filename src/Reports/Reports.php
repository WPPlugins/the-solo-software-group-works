<?php
// src/Reports/Reports.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;

/**
 * The report registry: core's own (none today) plus every
 * installed app's reports(), keyed by their key. forUser() is what
 * the Reports page lists: a report whose capability the person
 * holds, whose feature the license allows or that declares none,
 * and whose app is the one given or core.
 */
final class Reports
{
    /** @return array<string, class-string<AbstractReport>> key => class */
    public static function all(): array
    {
        $reports = [];
        foreach (Apps::merged('reports') as $class) {
            if (class_exists($class) && is_subclass_of($class, AbstractReport::class)) {
                $reports[$class::key()] = $class;
            }
        }

        return $reports;
    }

    /** @return ?class-string<AbstractReport> */
    public static function find(string $key): ?string
    {
        return self::all()[$key] ?? null;
    }

    /** @return array<string, class-string<AbstractReport>> the reports the person may open in an app, key => class */
    public static function forUser(string $app): array
    {
        $open = [];
        foreach (self::all() as $key => $class) {
            if ($class::app() !== $app && $class::app() !== '') {
                continue;
            }
            if (!Access::can($class::capability())) {
                continue;
            }
            $feature = $class::licenseFeature();
            if ($feature !== '' && !Access::available($feature)) {
                continue;
            }
            $open[$key] = $class;
        }

        return $open;
    }
}
