<?php
// src/Tasks/ReconcileBillingPostings.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerPoster;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\BillingSource;
use TSSG\Works\Reports\ReportCache;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Tasks\AbstractTask;

/**
 * The walk (EVENTS.md, POSTING.md 6): hourly, inside the tick, it reads
 * the CRM's billing through the BillingSource contract from a cursor
 * and hands every snapshot to the poster, which no-ops on anything
 * already posted. Events are the fast path; this is the truth: a
 * listener that was not there, a request that failed between the
 * CRM's write and the ledger's, a site that installed Books after a
 * year of invoices, all catch up here. The cursor is one JSON value in
 * af_billing_cursor holding four positions, one per stream the
 * provider pages in (updated_at, id) order, plus a pending flag that
 * keeps the task due on every tick while a page came back full or the
 * budget cut a run short (the ReconcileCalendar pattern). A stream
 * stops at the first snapshot that fails to post and holds its cursor
 * there, so the failure is retried and visible rather than skipped.
 * The budget is the task's own, the calendar worker's eight seconds,
 * because a task cannot read the tick's twenty.
 *
 * An invoice dated before the Books start date posts one opening
 * entry at what it owed on that date, a figure the ledger knows only
 * once the money on the invoice has posted (POSTING.md 6). The walk
 * reads invoices first, so its poster holds each opening back and
 * notes the invoice (LedgerPoster::forWalk()); the ids wait in the
 * cursor under openings and are settled in a run that read the
 * payments and the credits as far as they go, each opening posted
 * once.
 *
 * The first run after Books setup is finished that ends with nothing
 * pending sets af_backfill_done, once: the history is read, and the
 * dashboard and the reports stop saying it is still being read
 * (modules/setup.md 5, Finish).
 */
class ReconcileBillingPostings extends AbstractTask
{
    public const PAGE_SIZE = 200;

    /** The hour between runs; a claimed posting row older than this is interrupted (modules/ledger.md 15, question 8). */
    public const INTERVAL_SECONDS = 3600;

    private const BUDGET_SECONDS = 8.0;

    /** The streams, in the order the ledger wants them: documents before the money on them. */
    private const STREAMS = [
        'invoices' => 'changedSince',
        'payments' => 'paymentsSince',
        'credits'  => 'creditsSince',
    ];

    protected static function hook(): string
    {
        return 'tssg_af_reconcile_billing';
    }

    protected static function intervalSeconds(): int
    {
        return self::INTERVAL_SECONDS;
    }

    /** True while the last run left work: a full page or a run the budget cut short. */
    public static function hasPendingWork(): bool
    {
        return (bool) (self::cursor()['pending'] ?? false);
    }

