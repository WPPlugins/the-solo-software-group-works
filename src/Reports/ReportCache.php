<?php
// src/Reports/ReportCache.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

/**
 * Ten minutes of a report's dataset, in a transient: a statement
 * over a year is a heavy read, and the same statement is opened
 * many times a day during a close (REPORTS.md, Caching). The shape
 * is TestimonialShortcodeCache's, a prefix over md5 of the key.
 *
 * The key is the report, the request and the report's
 * dataVersion(), so a new journal entry makes every statement's
 * entry unreachable at once and nothing needs deleting: expiry
 * clears it. bust() works the same way, by moving a salt every key
 * carries, which keeps this class free of SQL where the testimonial
 * cache deletes by prefix. ReportRunner alone reads and writes a
 * dataset, after its checks.
 *
 * A note sits beside a dataset, under the same key: what the
 * assistant wrote about that view when a person asked (REPORTS.md,
 * AI touchpoints). The key is the one a ReportRun carries, so a
 * note is read and kept only for a view the runner answered, and a
 * new journal entry leaves it behind with the dataset it was
 * written from. It lives an hour, not ten minutes: the key already
 * says the figures have not moved, and asking again costs the
 * customer a model call.
 */
final class ReportCache
{
    private const PREFIX = 'tssg_report_';
    private const SALT   = 'tssg_report_cache_salt';
    private const TTL    = 10 * MINUTE_IN_SECONDS;

    private const NOTE     = 'note|';
    private const NOTE_TTL = HOUR_IN_SECONDS;

    private static ?string $salt = null;

    public static function get(string $key): ?ReportResult
    {
        $cached = get_transient(self::keyFor($key));

        return $cached instanceof ReportResult ? $cached : null;
    }

    public static function put(string $key, ReportResult $result): void
    {
        set_transient(self::keyFor($key), $result, self::TTL);
    }

    /**
     * The note kept beside an entry's dataset, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function note(string $key): ?array
    {
        $cached = $key === '' ? false : get_transient(self::keyFor(self::NOTE . $key));

        return is_array($cached) ? $cached : null;
    }

    /** @param array<string, mixed> $note */
    public static function keepNote(string $key, array $note): void
    {
        if ($key !== '') {
            set_transient(self::keyFor(self::NOTE . $key), $note, self::NOTE_TTL);
        }
    }

    /** Every entry written so far stops being read; each expires on its own. */
    public static function bust(): void
    {
        self::$salt = wp_generate_password(12, false);

        update_option(self::SALT, self::$salt, false);
    }

    private static function keyFor(string $key): string
    {
        self::$salt ??= (string) get_option(self::SALT, '');

        return self::PREFIX . md5(self::$salt . '|' . $key);
    }
}
