<?php
// src/Tasks/ReconcileDocumentPostings.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\DocumentPoster;
use TSSG\Works\Af\Ledger\LedgerPoster;
use TSSG\Works\Af\Ledger\PostsToLedger;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Repository\BankLineRepository;
use TSSG\Works\Af\Repository\BillPaymentRepository;
use TSSG\Works\Af\Repository\BillRepository;
use TSSG\Works\Af\Repository\ExpenseRepository;
use TSSG\Works\Af\Repository\MileageTripRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Repository\VendorCreditRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Tasks\AbstractTask;

/**
 * The walk for Books' own documents (modules/expenses.md 5,
 * modules/banking.md 5), the ReconcileBillingPostings pattern over the
 * six repositories, the statement lines among them since 9 November
 * 2026 so a confirmation whose post failed after the write, a chart
 * set up after an import or an undo whose void failed catches up here:
 * hourly,
 * inside the tick, it reads each repository's rows changed after its
 * position in af_document_cursor, hands each live one to
 * DocumentPoster::post() and each trashed or voided one to void(),
 * both no-ops on anything already posted, and advances the cursor.
 * The model hooks are the fast path; this is the truth: a request that
 * failed between the save and the posting, a chart set up after a
 * month of expenses, a line changed while the ledger was down, what
 * a person saved in an editor whose page never said it was left
 * (DocumentPoster, an editor's saves wait), all catch up here; the
 * Accounting page's Post now asks for this walk's tick beside the CRM
 * walk's. A posting row claimed and never completed past the
 * interval is finished the same way, its document read by id. The
 * cursor is one JSON value, a "<updated_at>|<id>" position per
 * document type and the pending flag that keeps the task due while a
 * page came back full or the budget cut a run short; a type stops at
 * the first document that fails to post and holds its position there,
 * so the failure is retried and visible rather than skipped. The
 * budget is the task's own eight seconds, the calendar worker's.
 */
class ReconcileDocumentPostings extends AbstractTask
{
    public const PAGE_SIZE = 200;

    /** The hour between runs; a claimed posting row older than this is interrupted. */
    public const INTERVAL_SECONDS = 3600;

    private const BUDGET_SECONDS = 8.0;

    /**
     * Source type => repository, in the order the ledger wants them:
     * documents before the money on them, and the statement lines last
     * (modules/banking.md 5), since a line's match reads the entries
     * the documents posted; a filing period's payment follows them
     * (modules/taxes.md 5), so one whose posting failed between the
     * write and the post catches up here.
     */
    private const STREAMS = [
        Posting::SOURCE_EXPENSE       => ExpenseRepository::class,
        Posting::SOURCE_BILL          => BillRepository::class,
        Posting::SOURCE_BILL_PAYMENT  => BillPaymentRepository::class,
        Posting::SOURCE_VENDOR_CREDIT => VendorCreditRepository::class,
        Posting::SOURCE_MILEAGE_TRIP  => MileageTripRepository::class,
        Posting::SOURCE_BANK_LINE     => BankLineRepository::class,
        Posting::SOURCE_TAX_PAYMENT   => TaxPeriodRepository::class,
    ];

    protected static function hook(): string
    {
        return 'tssg_af_reconcile_documents';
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

        $deadline = microtime(true) + self::BUDGET_SECONDS;
        $cursor   = self::cursor();
        $poster   = DocumentPoster::immediate();
        $counts   = [LedgerPoster::POSTED => 0, LedgerPoster::SKIPPED => 0, LedgerPoster::FAILED => 0];
        $pending  = false;

        foreach (self::STREAMS as $type => $repositoryClass) {
            if (microtime(true) >= $deadline) {
                $pending = true;
                break;
            }

            [$documents, $next] = (new $repositoryClass())->changedSince((string) ($cursor[$type] ?? ''), self::PAGE_SIZE);
            $last    = null;
            $stopped = false;

            foreach ($documents as $document) {
                if (microtime(true) >= $deadline) {
                    $stopped = true;
                    break;
                }

                $result = self::settle($poster, $document);
                $counts[$result]++;

                if ($result === LedgerPoster::FAILED) {
                    $stopped = true;
                    break;
                }

                $last = (string) $document->updated_at . '|' . (int) $document->id;
            }

            if ($stopped) {
                $pending = true;
                if ($last !== null) {
                    $cursor[$type] = $last;
                }
            } else {
                $cursor[$type] = $next;
                if (count($documents) >= self::PAGE_SIZE) {
                    $pending = true;
                }
            }
        }

        // A row claimed and never completed is an interrupted posting:
        // the document is read by id and handed in again, which
        // completes the claim or finds nothing left to do.
        if (microtime(true) < $deadline) {
            foreach ((new PostingRepository())->findUnposted(self::INTERVAL_SECONDS) as $row) {
                $repositoryClass = self::STREAMS[(string) $row->source_type] ?? null;
                if ($repositoryClass === null) {
                    continue;
                }
                $document = (new $repositoryClass())->find((int) $row->source_id);
                if ($document instanceof AbstractModel) {
                    $counts[self::settle($poster, $document)]++;
                }
            }
        } else {
            $pending = true;
        }

        $cursor['pending'] = $pending;
        Settings::set(AfSettings::DOCUMENT_CURSOR, wp_json_encode($cursor));

        $summary = $counts[LedgerPoster::POSTED] . ' posted, '
            . $counts[LedgerPoster::SKIPPED] . ' skipped, '
            . $counts[LedgerPoster::FAILED] . ' failed'
            . ($pending ? ', more waiting' : '');

        if ($counts[LedgerPoster::POSTED] > 0 && $poster->lastEntry() !== null) {
            LedgerActivityLog::recordFor(
                $poster->lastEntry(),
                LedgerActivityLog::ACTION_WALK_RUN,
                'Document check ran: ' . $summary,
                ['counts' => $counts, 'cursor' => $cursor]
            );
        }

        if ($counts[LedgerPoster::POSTED] > 0 || $counts[LedgerPoster::FAILED] > 0 || $pending) {
            static::log($summary);
        }
    }

    /** A live document posts; a trashed or voided one voids; anything already posted is a no-op in the engine. */
    private static function settle(DocumentPoster $poster, AbstractModel $document): string
    {
        if (!$document instanceof PostsToLedger) {
            return LedgerPoster::SKIPPED;
        }

        return $document->isPostable() ? $poster->post($document) : $poster->void($document);
    }

    /**
     * The stored cursor: a position per document type and the pending
     * flag, empty on a fresh install, which is where the backfill starts.
     *
     * @return array<string, mixed>
     */
    public static function cursor(): array
    {
        $cursor = Settings::json(AfSettings::DOCUMENT_CURSOR, []);

        return is_array($cursor) ? $cursor : [];
    }
}