    protected static function handle(): void
    {
        if (!BooksSetup::isLive()) {
            static::log('Books setup is not finished; nothing walked');

            return;
        }

        $source = Apps::provider(BillingSource::class);
        if (!$source instanceof BillingSource) {
            static::log('no BillingSource provider; nothing walked');

            return;
        }

        $deadline = microtime(true) + self::BUDGET_SECONDS;
        $cursor   = self::cursor();
        $poster   = LedgerPoster::forWalk();
        $counts   = [LedgerPoster::POSTED => 0, LedgerPoster::SKIPPED => 0, LedgerPoster::FAILED => 0];
        $pending  = false;
        $read     = [];

        foreach (self::STREAMS as $key => $method) {
            if (microtime(true) >= $deadline) {
                $pending = true;
                break;
            }

            [$snapshots, $next] = $source->$method((string) ($cursor[$key] ?? ''), self::PAGE_SIZE);
            $last    = null;
            $stopped = false;

            foreach ($snapshots as $snapshot) {
                if (microtime(true) >= $deadline) {
                    $stopped = true;
                    break;
                }

                $result = $poster->postSnapshot($snapshot);
                $counts[$result]++;

                if ($result === LedgerPoster::FAILED) {
                    $stopped    = true;
                    $read[$key] = true;
                    break;
                }

                $last = $snapshot->updatedAt . '|' . $snapshot->id;
            }

            if ($stopped) {
                $pending = true;
                if ($last !== null) {
                    $cursor[$key] = $last;
                }
            } else {
                $cursor[$key] = $next;
                if (count($snapshots) >= self::PAGE_SIZE) {
                    $pending = true;
                } else {
                    $read[$key] = true;
                }
            }
        }

        if (microtime(true) < $deadline) {
            [$pairs, $next] = $source->deletedSince((string) ($cursor['deleted'] ?? ''), self::PAGE_SIZE);
            $failed = false;

            foreach ($pairs as [$sourceType, $sourceId]) {
                $result = $poster->postDeleted((string) $sourceType, (int) $sourceId);
                $counts[$result]++;
                if ($result === LedgerPoster::FAILED) {
                    $failed = true;
                }
            }

            if ($failed) {
                $pending = true;
            } else {
                $cursor['deleted'] = $next;
                if (count($pairs) >= self::PAGE_SIZE) {
                    $pending = true;
                }
            }
        } else {
            $pending = true;
        }

        // The openings held back, this run's and the ones still
        // waiting, settle once the money streams are read as far as
        // they go: to the end, or to a snapshot that fails, behind
        // which nothing moves until it posts.
        $openings = self::openings($cursor, $poster->takeMoved());
        if ($openings !== [] && isset($read['payments'], $read['credits'])) {
            $openings = self::settle($poster, $openings, $deadline, $counts);
        }
        if ($openings !== []) {
            $pending = true;
        }

        $cursor['openings'] = $openings;
        $cursor['pending']  = $pending;
        Settings::set(SettingKeys::AF_BILLING_CURSOR, wp_json_encode($cursor));

        // The first run after Finish that leaves nothing waiting has
        // read the CRM's history to its end: the dashboard's progress
        // line and the reports' note go (modules/setup.md 5, Finish).
        if (!$pending && !Settings::bool(AfSettings::BACKFILL_DONE, false)) {
            Settings::set(AfSettings::BACKFILL_DONE, '1');
            ReportCache::bust();
            static::log('the first read of the CRM is finished');
        }

        $summary = $counts[LedgerPoster::POSTED] . ' posted, '
            . $counts[LedgerPoster::SKIPPED] . ' skipped, '
            . $counts[LedgerPoster::FAILED] . ' failed'
            . ($pending ? ', more waiting' : '');

        if ($counts[LedgerPoster::POSTED] > 0 && $poster->lastEntry() !== null) {
            LedgerActivityLog::recordFor(
                $poster->lastEntry(),
                LedgerActivityLog::ACTION_WALK_RUN,
                'Posting check ran: ' . $summary,
                ['counts' => $counts, 'cursor' => $cursor]
            );
        }

        if ($counts[LedgerPoster::POSTED] > 0 || $counts[LedgerPoster::FAILED] > 0 || $pending) {
            static::log($summary);
        }
    }

    // -- Openings

    /**
     * The invoices whose opening waits to be settled: the ones the
     * cursor kept and the ones this run noted, each once.
     *
     * @param array<string, mixed> $cursor
     * @param list<int>            $noted
     * @return list<int>
     */
    private static function openings(array $cursor, array $noted): array
    {
        $kept = is_array($cursor['openings'] ?? null) ? $cursor['openings'] : [];
        $ids  = array_filter(array_map('intval', array_merge($kept, $noted)), static fn(int $id): bool => $id > 0);

        return array_values(array_unique($ids));
    }

    /**
     * Settle each waiting opening until the deadline and answer the
     * ones left: those the budget did not reach, and one that failed,
     * which goes to the back so the rest are not held up behind it.
     *
     * @param list<int>          $openings
     * @param array<string, int> $counts
     * @return list<int>
     */
    private static function settle(LedgerPoster $poster, array $openings, float $deadline, array &$counts): array
    {
        $left   = [];
        $failed = [];

        foreach ($openings as $index => $invoiceId) {
            if (microtime(true) >= $deadline) {
                $left = array_slice($openings, $index);
                break;
            }

            $result = $poster->settleOpening($invoiceId);
            if ($result !== LedgerPoster::SKIPPED) {
                $counts[$result]++;
            }
            if ($result === LedgerPoster::FAILED) {
                $failed[] = $invoiceId;
            }
        }

        return array_values(array_unique(array_merge($left, $failed, $poster->takeMoved())));
    }

    // -- The cursor

    /**
     * The stored cursor: four stream positions, the openings that
     * wait and the pending flag, empty on a fresh install, which is
     * where the backfill starts.
     *
     * @return array<string, mixed>
     */
    public static function cursor(): array
    {
        $cursor = Settings::json(SettingKeys::AF_BILLING_CURSOR, []);

        return is_array($cursor) ? $cursor : [];
    }
}
