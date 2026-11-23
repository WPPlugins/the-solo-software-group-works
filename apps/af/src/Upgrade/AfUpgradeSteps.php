<?php
// src/Upgrade/AfUpgradeSteps.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Upgrade;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Banking\Readers\TableReader;
use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\DocumentPoster;
use TSSG\Works\Af\Ledger\LedgerPoster;
use TSSG\Works\Af\Ledger\LegNamer;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Ledger\PostsToLedger;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\BillPayment;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Model\VendorCredit;
use TSSG\Works\Af\Repository\BankLineRepository;
use TSSG\Works\Af\Repository\JournalLineRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Bootstrap\UpgradeRunner;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Reports\ReportCache;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\Log;

/**
 * The steps Books runs when a site moves to a release
 * (AfApp::upgradeSteps(), modules/reports.md 14, modules/setup.md 14),
 * each idempotent and safe to call by hand.
 *
 * stampSetup() is the first, for 3.0.0. Books is closed until the
 * setup wizard's Finish (Setup\BooksSetup::isLive()). A site whose
 * chart and Books start date exist when the step runs set Books up
 * before there was a wizard, by hand on a release candidate: it is
 * stamped set up and its first read of the CRM marked finished, so
 * it is neither sent to the wizard nor held. A site with no chart,
 * or with no start date, is left for the wizard, and so is one whose
 * wizard is under way, which Finish stamps. The step posts nothing.
 * By hand on a candidate, before the other two, which do nothing
 * while Books is not live:
 *
 *   wp eval 'TSSG\Works\Af\Upgrade\AfUpgradeSteps::stampSetup();'
 *
 * nameOpenLegs() is the second. The entries a site posted
 * before a receivable or payable line named its document carry none,
 * and the agings and the cash view are sums over that name. The step
 * walks the posting rows in id order and hands each to LegNamer:
 * where the document as it maps now is the entry that stands, the
 * document, the job and the item are written into the lines that
 * lack them, the one write a posted line takes and only into an
 * empty column. Where it is not, and the document is one of Books'
 * own, the document posts again, which is a bill payment put on
 * several bills: its one payable line becomes one for each. An
 * invoice or a credit note that no longer maps to its entry is left
 * to the billing walk, which posts the state the CRM holds.
 *
 * No site has shipped a Books entry, 3.0.0 being Books' first
 * release, so the step finds nothing on a new install and exists for
 * the sites that ran a release candidate. A candidate keeps the
 * header version and never runs the upgrade pass, so until 3.0.0 it
 * is called by hand:
 *
 *   wp eval 'TSSG\Works\Af\Upgrade\AfUpgradeSteps::nameOpenLegs();'
 *
 * One call walks for BUDGET seconds and keeps its place in a setting.
 * A walk that did not reach the end owes itself to the upgrade pass,
 * and every scheduler tick takes it further through
 * AfApp::settleOwed(), so it finishes without another release.
 *
 * settleOpenings() is the third, for 3.0.0 too, and runs after the
 * second because it reads the names the second writes. An invoice
 * dated before the Books start date holds one opening entry at what
 * it owed on that date (POSTING.md 6). A candidate before 13
 * November 2026 posted it at the balance of the day it walked, so a
 * payment dated on or after the start that had reached the CRM by
 * then was counted twice, and an invoice paid in full by then got no
 * opening at all under its payment. The step hands every invoice the
 * ledger holds an opening for, and every invoice a receivable line
 * names that has no entry of its own, to LedgerPoster::settleOpening(),
 * which reverses an opening that stands at the wrong figure and
 * posts the right one. Called by hand on a candidate, after the
 * second:
 *
 *   wp eval 'TSSG\Works\Af\Upgrade\AfUpgradeSteps::settleOpenings();'
 */
final class AfUpgradeSteps
{
    /** The id of the last posting row the walk read; absent while no walk is under way. */
    public const NAME_LEGS_CURSOR = 'af_name_legs_cursor';

    /**
     * Where the walk of the openings stands, as '<phase>:<invoice id>':
     * o while it reads the invoices that hold an opening, d while it
     * reads the ones a receivable line names with no entry of their
     * own. Absent while no walk is under way.
     */
    public const OPENINGS_CURSOR = 'af_settle_openings_cursor';

    private const PHASE_OPENINGS  = 'o';
    private const PHASE_DOCUMENTS = 'd';

    /** Seconds one call walks for: the scheduler's own tick budget, which is private to SchedulerRunner. */
    private const BUDGET = 20;

    /** Posting rows read at a time. */
    private const BATCH = 100;

    // -- A site set up before the wizard

