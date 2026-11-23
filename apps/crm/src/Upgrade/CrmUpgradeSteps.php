<?php
// src/Upgrade/CrmUpgradeSteps.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Upgrade;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\UpgradeRunner;
use TSSG\Works\Crm\CrmApp;
use TSSG\Works\Crm\Database\Tables\InvoiceTable;
use TSSG\Works\Crm\Database\Tables\ProposalTable;
use TSSG\Works\Crm\Database\Tables\ServiceLogTable;
use TSSG\Works\Crm\Database\Tables\ServiceVisitTable;
use TSSG\Works\Crm\Database\Tables\SurveyResponseTable;
use TSSG\Works\Crm\Database\Tables\TestimonialTable;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Model\ProposalLineItem;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\MeetingRepository;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Crm\Repository\ProposalLineItemRepository;
use TSSG\Works\Crm\Repository\ReceiptRepository;
use TSSG\Works\Crm\Repository\ServiceRepository;
use TSSG\Works\Crm\Repository\ServiceVisitRepository;
use TSSG\Works\Crm\Service\ServiceBillingService;
use TSSG\Works\Crm\Service\ServiceVisitService;
use TSSG\Works\Database\Tables\ActivityLogTable;
use TSSG\Works\Database\Tables\CalendarEntryTable;
use TSSG\Works\Database\Tables\CalendarSequenceTable;
use TSSG\Works\Database\Tables\FilesTable;
use TSSG\Works\Database\Tables\MessageLogTable;
use TSSG\Works\Database\Tables\MessageQueueTable;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Service\CalendarReconciler;
use TSSG\Works\Utils\CalculationUtils;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;

/**
 * The CRM's upgrade steps, for changes dbDelta cannot express:
 * CrmApp::upgradeSteps() lists them by version and UpgradeRunner
 * runs each once, in order, between the stored and the running
 * version, after its own steps for that version. Every step is
 * idempotent, since a failed pass retries from the start, and one
 * that needs a class the free build lacks owes itself to the runner
 * (UpgradeRunner::owe()) and returns, to run again on every later
 * pass until a build that carries the class settles it. The 1.1.0
 * and 1.1.3 steps ran in UpgradeRunner itself until the CRM became
 * an app; the runner keeps its own. The 2.0.0 steps are the
 * namespace move's and the app grant's (MIGRATION.md, Step 5); the
 * 3.0.0 steps repair consolidation's copied payments (CRM_V2.md,
 * section 18), carry each document's tax onto its lines and each
 * late fee line's kind (section 11), and hold a paid recurring
 * source the generator left a full cycle or more behind (section 21).
 */
final class CrmUpgradeSteps
{
    /** When copyInvoiceTaxToLines() finished, so a retried pass does not run it again. */
    private const LINE_TAX_DONE = 'tssg_works_crm_line_tax_done';

    /** When backfillAppGrant() finished, so a retried pass grants nothing again. */
    private const GRANT_BACKFILL_DONE = 'tssg_works_crm_grant_backfilled';

    /**
     * Where a CRM class name is stored as text, table class and
     * column: the polymorphic columns of core's tables, the queue's
     * gate class, and the two source_type columns of the CRM's own
     * that hold a full class name beside their short keys.
     */
    private const STORED_CLASS_COLUMNS = [
        [ActivityLogTable::class, 'loggable_type'],
        [FilesTable::class, 'attachable_type'],
        [MessageQueueTable::class, 'subject_model'],
        [MessageQueueTable::class, 'recipient_model'],
        [MessageQueueTable::class, 'gate_class'],
        [MessageLogTable::class, 'recipient_model'],
        [CalendarEntryTable::class, 'subject_model'],
        [CalendarSequenceTable::class, 'subject_model'],
        [SurveyResponseTable::class, 'source_type'],
        [TestimonialTable::class, 'source_type'],
    ];

    /** Documents the per-line tax step reads at a time. */
    private const TAX_BATCH = 200;

