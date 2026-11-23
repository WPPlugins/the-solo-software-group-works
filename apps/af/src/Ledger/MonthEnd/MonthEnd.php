<?php
// src/Ledger/MonthEnd/MonthEnd.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger\MonthEnd;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\JournalService;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;

/**
 * The month a month-end checklist is about (modules/month-end.md 5):
 * from the 1st of a month, the month before it, through its last day.
 * Only a month that has ended and that the books hold is one, so there
 * is none before the setup wizard's Finish, none before the books'
 * first month has ended, and none for a month before the Books start
 * date.
 *
 * A month is locked once the lock date stands on or after its last
 * day. Lock locks through that day, so a month before it that was
 * never locked goes with it; alsoLocks names those months for the
 * question Lock asks first.
 */
final class MonthEnd
{
    private function __construct(
        public readonly string $month,
        public readonly string $from,
        public readonly string $to,
        public readonly string $label,
        public readonly bool $locked,
        public readonly string $alsoLocks,
    ) {
    }

    /** The month just ended on $today (the site's today when null), or null where there is none to close. */
    public static function justEnded(?string $today = null): ?self
    {
        $today ??= current_time('Y-m-d');
        $month   = (new \DateTimeImmutable(substr($today, 0, 7) . '-01'))->modify('-1 month')->format('Y-m');

        return self::ofMonth($month, $today);
    }

    /**
     * One month by its 'Y-m', or null for a month that is not one of
     * the books' or has not ended by $today.
     */
    public static function ofMonth(string $month, ?string $today = null): ?self
    {
        if (!BooksSetup::isLive() || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            return null;
        }

        $today ??= current_time('Y-m-d');
        $from    = $month . '-01';
        $to      = (new \DateTimeImmutable($from))->format('Y-m-t');
        $start   = Settings::string(SettingKeys::AF_BOOKS_START_DATE, '');

        if (!JournalService::isDate($start) || $to < $start || $to >= $today) {
            return null;
        }

        $lock   = (new PeriodService())->lockDate();
        $locked = $lock !== null && $lock >= $to;
        $label  = FormatUtils::date($from, substr($from, 0, 4) === substr($today, 0, 4) ? 'F' : 'F Y');

        return new self($month, $from, $to, $label, $locked, $locked ? '' : self::earlier($from, $lock, $start, $today));
    }

    /** The day the checklist of the month after this one opens: the 1st of the month after that. */
    public function nextOpensOn(): string
    {
        return (new \DateTimeImmutable($this->from))->modify('+2 months')->format('Y-m-d');
    }

    public function nextOpensLabel(): string
    {
        return FormatUtils::date($this->nextOpensOn(), 'F j');
    }

    public function nextLabel(): string
    {
        return FormatUtils::date((new \DateTimeImmutable($this->from))->modify('+1 month')->format('Y-m-d'), 'F');
    }

    public function toLabel(): string
    {
        return FormatUtils::date($this->to, 'M j');
    }

    /**
     * The months before this one that Lock would lock too, in words:
     * '' when the lock date stands at the end of the month before,
     * "September", "August and September", "January to September".
     */
    private static function earlier(string $from, ?string $lock, string $start, string $today): string
    {
        $first = $lock === null ? $start : (new \DateTimeImmutable($lock))->modify('+1 day')->format('Y-m-d');
        $first = substr($first, 0, 7) . '-01';

        if ($first >= $from) {
            return '';
        }

        $last   = (new \DateTimeImmutable($from))->modify('-1 month')->format('Y-m-d');
        $format = substr($first, 0, 4) === substr($today, 0, 4) ? 'F' : 'F Y';
        $one    = FormatUtils::date($first, $format);
        $two    = FormatUtils::date($last, substr($last, 0, 4) === substr($today, 0, 4) ? 'F' : 'F Y');

        if ($first === $last) {
            return $one;
        }

        $next = (new \DateTimeImmutable($first))->modify('+1 month')->format('Y-m-d');

        return $one . ($next === $last ? ' and ' : ' to ') . $two;
    }
}