    public static function stampSetup(): void
    {
        if (BooksSetup::isLive()) {
            return;
        }

        if (!(new ChartService())->isReady() || (new PeriodService())->booksStartDate() === null || BooksSetup::progress() !== []) {
            Log::debug('[af] stampSetup: no chart with a start date, or the wizard is under way; Books is left for the wizard');

            return;
        }

        Settings::set(SettingKeys::AF_SETUP_COMPLETED, '1');
        Settings::set(AfSettings::BACKFILL_DONE, '1');
        Log::debug('[af] stampSetup: a chart and a start date exist, so Books is marked set up');
    }

    // -- An account number a statement row kept

    /**
     * 3.0.0: a line's kept cells hold an account or card number by its
     * last four, as the reader keeps them now (TableReader::keepable()).
     * Rows a rehearsal imported before kept the number whole, where
     * Works never holds one (BANKING.md, Stance; security pass 5, the
     * punchlist's section 7). Only rehearsal sites hold such lines.
     */
    public static function maskAccountNumbers(): void
    {
        // The free build carries no Banking, and so no line to mask.
        if (!class_exists(TableReader::class) || !class_exists(BankLineRepository::class)) {
            return;
        }

        $lines = new BankLineRepository();
        $after = 0;

        do {
            $rows = $lines->rawAfter($after, self::BATCH);

            foreach ($rows as $row) {
                $after = $row['id'];
                $cells = json_decode($row['raw'], true);
                if (!is_array($cells)) {
                    continue;
                }

                $kept = [];
                foreach ($cells as $header => $value) {
                    $kept[$header] = is_scalar($value) ? TableReader::keepable((string) $header, (string) $value) : $value;
                }

                if ($kept !== $cells) {
                    $lines->writeRaw($row['id'], (string) wp_json_encode($kept));
                }
            }
        } while (count($rows) === self::BATCH);
    }

    // -- The names on open lines

    public static function nameOpenLegs(): void
    {
        if (Settings::string(self::NAME_LEGS_CURSOR, '') === '') {
            Settings::set(self::NAME_LEGS_CURSOR, '0');
        }

        self::walk(microtime(true) + self::BUDGET);
    }

    /**
     * Take a walk that is under way further, within the tick's
     * deadline and this class's own budget; nothing while none is.
     * Answers how many posting rows it changed something for.
     */
    public static function continueNaming(?float $deadline): int
    {
        if (Settings::string(self::NAME_LEGS_CURSOR, '') === '') {
            return 0;
        }

        $own = microtime(true) + self::BUDGET;

        return self::walk($deadline === null ? $own : min($deadline, $own));
    }

    private static function walk(float $deadline): int
    {
        $step = self::class . '::nameOpenLegs';

        // Before Books is live nothing has posted.
        if (!BooksSetup::isLive()) {
            Settings::delete(self::NAME_LEGS_CURSOR);
            UpgradeRunner::settle($step);

            return 0;
        }

        $postings = new PostingRepository();
        $namer    = new LegNamer();
        $poster   = DocumentPoster::immediate();
        $cursor   = (int) Settings::string(self::NAME_LEGS_CURSOR, '0');
        $named    = 0;
        $reposted = 0;
        $finished = false;

        while (!$finished && microtime(true) < $deadline) {
            $rows = $postings->findAfter($cursor, self::BATCH);

            foreach ($rows as $row) {
                $cursor = (int) $row->id;
                $result = $namer->nameRow($row);

                if ($result === LegNamer::NAMED) {
                    $named++;
                } elseif ($result === LegNamer::MISMATCH && self::repost($poster, (string) $row->source_type, (int) $row->source_id)) {
                    $reposted++;
                }
            }

            Settings::set(self::NAME_LEGS_CURSOR, (string) $cursor);
            $finished = count($rows) < self::BATCH;
        }

        if ($named > 0 || $reposted > 0) {
            ReportCache::bust();
        }

        if ($finished) {
            Settings::delete(self::NAME_LEGS_CURSOR);
            UpgradeRunner::settle($step);
            Log::debug('[af] nameOpenLegs reached the end. Entries named: ' . $named . '. Documents posted again: ' . $reposted . '.');
        } else {
            UpgradeRunner::owe($step);
            Log::debug('[af] nameOpenLegs stopped at posting row ' . $cursor . ' and goes on with the next tick. Entries named: ' . $named . '. Documents posted again: ' . $reposted . '.');
        }

        return $named + $reposted;
    }

    // -- Openings at the start date

    public static function settleOpenings(): void
    {
        if (Settings::string(self::OPENINGS_CURSOR, '') === '') {
            Settings::set(self::OPENINGS_CURSOR, self::PHASE_OPENINGS . ':0');
        }

        self::walkOpenings(microtime(true) + self::BUDGET);
    }