    /** The directories whose classes 1.x stored by name, relative to the CRM's src/. */
    private const STORED_CLASS_DIRS = ['Model', 'Service', 'Triggers'];

    /** The namespace the moved classes left; the CRM's own follows it. */
    private const OLD_NAMESPACE = 'TSSG\\Works\\';

    // -- 3.0.0

    /**
     * 3.0.0: consolidation used to copy each original's payments onto
     * the consolidated invoice and leave the originals in place, so the
     * money counted twice in a ledger and in the payments export
     * (CRM_V2.md, section 18). Each copy, the consolidated invoice's
     * payment whose note reads "Transferred from <original>", is paired
     * with its original by amount, method, Stripe ids and the paid time
     * (unless the original has none, when the copy's was stamped "now").
     * The original moves onto the consolidated invoice through the model,
     * so its updated_at runs on the site's clock the walk reads, and the
     * copy is deleted for good: a soft delete would still count in the
     * sums, and a copy never had a receipt (one that has is left alone).
     * The totals do not move, since the swap keeps the consolidated
     * invoice's sum; refunds stay where they are. Originals are read
     * oldest first, so a chain of consolidations repairs link by link. A
     * second run finds no copy. Names no class the free build strips.
     * With $apply false it only reports, for a dry run by hand.
     *
     * @return list<string> one line per pair found
     */
    public static function dedupeConsolidatedPayments(bool $apply = true): array
    {
        $payments = new PaymentRepository();
        $receipts = new ReceiptRepository();
        $found    = [];

        foreach ((new InvoiceRepository())->findConsolidatedOriginals() as $original) {
            $targetId = (int) $original->consolidated_into_id;
            $note     = 'Transferred from ' . ($original->reference_number ?? $original->id);
            $copies   = array_values(array_filter(
                $payments->findByInvoice($targetId),
                static fn(Payment $p): bool => $p->type === Payment::TYPE_PAYMENT && (string) $p->reference_note === $note
            ));

            foreach ($payments->findByInvoice((int) $original->id) as $paid) {
                if ($paid->type !== Payment::TYPE_PAYMENT || $paid->status !== Payment::STATUS_COMPLETED) {
                    continue;
                }

                foreach ($copies as $i => $copy) {
                    if (!self::isCopyOf($copy, $paid) || $receipts->findByPaymentIds([(int) $copy->id]) !== []) {
                        continue;
                    }

                    unset($copies[$i]);
                    $found[] = 'Payment ' . $paid->id . ' moves from ' . ($original->reference_number ?? $original->id)
                        . ' to invoice ' . $targetId . '; its copy ' . $copy->id . ' is deleted';

                    if ($apply) {
                        $paid->invoice_id = $targetId;
                        $paid->save();
                        $copy->forceDelete();
                    }

                    break;
                }
            }
        }

        if ($found !== []) {
            Log::debug('[CrmUpgradeSteps] consolidated payments: ' . count($found) . ($apply ? ' repaired' : ' found'));
        }

        return $found;
    }

    /**
     * 3.0.0: per-line tax (CRM_V2.md, section 11). Until now a
     * document carried one rate and one tax amount and its lines said
     * nothing. Every invoice and proposal that charged tax hands it to
     * its lines: each line taxable at the document's rate, the amount
     * it was taxed on (its amount less its share of the discount, the
     * shares by largest remainder as the totals compute them), and
     * its share of the stored tax amount, allocated by those taxable
     * amounts through Money::allocate(), so the lines sum to the
     * stored figure to the cent and no total moves. On a proposal the
     * lines that count are the ones its total counts: selected and
     * not struck. A document with no rate charged no line tax, so its
     * lines become not taxable.
     *
     * A preset stores no tax amount to share and its lines seed a
     * switch, nothing more: they keep the column's default, on,
     * whatever rate the preset names, which is how a preset applied
     * before this release taxed the lines it made.
     *
     * A document any line of which already carries a rate is left
     * alone, and so is one with no lines, so a second run changes
     * nothing. Names no class the free build strips. With $apply
     * false it only reports, for a dry run by hand.
     *
     * @return list<string> one line per kind of document, with what was done
     */
    public static function copyInvoiceTaxToLines(bool $apply = true): array
    {
        // Run once, and stamped when it has: the runner runs every step
        // again when a later one fails, and by then people have made
        // documents under per-line tax that the predicates cannot tell
        // from older ones (a labour-only invoice with every line switched
        // off, a draft whose rate is still 0). Until pass 5 of the
        // security review a retried pass taxed the first and untaxed the
        // second (R6 M9).
        if ($apply && get_option(self::LINE_TAX_DONE)) {
            return ['per-line tax: done already, ' . (string) get_option(self::LINE_TAX_DONE)];
        }

        $report = [];

        foreach ([
            'invoices'  => [new InvoiceLineItemRepository(), InvoiceTable::tableName()],
            'proposals' => [new ProposalLineItemRepository(), ProposalTable::tableName()],
        ] as $label => [$lines, $parentTable]) {
            $taxed = 0;
            $after = 0;

            do {
                $parents = $lines->parentsOwedLineTax($parentTable, $after, self::TAX_BATCH);

                foreach ($parents as $parent) {
                    $after = (int) $parent['id'];
                    $taxed++;

                    if ($apply) {
                        self::taxLinesOf($parent, $lines);
                    }
                }
            } while (count($parents) === self::TAX_BATCH);

            $untaxed  = $apply ? $lines->untaxUnderUntaxedParents($parentTable) : 0;
            $report[] = $label . ': ' . $taxed . ($apply ? ' given their tax by line, ' . $untaxed . ' lines of untaxed ones switched off' : ' to give their tax by line');
        }

        Log::debug('[CrmUpgradeSteps] per-line tax: ' . implode('; ', $report));

        if ($apply) {
            update_option(self::LINE_TAX_DONE, current_time('mysql'), false);
        }

        return $report;
    }

    /**
     * One document's stored tax onto its counted lines. The pass at
     * the document's rate gives each line the amount it was taxed
     * on; the stored tax amount, not a recomputed one, is then shared
     * by those amounts, so what the document charged is what its
     * lines carry.
     *
     * @param array{id: string, tax_rate: string, tax_amount: string, discount_amount: string, discount_is_percent: string} $parent
     */
    private static function taxLinesOf(array $parent, InvoiceLineItemRepository|ProposalLineItemRepository $lines): void
    {
        $items = [];
        foreach ($lines->findByParent((int) $parent['id']) as $item) {
            if ($item instanceof ProposalLineItem && (!$item->isSelected() || $item->isRemoved())) {
                continue;
            }

            $items[(int) $item->id] = ['amount' => (float) ($item->amount ?? 0), 'taxable' => true];
        }

        if ($items === []) {
            return;
        }

        $rate     = CalculationUtils::percentString($parent['tax_rate']);
        $discount = CalculationUtils::applyDiscount(
            CalculationUtils::computeSubtotal($items),
            (float) $parent['discount_amount'],
            !empty($parent['discount_is_percent'])
        );
        $pass     = CalculationUtils::computeLineTax($items, $discount, $rate)['lines'];

        $weights = [];
        foreach ($pass as $id => $line) {
            $weights[$id] = max(Money::fromDecimal($line['tax_base'], 'USD')->minor(), 0);
        }

        $stored = Money::fromDecimal(number_format((float) $parent['tax_amount'], 2, '.', ''), 'USD');
        $shares = $stored->minor() > 0 && array_sum($weights) > 0 ? $stored->allocate($weights) : [];

        foreach ($pass as $id => $line) {
            $lines->writeTax((int) $id, [
                'taxable'      => 1,
                'tax_rate'     => $rate,
                'tax_rate_ref' => null,
                'tax_base'     => $line['tax_base'],
                'tax_amount'   => isset($shares[$id]) ? $shares[$id]->toDecimal() : '0.00',
            ]);
        }
    }