    /**
     * Take a walk of the openings that is under way further, within
     * the tick's deadline and this class's own budget; nothing while
     * none is. Answers how many openings it posted.
     */
    public static function continueOpenings(?float $deadline): int
    {
        if (Settings::string(self::OPENINGS_CURSOR, '') === '') {
            return 0;
        }

        $own = microtime(true) + self::BUDGET;

        return self::walkOpenings($deadline === null ? $own : min($deadline, $own));
    }

    private static function walkOpenings(float $deadline): int
    {
        $step  = self::class . '::settleOpenings';
        $chart = new ChartService();

        // Before Books is live nothing has posted.
        if (!BooksSetup::isLive()) {
            Settings::delete(self::OPENINGS_CURSOR);
            UpgradeRunner::settle($step);

            return 0;
        }

        // The figure is a sum over the names the first step writes.
        if (Settings::string(self::NAME_LEGS_CURSOR, '') !== '') {
            UpgradeRunner::owe($step);

            return 0;
        }

        [$phase, $cursor] = self::openingsCursor();
        $postings = new PostingRepository();
        $lines    = new JournalLineRepository();
        $poster   = new LedgerPoster();
        $ar       = (int) $chart->systemAccount(SystemAccounts::AR)->id;
        $posted   = 0;
        $failed   = 0;
        $finished = false;

        while (!$finished && microtime(true) < $deadline) {
            $ids = $phase === self::PHASE_OPENINGS
                ? $postings->openingSourceIds(Posting::SOURCE_INVOICE, $cursor, self::BATCH)
                : $lines->documentsWithoutPosting($ar, Posting::SOURCE_INVOICE, $cursor, self::BATCH);

            $cut = false;
            foreach ($ids as $invoiceId) {
                if (microtime(true) >= $deadline) {
                    $cut = true;
                    break;
                }

                $result = $poster->settleOpening($invoiceId);
                $cursor = $invoiceId;
                $posted += $result === LedgerPoster::POSTED ? 1 : 0;
                $failed += $result === LedgerPoster::FAILED ? 1 : 0;
            }

            if (!$cut && count($ids) < self::BATCH) {
                if ($phase === self::PHASE_OPENINGS) {
                    $phase  = self::PHASE_DOCUMENTS;
                    $cursor = 0;
                } else {
                    $finished = true;
                }
            }

            Settings::set(self::OPENINGS_CURSOR, $phase . ':' . $cursor);
        }

        if ($posted > 0) {
            ReportCache::bust();
        }

        if ($finished) {
            Settings::delete(self::OPENINGS_CURSOR);
            UpgradeRunner::settle($step);
            Log::debug('[af] settleOpenings reached the end. Openings posted at what the invoice owed on the start date: ' . $posted . '. Failed: ' . $failed . '.');
        } else {
            UpgradeRunner::owe($step);
            Log::debug('[af] settleOpenings stopped at ' . $phase . ':' . $cursor . ' and goes on with the next tick. Openings posted: ' . $posted . '. Failed: ' . $failed . '.');
        }

        return $posted;
    }

    /** @return array{0: string, 1: int} the phase and the last invoice id read */
    private static function openingsCursor(): array
    {
        $parts = explode(':', Settings::string(self::OPENINGS_CURSOR, self::PHASE_OPENINGS . ':0'), 2);
        $phase = ($parts[0] ?? '') === self::PHASE_DOCUMENTS ? self::PHASE_DOCUMENTS : self::PHASE_OPENINGS;

        return [$phase, max(0, (int) ($parts[1] ?? 0))];
    }

    // -- Books' own documents

    /**
     * Post one of Books' own documents again when its entry no
     * longer holds the lines it maps to. True when an entry was
     * posted. A CRM document is not reposted from here: the billing
     * walk owns its state, and a refund's or a credit's cash leg may
     * be matched to a statement line.
     */
    private static function repost(DocumentPoster $poster, string $sourceType, int $sourceId): bool
    {
        $document = match ($sourceType) {
            Posting::SOURCE_BILL_PAYMENT  => BillPayment::find($sourceId),
            Posting::SOURCE_VENDOR_CREDIT => VendorCredit::find($sourceId),
            Posting::SOURCE_BILL          => Bill::find($sourceId),
            Posting::SOURCE_EXPENSE       => Expense::find($sourceId),
            default                       => null,
        };

        if (!$document instanceof AbstractModel || !$document instanceof PostsToLedger) {
            Log::debug('[af] nameOpenLegs: ' . $sourceType . ' ' . $sourceId . ' no longer maps to its entry and is left for the walk');

            return false;
        }

        return $poster->post($document) === LedgerPoster::POSTED;
    }
}