    /**
     * 3.0.0: a late fee line takes line_kind late_fee, so the late
     * fee task and Books know it by its kind and never match a title
     * again (CRM_V2.md, section 11). It keeps the tax it was charged:
     * an issued invoice keeps what it charged. Runs before Books'
     * first backfill walk reads the lines. A second run finds none.
     */
    public static function backfillLineKinds(): void
    {
        $marked = (new InvoiceLineItemRepository())->markLateFeeLines();

        if ($marked > 0) {
            Log::debug('[CrmUpgradeSteps] late fee lines given their kind: ' . $marked);
        }
    }

    /**
     * 3.0.0: the generator used to pass over a recurring source the
     * client had paid, since it asked the edit lock, which counts
     * paid, so such a stream went quiet with its next date left where
     * it stood (CRM_V2.md, section 21). The generator bills from a
     * paid source again, and left alone it would bill every cycle the
     * stream missed, one a day, to a client who has heard nothing from
     * it in months and with nobody watching. This step holds each paid
     * source a full cycle or more behind: it clears the next date, so
     * the stream stays recurring and generates nothing, and says so on
     * the source's timeline. Setting the next invoice date on the
     * source resumes it. A source less than a cycle behind is left
     * alone and bills its one due cycle on the next run; a source
     * whose service is gone or out of contract is left for the
     * generator's own backstop, which stops it; and a second run finds
     * nothing to hold. Names no class the free build strips. With
     * $apply false it only reports, for a dry run by hand.
     *
     * @return list<string> one line per stream held
     */
    public static function holdPaidSourcesLeftBehind(bool $apply = true): array
    {
        $today = current_time('Y-m-d');
        $out   = [];

        foreach ((new InvoiceRepository())->findPaidSourcesBehind($today) as $source) {
            if ($source->recurring_service_id) {
                $service = Service::find((int) $source->recurring_service_id);
                if (!$service || $service->isDeleted() || !$service->contractActive()) {
                    continue;
                }
            }

            $from = (string) $source->next_generation_date;
            $last = $from;
            $due  = 1;

            // Bounded, for a cadence that cannot move.
            while ($due < 1000) {
                $following = $source->computeNextGenerationDate($last);
                if ($following === null || $following <= $last || $following > $today) {
                    break;
                }

                $last = $following;
                $due++;
            }

            if ($due < 2) {
                continue;
            }

            $ref   = (string) ($source->reference_number ?: '#' . (int) $source->id);
            $out[] = $ref . ': held, ' . $due . ' cycles due from ' . $from . ' to ' . $last . ' not generated';

            if (!$apply) {
                continue;
            }

            $source->next_generation_date = null;
            if (!$source->save()) {
                continue;
            }

            ActivityLog::recordAdmin(
                $source,
                InvoiceActivityLog::ACTION_RECURRING_SKIPPED,
                'Recurring billing paused: the generator passed over this paid invoice, and ' . $due . ' cycles due from '
                    . FormatUtils::date($from) . ' to ' . FormatUtils::date($last) . ' were not generated. Set the next invoice date'
                    . ' to resume, and bill those cycles by hand if they are owed.'
            );
        }

        if ($out !== []) {
            Log::debug('[CrmUpgradeSteps] paid recurring sources held, a full cycle or more behind: ' . count($out));
        }

        return $out;
    }

    /** Whether a payment row is the copy consolidation made of $paid. */
    private static function isCopyOf(Payment $copy, Payment $paid): bool
    {
        return round((float) $copy->amount, 2) === round((float) $paid->amount, 2)
            && (string) $copy->method === (string) $paid->method
            && (string) ($copy->stripe_session_id ?? '') === (string) ($paid->stripe_session_id ?? '')
            && (string) ($copy->stripe_payment_intent ?? '') === (string) ($paid->stripe_payment_intent ?? '')
            && ($paid->paid_at === null || (string) $copy->paid_at === (string) $paid->paid_at);
    }

    // -- 1.1.0

    /**
     * 1.1.0: every rescheduled visit names the first visit of its
     * chain, so a moved visit keeps its calendar UID without a walk
     * back through rescheduled_from.
     */
    public static function backfillVisitRoots(): void
    {
        (new ServiceVisitRepository())->backfillRootIds();
    }

    /**
     * 1.1.0: reschedule replacements and the visits of as-needed
     * services become manual in one pass; then a pass per recurring
     * service marks manual the generated visits off the grid its
     * visits were laid on (originalGrid()). Both need only classes
     * the free build carries, so a site that crosses 1.1.0 on free
     * has its origins when it returns to Pro. A visit added by hand
     * that fell on the grid cannot be told apart and stays
     * generated. A second run finds every generated visit on its
     * grid and changes nothing.
     */
    public static function backfillVisitOrigin(): void
    {
        $repo = new ServiceVisitRepository();
        $repo->backfillManualOrigin();

        foreach ($repo->serviceIdsWithGeneratedVisits() as $serviceId) {
            $service = Service::find($serviceId);
            if (!$service instanceof Service || !$service->isRecurring()) {
                continue;
            }

            $dates = $repo->generatedDatesForService($serviceId);
            if (empty($dates)) {
                continue;
            }

            $grid = self::originalGrid($service, $dates, $repo);

            $repo->markManual(array_keys(array_filter(
                $dates,
                static fn(string $date): bool => !isset($grid[$date])
            )));
        }
    }

    /**
     * The dates of $dates on the grid 1.0.11 laid them on. 1.0.11
     * phased the grid on the earliest visit of any origin, else on
     * the start date, so a visit added by hand before the first
     * generated one re-phased the cadence around itself (E2), and
     * every daily run from then on extended the re-phased grid
     * alone: the hand-add's grid keeps growing while the client's
     * stops at the horizon it had that day. The earliest visit is
     * therefore not the anchor to trust, and nor is the larger grid
     * once a period has passed.
     *
     * Creation order tells them apart. When the earliest visit was
     * created after another of the service's visits (a higher id),
     * it was added by hand ahead of a grid already laid, and the
     * client's grid is the one the earliest-created visit still
     * scheduled from today on sits on; that decides, whatever the
     * counts.
     *
     * Otherwise, or when no such visit is left (1.0.11 had already
     * pruned the client's future, or the client's grid has fully
     * passed), counts decide. Of the start date, the earliest visit
     * on or after it and the earliest visit, the one whose grid
     * holds the most of the visits wins, and the start date takes a
     * tie, since it is where the generator first laid the client's
     * grid.
     *
     * Those three are tried first, in that order, so a tie still goes
     * to the start date. They need not include the client's phase:
     * a start moved off the grid and a second grid re-phased by a
     * hand-added earlier visit leave it out of all three. So every
     * other phase the dates hold is tried as well: the earliest date
     * no grid tried so far holds anchors the next, until every date
     * is on one. That is one walk per distinct phase, for any
     * frequency, and a month-end drift that moves a monthly phase
     * counts as its own. (Bucketing the dates by their remainder
     * would not do: a quarterly and an annual phase that share a
     * day of the month land in one bucket.)
     *
     * @param array<int, string> $byId visit id => Y-m-d, ascending by date
     * @return array<string, true>
     */
    private static function originalGrid(Service $service, array $byId, ServiceVisitRepository $repo): array
    {
        $dates   = array_values($byId);
        $firstId = (int) array_key_first($byId);

        if ($firstId > min(array_keys($byId))) {
            $anchor = $repo->earliestCreatedUpcomingBefore(
                (int) $service->id,
                $firstId,
                current_time('Y-m-d')
            );

            if ($anchor !== null) {
                return $service->gridDatesAmong($anchor, $dates);
            }
        }

        $start      = (string) ($service->start_date ?? '');
        $candidates = [];

        if ($start !== '') {
            $candidates[] = $start;

            foreach ($dates as $date) {
                if ($date >= $start) {
                    $candidates[] = $date;
                    break;
                }
            }
        }

        $candidates[] = $dates[0];

        $best    = [];
        $covered = [];
        $tried   = [];

        $try = static function (string $anchor) use ($service, $dates, &$best, &$covered, &$tried): void {
            if (isset($tried[$anchor])) {
                return;
            }
            $tried[$anchor] = true;

            $grid = $service->gridDatesAmong($anchor, $dates);
            if (count($grid) > count($best)) {
                $best = $grid;
            }

            $covered += $grid;
        };

        foreach ($candidates as $anchor) {
            $try($anchor);
        }

        foreach ($dates as $date) {
            if (!isset($covered[$date])) {
                $try($date);

                // A walk that somehow misses its own anchor still
                // moves the loop on.
                $covered[$date] = true;
            }
        }

        return $best;
    }

    /**
     * 1.1.0: idx_assigned left the visit schema as the left prefix
     * of idx_assigned_date, and dbDelta never drops an index.
     */
    public static function dropVisitAssignedIndex(): void
    {
        ServiceVisitTable::dropIndexIfExists('idx_assigned');
    }

    /**
     * 1.1.0: idx_job_date replaced idx_job on service logs, which
     * was its left prefix. The old index carries the job foreign key
     * until the new one is there, so it goes only once dbDelta has
     * added idx_job_date; a pass that finds it missing leaves idx_job
     * for the next pass rather than fail the drop.
     */
    public static function dropServiceLogJobIndex(): void
    {
        if (ServiceLogTable::hasIndex('idx_job_date')) {
            ServiceLogTable::dropIndexIfExists('idx_job');
        }
    }

    /**
     * 1.1.0: meetings had no owner before host_user_id. An existing
     * one takes its job's lead, or stays NULL.
     */
    public static function backfillMeetingHosts(): void
    {
        (new MeetingRepository())->backfillHostsFromJobLead();
    }

    /**
     * 1.1.0: completing a service never ended its stream before, so
     * a completed service kept its future visits and the daily run
     * kept adding more. Each one now ends as completing it does:
     * future visits with no log go, logged ones stay.
     * findByStatus() reads every job type, so projects are skipped.
     *
     * The visit engine is not in the free build, so there the step
     * is owed until Pro runs it. The services cannot change on free
     * meanwhile (it has no service editor or generator), and a visit
     * that has passed by then simply stays as history. A site with
     * no completed service (every fresh install) has nothing to
     * stop, so the step settles on any build rather than leaving
     * itself owed for good.
     */
    public static function stopCompletedServices(): void
    {
        $services = array_filter(
            (new ServiceRepository())->findByStatus(Service::STATUS_COMPLETE),
            static fn($job): bool => $job instanceof Service
        );

        if ($services === []) {
            UpgradeRunner::settle(__METHOD__);
            return;
        }

        if (!class_exists(ServiceVisitService::class)) {
            UpgradeRunner::owe(__METHOD__);
            return;
        }

        foreach ($services as $service) {
            ServiceVisitService::stopFuture($service);
        }

        UpgradeRunner::settle(__METHOD__);
    }

    /**
     * 1.1.0: bring every service still running up to what the
     * update fixes, on the state 1.0.11 left behind, rather than only
     * on the next change someone makes:
     *
     * - A moved visit's original whose replacement 1.0.11 pruned off
     *   a new cadence (E1) still holds its grid day, so the generator
     *   skipped it and the day stayed empty. clearOrphanedMoves()
     *   frees it, and the generator refills it now.
     * - Reminders 1.0.11 queued stayed addressed to whoever was the
     *   client, contact or lead when they were queued (E8).
     *   reconcileVisitReminders() re-addresses them.
     * - 1.0.11 generated visits for a draft service (one with no
     *   client yet), which 1.1.0 never does (generationHorizon()), so
     *   a draft is reconciled instead: its cadence is empty, so its
     *   generated, log-less, unbilled future visits go with their
     *   reminders and calendar rows, and the reminder pass covers
     *   whatever the prune keeps.
     *
     * Each writes only on a change, so a retried pass is safe. The
     * calendar rows are left to the rebuild queued next. Owed on the
     * free build, which has no visit engine; settled on a site with
     * no live service.
     */
    public static function convergeLiveServices(): void
    {
        $services = array_filter(
            (new ServiceRepository())->findNotComplete(),
            static fn($job): bool => $job instanceof Service
        );

        if ($services === []) {
            UpgradeRunner::settle(__METHOD__);
            return;
        }

        if (!class_exists(ServiceVisitService::class)) {
            UpgradeRunner::owe(__METHOD__);
            return;
        }

        foreach ($services as $service) {
            if ($service->isDraft()) {
                ServiceVisitService::clearOrphanedMoves($service);
                ServiceVisitService::reconcile($service);
            } elseif (ServiceVisitService::clearOrphanedMoves($service) > 0) {
                ServiceVisitService::generateThrough($service);
            }

            ServiceVisitService::reconcileVisitReminders($service);
        }

        UpgradeRunner::settle(__METHOD__);
    }

    // -- 1.1.3

    /**
     * 1.1.3: a service's status is its billing, but until now the
     * daily StartScheduledJobs also set a service active once its
     * start date came, so a service never billed read active, and one
     * whose billing was stopped flipped back the next day. Every
     * service not in the trash takes what its billing says: active
     * while its source invoice recurs, inactive otherwise. Writes
     * only a change, so a retried pass is safe. Owed on the free
     * build, which has no service billing; settled on a site with no
     * service.
     */
    public static function convergeServiceBilling(): void
    {
        $services = array_filter(
            (new ServiceRepository())->findNotComplete(),
            static fn($job): bool => $job instanceof Service && !$job->isDraft()
        );

        if ($services === []) {
            UpgradeRunner::settle(__METHOD__);
            return;
        }

        if (!class_exists(ServiceBillingService::class)) {
            UpgradeRunner::owe(__METHOD__);
            return;
        }

        foreach ($services as $service) {
            $source  = ServiceBillingService::sourceFor($service);
            $billing = $source && !$source->isDeleted() && $source->isRecurring();
            $status  = $billing ? Service::STATUS_ACTIVE : Service::STATUS_INACTIVE;

            if ($service->status !== $status) {
                $service->status = $status;
                $service->save();
            }
        }

        UpgradeRunner::settle(__METHOD__);
    }

    // -- 2.0.0

    /**
     * 2.0.0: every holder of the field tier gets the CRM's grant
     * (ROLES.md, Upgrade), so nobody loses a page they could open
     * in 1.x. A WordPress administrator holds every grant through
     * the user_has_cap backstop and is left alone. A user who
     * holds the grant is skipped.
     *
     * It runs once and records that it ran. A pass that failed after
     * it ran it again on the retry, and gave the CRM back to anyone a
     * Works Admin had taken it from in the gap, a Books-only member
     * among them: removing a grant leaves no cap behind to tell the
     * two apart (security pass 5, R11 G3-1).
     */
    public static function backfillAppGrant(): void
    {
        if (get_option(self::GRANT_BACKFILL_DONE)) {
            return;
        }

        foreach (get_users(['capability' => Access::CAP_FIELD]) as $user) {
            if (!empty($user->caps[CrmApp::GRANT]) || user_can($user, 'manage_options')) {
                continue;
            }

            $user->add_cap(CrmApp::GRANT);
        }

        update_option(self::GRANT_BACKFILL_DONE, current_time('mysql'), false);
    }

    /**
     * 2.0.0: the namespace move left the CRM's class names stored
     * as text (MIGRATION.md, Step 5): TSSG\Works\Model\Invoice and
     * the rest in STORED_CLASS_COLUMNS, and in the calendar's retry
     * map and rebuild jobs. One UPDATE per column, bounded to the
     * names the CRM's tree carries (movedNames()), so a core class
     * under TSSG\Works\Model\ is never touched; IGNORE, since the
     * queue's dedup key and the calendar's subject key include the
     * column and a row written under the new name in the gap would
     * otherwise abort the step. A second run matches nothing.
     */
    public static function rewriteStoredClassNames(): void
    {
        global $wpdb;

        $names = self::movedNames();

        if ($names === []) {
            return;
        }

        $old   = array_keys($names);
        $start = strlen(self::OLD_NAMESPACE) + 1;

        foreach (self::STORED_CLASS_COLUMNS as [$table, $column]) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- an upgrade pass over polymorphic columns, prepared and bounded
            $wpdb->query($wpdb->prepare(
                'UPDATE IGNORE %i SET %i = CONCAT(%s, SUBSTRING(%i, %d)) WHERE %i IN ('
                    . implode(', ', array_fill(0, count($old), '%s')) . ')',
                $table::tableName(),
                $column,
                CrmApp::NAMESPACE,
                $column,
                $start,
                $column,
                ...$old
            ));
        }

        self::rewriteCalendarOptions($names);
    }

    /**
     * The classes the move renamed, old name => new name: every
     * class file under the CRM's STORED_CLASS_DIRS, which 1.x held
     * at the same path under core's namespace. A name a core class
     * still answers to is left out, so the rewrite can never take
     * one of core's.
     *
     * @return array<string, string>
     */
    private static function movedNames(): array
    {
        $names = [];

        foreach (self::STORED_CLASS_DIRS as $dir) {
            foreach (glob(CrmApp::dir() . 'src/' . $dir . '/*.php') ?: [] as $file) {
                $short = basename($file, '.php');
                $old   = self::OLD_NAMESPACE . $dir . '\\' . $short;

                if (!class_exists($old)) {
                    $names[$old] = CrmApp::NAMESPACE . $dir . '\\' . $short;
                }
            }
        }

        return $names;
    }

    /**
     * The calendar's retry map (keys of <class>#<id>) and rebuild
     * jobs (each a model) under the reconciler's own lock, since the
     * tick may be draining them; a busy lock is logged and the pass
     * goes on, the entries left dropping as unknown subjects, which
     * the next full rebuild makes good.
     *
     * @param array<string, string> $names old => new
     */
    private static function rewriteCalendarOptions(array $names): void
    {
        if (!Lock::acquire(CalendarReconciler::RETRY_LOCK, 10, 5)) {
            Log::debug('[CrmUpgradeSteps] calendar retry lock busy; its class names are left as they were');
            return;
        }

        try {
            $retry = get_option(CalendarReconciler::RETRY_OPTION);

            if (is_array($retry)) {
                $map = [];

                foreach ($retry as $key => $stamp) {
                    [$class, $id] = array_pad(explode('#', (string) $key, 2), 2, '');

                    $map[($names[$class] ?? $class) . '#' . $id] = $stamp;
                }

                if ($map !== $retry) {
                    update_option(CalendarReconciler::RETRY_OPTION, $map, false);
                }
            }

            $jobs = get_option(CalendarReconciler::REBUILD_OPTION);

            if (is_array($jobs)) {
                $changed = false;

                foreach ($jobs as $index => $job) {
                    $model = is_array($job) ? (string) ($job['model'] ?? '') : '';

                    if (isset($names[$model])) {
                        $jobs[$index]['model'] = $names[$model];
                        $changed               = true;
                    }
                }

                if ($changed) {
                    update_option(CalendarReconciler::REBUILD_OPTION, $jobs, false);
                }
            }
        } finally {
            Lock::release(CalendarReconciler::RETRY_LOCK);
        }
    }
}
