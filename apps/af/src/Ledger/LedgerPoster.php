<?php
// src/Ledger/LedgerPoster.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Repository\ClientAliasRepository;
use TSSG\Works\Af\Repository\JournalEntryRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Database\Transaction;
use TSSG\Works\Events\AbstractDomainEvent;
use TSSG\Works\Events\Billing\AbstractSnapshot;
use TSSG\Works\Events\Billing\BillingDocumentSnapshot;
use TSSG\Works\Events\Billing\ClientCreated;
use TSSG\Works\Events\Billing\ClientMerged;
use TSSG\Works\Events\Billing\CreditNoteApplied;
use TSSG\Works\Events\Billing\CreditNoteIssued;
use TSSG\Works\Events\Billing\CreditNoteRefunded;
use TSSG\Works\Events\Billing\CreditNoteVoided;
use TSSG\Works\Events\Billing\CreditSnapshot;
use TSSG\Works\Events\Billing\InvoiceDeleted;
use TSSG\Works\Events\Billing\InvoiceEdited;
use TSSG\Works\Events\Billing\InvoiceIssued;
use TSSG\Works\Events\Billing\InvoiceVoided;
use TSSG\Works\Events\Billing\PaymentRecorded;
use TSSG\Works\Events\Billing\PaymentRefunded;
use TSSG\Works\Events\Billing\PaymentSnapshot;
use TSSG\Works\Events\Billing\PaymentTransferred;
use TSSG\Works\Events\Billing\PayoutSettled;
use TSSG\Works\Events\Billing\PayoutSnapshot;
use TSSG\Works\Events\Billing\PromoRedeemed;
use TSSG\Works\Events\DomainEvent;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;

/**
 * The five steps of POSTING.md 4 for one revision of one source: claim
 * the (source_type, source_id, revision) row, reverse the source's
 * live entry, post the new one, store its id, all but the claim in one
 * transaction with the row locked, so two deliveries of one state post
 * it once and a crash leaves a complete pair or a claimed row the walk
 * finishes. Safe to run twice and safe to never run: a listener and
 * the walk hand in the same snapshot and arrive at the same unit.
 *
 * The static on*() methods are the listeners AfApp::listeners() names,
 * one per billing event; each hands its event to post() and swallows
 * what it throws, because a ledger failure never breaks the CRM's own
 * request. Books' own documents arrive through DocumentPoster as units
 * built the same way (modules/expenses.md 5), so the rules below hold
 * for an expense as for an invoice. The engine stands down until
 * Books setup is finished (Setup\BooksSetup::isLive(), modules/setup.md
 * 5, The hold), claiming nothing, though the chart exists from the
 * wizard's third step: the first walk after Finish posts the history.
 * A void (cancelled, superseded, deleted) reverses the live entry under
 * the key void: plus the revision it cancels; a void with nothing live
 * claims no row. A payout has no identity of its own in the CRM, so its
 * rows are append-only and never reverse an earlier payout.
 *
 * After an invoice posts, the receivable legs that waited for its
 * reference are named (LegNamer::waitingOn(), modules/reports.md 3):
 * a carried balance or a credit note names its invoice through the
 * postings table, which holds the reference only once the invoice
 * has posted, and the walk reads documents in the order they changed.
 *
 * An invoice dated before the Books start date holds one opening
 * entry, at what it owed on that date (POSTING.md 6). The figure is
 * today's balance and what the ledger has taken off the receivable
 * since, so it is right only once the money on the invoice has
 * posted. The poster therefore notes every invoice whose receivable
 * another document's entry moved (takeMoved()) and settleOpening()
 * maps each again. An event settles at once. The walk's poster
 * (forWalk()) holds an opening back from the invoice stream and
 * notes the invoice instead, and the walk settles what was noted
 * once its payments and credits are read to the end, so a backfill
 * posts each opening once, at the figure that stands.
 */
final class LedgerPoster
{
    public const POSTED  = 'posted';
    public const SKIPPED = 'skipped';
    public const FAILED  = 'failed';

    private ChartService $chart;
    private EntryMapper $mapper;
    private JournalService $journal;
    private PostingRepository $postings;
    private JournalEntryRepository $entries;
    private ?JournalEntry $lastEntry = null;

    /** @var array<int, true> invoices whose opening may no longer be the figure that stands, until takeMoved() */
    private array $moved = [];

    /** The walk's poster: an opening is noted for settleOpening() where the invoice stream would post it. */
    private bool $holdsOpenings = false;

    /** True inside settleOpening(), where a held opening posts. */
    private bool $settling = false;

    public function __construct(?EntryMapper $mapper = null)
    {
        $this->chart    = new ChartService();
        $this->mapper   = $mapper ?? new EntryMapper($this->chart);
        $this->journal  = new JournalService();
        $this->postings = new PostingRepository();
        $this->entries  = new JournalEntryRepository();
    }

    /**
     * The poster the walk reads its streams with. It meets an invoice
     * before the payments and credits on it, so an opening posted
     * from the invoice stream would stand at today's balance and be
     * posted again once the money arrived. This poster notes the
     * invoice instead (takeMoved()) and leaves the entry to
     * settleOpening().
     */
    public static function forWalk(): self
    {
        $poster                = new self();
        $poster->holdsOpenings = true;

        return $poster;
    }

    // -- Listeners

    public static function onInvoiceIssued(InvoiceIssued $event): void
    {
        self::handle($event);
    }

    public static function onInvoiceEdited(InvoiceEdited $event): void
    {
        self::handle($event);
    }

    public static function onInvoiceVoided(InvoiceVoided $event): void
    {
        self::handle($event);
    }

    public static function onInvoiceDeleted(InvoiceDeleted $event): void
    {
        self::handle($event);
    }

    public static function onPaymentRecorded(PaymentRecorded $event): void
    {
        self::handle($event);
    }

    public static function onPaymentRefunded(PaymentRefunded $event): void
    {
        self::handle($event);
    }

    /**
     * Consolidation moved the payment to another invoice. Its fingerprint
     * carries the invoice reference, so the entry under the old reference
     * reverses and the payment posts again under the new one.
     */
    public static function onPaymentTransferred(PaymentTransferred $event): void
    {
        self::handle($event);
    }

    public static function onCreditNoteIssued(CreditNoteIssued $event): void
    {
        self::handle($event);
    }

    public static function onCreditNoteApplied(CreditNoteApplied $event): void
    {
        self::handle($event);
    }

    public static function onCreditNoteRefunded(CreditNoteRefunded $event): void
    {
        self::handle($event);
    }

    public static function onCreditNoteVoided(CreditNoteVoided $event): void
    {
        self::handle($event);
    }

    public static function onPayoutSettled(PayoutSettled $event): void
    {
        self::handle($event);
    }

    /** A merge adds an alias row; lines keep the client they were posted with (LEDGER.md 3.2). */
    public static function onClientMerged(ClientMerged $event): void
    {
        try {
            (new ClientAliasRepository())->record($event->mergedId, $event->survivingId, $event->occurredAt());
            Log::debug('[af] client ' . $event->mergedId . ' merged into ' . $event->survivingId);
        } catch (\Throwable $e) {
            Log::debug('[af] client merge ' . $event->mergedId . ' into ' . $event->survivingId . ' failed: ' . $e->getMessage());
        }
    }

    /** Nothing posts; the discount is in the invoice's revision (POSTING.md 3). */
    public static function onPromoRedeemed(PromoRedeemed $event): void
    {
        Log::debug('[af] promo ' . $event->code . ' redeemed on ' . $event->recordType . ' ' . $event->recordId);
    }

    /** Nothing posts; a client is a dimension the lines carry by id. */
    public static function onClientCreated(ClientCreated $event): void
    {
        Log::debug('[af] client ' . $event->party->id . ' created');
    }

    private static function handle(DomainEvent $event): void
    {
        try {
            self::post($event);
        } catch (\Throwable $e) {
            Log::debug('[af] ' . $event::NAME . ' for ' . $event->sourceType() . ' ' . $event->sourceId() . ' failed: ' . $e->getMessage());
        }
    }

    // -- Entry points

    /**
     * The fast path: an event the CRM dispatched in the request that
     * changed the document. Before Books setup is finished it stands
     * down here, ahead of the unit: a site that has not opened the
     * wizard has no chart to build one against, and building it
     * anyway logged every invoice as a failure it was not. The first
     * walk after Finish posts the history.
     */
    public static function post(DomainEvent $event): void
    {
        if (!BooksSetup::isLive()) {
            return;
        }

        $poster = new self();
        $unit   = $poster->unitForEvent($event);
        if ($unit !== null) {
            $poster->postUnit($unit);
        }

        foreach ($poster->takeMoved() as $invoiceId) {
            $poster->settleOpening($invoiceId);
        }
    }

    /** The walk's path: a snapshot read from the BillingSource, posted as if its event had arrived. */
    public function postSnapshot(AbstractSnapshot $snapshot): string
    {
        $unit = $this->unitForSnapshot($snapshot);

        return $unit === null ? self::SKIPPED : $this->postUnit($unit);
    }

    /** The walk's deleted stream: reverse what stands for a source the CRM no longer has. */
    public function postDeleted(string $sourceType, int $sourceId): string
    {
        return $this->postVoid($sourceType, $sourceId, $sourceType . ' ' . $sourceId);
    }

    /**
     * A void by name: reverse what stands for the source under void:
     * plus its live revision, which is how a trashed or voided Books
     * document leaves the ledger (DocumentPoster::void()); SKIPPED
     * while nothing stands.
     */
    public function postVoid(string $sourceType, int $sourceId, string $label): string
    {
        $unit = $this->voidUnit($sourceType, $sourceId, null, $label);

        return $unit === null ? self::SKIPPED : $this->postUnit($unit);
    }

    /**
     * The invoices noted since the last call, each once: those whose
     * receivable another document's entry moved, and those whose
     * opening this poster held back. The list is handed over and
     * forgotten; the caller settles each (settleOpening()).
     *
     * @return list<int>
     */
    public function takeMoved(): array
    {
        $ids         = array_keys($this->moved);
        $this->moved = [];

        return $ids;
    }

    /**
     * One invoice's opening entry brought to what the invoice owed on
     * the Books start date (POSTING.md 6). SKIPPED for an invoice the
     * ledger holds as a sale, for one dated on or after the start and
     * for one whose opening already stands at the figure, which is
     * every call but the first after the ledger caught up with the
     * money on the invoice. After a posting the invoice is read once
     * more: the opening names the legs that waited on its reference,
     * and another request may have posted on the invoice meanwhile,
     * either of which moves the figure. Three passes at most.
     */
    public function settleOpening(int $invoiceId): string
    {
        $start = $this->mapper->startDate();
        if ($invoiceId <= 0 || $start === null || !BooksSetup::isLive()) {
            return self::SKIPPED;
        }

        // The common case, read from the ledger alone: an invoice
        // posted as a sale has no opening to settle.
        $live = $this->livePosting(Posting::SOURCE_INVOICE, $invoiceId);
        if ($live !== null && !$live->isOpening()) {
            unset($this->moved[$invoiceId]);

            return self::SKIPPED;
        }

        $result         = self::SKIPPED;
        $this->settling = true;

        try {
            for ($pass = 0; $pass < 3; $pass++) {
                $snapshot = $this->mapper->invoiceSnapshot($invoiceId);
                $date     = $snapshot === null ? null : (EntryMapper::day($snapshot->issueDate) ?? EntryMapper::day($snapshot->updatedAt));
                if ($snapshot === null || $date === null || $date >= $start) {
                    break;
                }

                $unit   = $this->unitForInvoice($snapshot);
                $posted = $unit === null ? self::SKIPPED : $this->postUnit($unit);
                if ($posted !== self::POSTED) {
                    $result = $posted === self::FAILED ? self::FAILED : $result;
                    break;
                }

                $result = self::POSTED;
            }
        } finally {
            $this->settling = false;
            unset($this->moved[$invoiceId]);
        }

        return $result;
    }

    /**
     * The engine's one deliberate repost (modules/taxes.md 5, Assign):
     * the invoice's current snapshot mapped again and, when the lines
     * it would post differ from the live entry's, that entry reversed
     * and the document posted whole under the next repeat key, dated
     * as an edit is. The state has not changed, so keyed() would call
     * it a duplicate; the lines have, because a rate Books keeps now
     * explains tax that posted with none. SKIPPED when nothing
     * differs, when nothing stands for the document, and for any
     * source but an invoice: a refund's or a credit's entry is never
     * reposted, since its cash leg may be matched to a statement line.
     */
    public function repost(string $sourceType, int $sourceId): string
    {
        if ($sourceType !== Posting::SOURCE_INVOICE || !BooksSetup::isLive()) {
            return self::SKIPPED;
        }

        $snapshot = $this->mapper->invoiceSnapshot($sourceId);
        $unit     = $snapshot === null ? null : $this->unitForInvoice($snapshot);
        $live     = $this->livePosting($sourceType, $sourceId);

        if ($unit === null || $unit->isVoid() || $live === null || $live->isOpening()) {
            return self::SKIPPED;
        }

        // The document moved on since its entry posted: that is an
        // edit, and the ordinary path posts it.
        if (Posting::baseRevision((string) $live->revision) !== $unit->revision) {
            return $this->postUnit($unit);
        }

        $entry = $this->entries->find((int) $live->journal_id);
        if (!$entry instanceof JournalEntry || self::sameLines($entry, $unit->draft)) {
            return self::SKIPPED;
        }

        Log::debug('[af] reposting ' . self::logName($unit) . ' for its tax split');

        return $this->commit($unit->withRevision($this->nextRepeat($unit)));
    }

    /**
     * True when a draft would write the lines an entry already holds:
     * the same accounts, sides, amounts, parts and taxable amounts,
     * in any order.
     */
    private static function sameLines(JournalEntry $entry, EntryDraft $draft): bool
    {
        $currency = (string) $entry->currency;
        $held     = [];
        foreach ($entry->lines() as $line) {
            $held[] = implode('|', [
                (int) $line->account_id,
                $line->debit($currency)->toDecimal(),
                $line->credit($currency)->toDecimal(),
                (int) ($line->tax_component_id ?? 0),
                $line->taxBase($currency)?->toDecimal() ?? '',
            ]);
        }

        $wanted = [];
        foreach ($draft->lines as $line) {
            $wanted[] = implode('|', [
                $line->accountId,
                ($line->debit ?? Money::ofMinor(0, $currency))->toDecimal(),
                ($line->credit ?? Money::ofMinor(0, $currency))->toDecimal(),
                (int) ($line->taxComponentId ?? 0),
                $line->taxBase?->toDecimal() ?? '',
            ]);
        }

        sort($held);
        sort($wanted);

        return $held === $wanted;
    }

    /** The last entry this poster wrote, for the walk's log line. */
    public function lastEntry(): ?JournalEntry
    {
        return $this->lastEntry;
    }

    /** The revision of the source's posting that stands, or null while nothing does: what DocumentPoster keys an opening bill against. */
    public function standingRevision(string $sourceType, int $sourceId): ?string
    {
        $live = $this->livePosting($sourceType, $sourceId);

        return $live === null ? null : (string) $live->revision;
    }

    /**
     * The entry that stands for the source, or null while nothing
     * does: what a document asks a reconciled statement line about
     * before it changes (PostableDocument::reconciledRefusal()).
     */
    public function standingEntryId(string $sourceType, int $sourceId): ?int
    {
        $live = $this->livePosting($sourceType, $sourceId);

        return $live === null ? null : (int) $live->journal_id;
    }

    // -- Units

    private function unitForEvent(DomainEvent $event): ?PostingUnit
    {
        return match (true) {
            $event instanceof InvoiceIssued,
            $event instanceof InvoiceEdited      => $this->unitForInvoice($event->invoice),
            $event instanceof InvoiceVoided      => $this->voidUnit(Posting::SOURCE_INVOICE, $event->invoice->id, $event->previousRevision, $event->invoice->reference, $event->invoice),
            $event instanceof InvoiceDeleted     => $this->voidUnit(Posting::SOURCE_INVOICE, $event->invoiceId, $event->previousRevision, $event->reference),
            $event instanceof PaymentRecorded    => $this->unitForPayment($event->payment),
            $event instanceof PaymentRefunded    => $this->unitForPayment($event->refund),
            $event instanceof PaymentTransferred => $this->unitForPayment($event->payment),
            $event instanceof CreditNoteIssued,
            $event instanceof CreditNoteApplied,
            $event instanceof CreditNoteRefunded => $this->unitForCredit($event->credit),
            $event instanceof CreditNoteVoided   => $this->unitForCreditVoid($event->credit, $event->previousRevision),
            $event instanceof PayoutSettled      => $this->unitForPayout($event->payout),
            default                              => null,
        };
    }

    private function unitForSnapshot(AbstractSnapshot $snapshot): ?PostingUnit
    {
        return match (true) {
            $snapshot instanceof BillingDocumentSnapshot => $this->unitForInvoice($snapshot),
            $snapshot instanceof PaymentSnapshot         => $this->unitForPayment($snapshot),
            $snapshot instanceof CreditSnapshot          => $this->unitForCredit($snapshot),
            $snapshot instanceof PayoutSnapshot          => $this->unitForPayout($snapshot),
            default                                      => null,
        };
    }

    private function unitForInvoice(BillingDocumentSnapshot $s): ?PostingUnit
    {
        // A deposit refunded in full holds no money for its invoice, so
        // it voids like a cancelled one (POSTING.md 3, InvoiceVoided).
        if (in_array($s->status, ['cancelled', 'superseded'], true) || ($s->isDeposit && $s->status === 'refunded')) {
            return $this->voidUnit(Posting::SOURCE_INVOICE, $s->id, null, $s->reference, $s);
        }
        if ($s->status === 'unsent') {
            return null;
        }

        $revision = AbstractDomainEvent::revisionOf($s->fingerprint());
        $date     = EntryMapper::day($s->issueDate) ?? EntryMapper::day($s->updatedAt);
        $start    = $this->mapper->startDate();

        if ($start !== null && $date !== null && $date < $start) {
            $unit = $this->openingUnit($s);

            // The walk's invoice stream posts no opening: the invoice
            // is noted and settled after the money on it.
            if ($unit !== null && $this->holdsOpenings && !$this->settling) {
                $this->moved[$s->id] = true;

                return null;
            }

            return $unit;
        }

        $draft = $this->mapper->forInvoice($s);

        // An issued invoice that maps to nothing (no lines left, every
        // line 0.00, lines that net below zero, a currency the ledger
        // does not hold, a deposit that holds nothing) takes off what
        // it posted before, as DocumentPoster::post() does for Books'
        // own documents. Until pass 5 of the security review the entry
        // of its last revision stood (R1 L4).
        if ($draft === null) {
            return $this->voidUnit(Posting::SOURCE_INVOICE, $s->id, null, $s->reference, $s);
        }

        return new PostingUnit(Posting::SOURCE_INVOICE, $s->id, $revision, $draft, $s->reference, $s->issueDate, $s->dueDate, $s->reference);
    }

    /**
     * An invoice dated before the Books start date. Nothing of its
     * sale posts; its receivable is one opening entry at what it owed
     * on the start date (POSTING.md 6, SCOPE.md 10), which the mapper
     * works out from today's balance and what the ledger has taken
     * off the receivable since. An opening that stands at that figure
     * is left alone. One that does not is reversed and posted again,
     * a correction and never an edit: the ledger met the invoice
     * before the money on it, or the site walked before 13 November
     * 2026, when an opening was the balance of the day it posted. An
     * invoice that owed nothing on the start date holds no opening,
     * and one that stands for it comes off. An invoice the ledger
     * holds as a sale, dated before a start date that was set later,
     * is not touched.
     *
     * The key is the document's state with the figure and the row
     * the opening follows, under opening:, so two deliveries of one
     * state claim one row, and an opening posts again after a void
     * or at a figure it stood at once before.
     */
    private function openingUnit(BillingDocumentSnapshot $s): ?PostingUnit
    {
        $latest = $this->postings->latestPosted(Posting::SOURCE_INVOICE, $s->id);
        $entry  = $latest === null ? null : $this->entries->find((int) $latest->journal_id);
        $stands = $entry instanceof JournalEntry && !$entry->isReversal() && !$entry->isReversed();

        if ($stands && !$latest->isOpening()) {
            Log::debug('[af] ' . $s->reference . ' is dated before the Books start date and stands as a sale; not posted');

            return null;
        }

        $standing = $stands ? $entry : null;
        $owed     = $this->mapper->owedAtStart($s, $standing);
        $draft    = $this->mapper->openingAt($s, $owed);

        if ($draft === null) {
            return $standing === null ? null : $this->voidUnit(Posting::SOURCE_INVOICE, $s->id, null, $s->reference, $s);
        }
        if ($standing !== null && $this->mapper->receivableOf($standing)->compare($owed) === 0) {
            return null;
        }

        $key = AbstractDomainEvent::revisionOf($s->fingerprint() + [
            'opening' => $owed->toDecimal(),
            'after'   => $latest === null ? 0 : (int) $latest->id,
        ]);

        return new PostingUnit(
            Posting::SOURCE_INVOICE,
            $s->id,
            Posting::OPENING_PREFIX . $key,
            $draft,
            $s->reference,
            $s->issueDate,
            $s->dueDate,
            $s->reference
        );
    }

    /**
     * Whether the ledger holds an invoice dated before the Books start
     * date as the walk would leave it: its opening stands at what it
     * owed on the start date, or it owed nothing then and holds none.
     * The invoice's Ledger panel asks. An opening's key carries its
     * figure and the row it follows, so it is never the document's
     * own revision, and a panel that compared the two read every
     * opening as edited since it posted.
     */
    public function openingSettled(BillingDocumentSnapshot $s): bool
    {
        return $this->openingUnit($s) === null;
    }

    private function unitForPayment(PaymentSnapshot $s): ?PostingUnit
    {
        $date  = EntryMapper::day($s->paidAt) ?? EntryMapper::day($s->updatedAt);
        $start = $this->mapper->startDate();
        if ($start !== null && $date !== null && $date < $start) {
            return null;
        }

        $draft = $this->mapper->forPayment($s);

        return $draft === null ? null : new PostingUnit(
            Posting::SOURCE_PAYMENT,
            $s->id,
            AbstractDomainEvent::revisionOf($s->fingerprint()),
            $draft,
            'payment ' . $s->id . ' on ' . $s->invoiceReference,
            $date,
            null,
            $s->invoiceReference
        );
    }

    /**
     * A credit note posts its whole state on the day of its last
     * change (POSTING.md 3). One that arose before the Books start
     * date follows the rule of its own (unitForOpeningCredit()).
     */
    private function unitForCredit(CreditSnapshot $s): ?PostingUnit
    {
        if ($this->mapper->aroseBeforeStart($s)) {
            return $this->unitForOpeningCredit($s);
        }

        if ($s->status === 'voided') {
            return $this->voidUnit(Posting::SOURCE_CREDIT_NOTE, $s->id, null, $s->reference);
        }

        $date  = EntryMapper::day($s->updatedAt);
        $start = $this->mapper->startDate();
        if ($start !== null && $date !== null && $date < $start) {
            return null;
        }

        $draft = $this->mapper->forCredit($s);

        return $draft === null ? null : new PostingUnit(
            Posting::SOURCE_CREDIT_NOTE,
            $s->id,
            AbstractDomainEvent::revisionOf($s->fingerprint()),
            $draft,
            $s->reference,
            $date,
            null,
            $s->reference
        );
    }

    /**
     * A credit that arose before the Books start date, by what it
     * was on that date (modules/setup.md 5, Credits from before the
     * start date). The business owed the client that credit when the
     * books began, so it is an opening balance and never a return or
     * cash of the Books year.
     *
     * Applied, refunded or voided before the start date, it posts
     * nothing. Available, it posts its opening once: Opening Balance
     * Equity against Customer Credits on the day before the start
     * date. Applied or refunded on or after the start date, the
     * opening is reversed on the day of the change and the whole
     * state posts that day, the issuance still on Opening Balance
     * Equity, so the day nets to the move alone: Customer Credits
     * against the invoice's receivable, or against cash. Where the
     * ledger never met the credit while it was on account, the
     * opening posts first (PostingUnit::$first). Taken off its
     * invoice again, what stands is reversed that day and the
     * issuance posts alone, that day.
     *
     * The opening is never reversed on the day before the start
     * date, so the opening balance sheet stands. A credit a split
     * took from another (splitFromId) has no opening of its own: its
     * parent's stands on that day, and the parent's void takes it
     * off on the day of the split.
     */
    private function unitForOpeningCredit(CreditSnapshot $s): ?PostingUnit
    {
        if ($s->status === 'voided') {
            return $this->unitForCreditVoid($s, null);
        }

        $start   = $this->mapper->startDate();
        $changed = EntryMapper::day($s->updatedAt);
        $latest  = $this->postings->latestPosted(Posting::SOURCE_CREDIT_NOTE, $s->id);
        $opening = $latest === null && $s->splitFromId === null ? $this->creditOpeningUnit($s) : null;

        if ($s->status === 'available') {
            if ($opening !== null) {
                return $opening;
            }

            $live = $this->livePosting(Posting::SOURCE_CREDIT_NOTE, $s->id);
            if ($live !== null && $live->isOpening()) {
                return null;
            }
        } elseif ($changed !== null && $changed < $start) {
            return null;
        }

        $draft = $this->mapper->forCredit($s);

        return $draft === null ? null : new PostingUnit(
            Posting::SOURCE_CREDIT_NOTE,
            $s->id,
            AbstractDomainEvent::revisionOf($s->fingerprint()),
            $draft,
            $s->reference,
            $changed,
            null,
            $s->reference,
            false,
            $this->changeDay($changed),
            $opening
        );
    }

    /**
     * A voided credit: what stands for it is reversed under void:
     * plus the revision it cancels. For one that arose before the
     * Books start date the reversal is dated the day of the void,
     * and where the ledger never met the credit while it was on
     * account its opening posts first, so the opening balance sheet
     * holds the credit and the day of the void takes it off. Voided
     * before the start date, it posts nothing.
     */
    private function unitForCreditVoid(CreditSnapshot $s, ?string $previousRevision): ?PostingUnit
    {
        if (!$this->mapper->aroseBeforeStart($s)) {
            return $this->voidUnit(Posting::SOURCE_CREDIT_NOTE, $s->id, $previousRevision, $s->reference);
        }

        $changed = EntryMapper::day($s->updatedAt);
        if ($changed !== null && $changed < $this->mapper->startDate()) {
            return null;
        }

        $on = $this->changeDay($changed);

        if ($this->livePosting(Posting::SOURCE_CREDIT_NOTE, $s->id) !== null) {
            return $this->voidUnit(Posting::SOURCE_CREDIT_NOTE, $s->id, $previousRevision, $s->reference, null, $on);
        }

        $opening = $this->postings->latestPosted(Posting::SOURCE_CREDIT_NOTE, $s->id) === null && $s->splitFromId === null
            ? $this->creditOpeningUnit($s)
            : null;

        return $opening === null ? null : new PostingUnit(
            Posting::SOURCE_CREDIT_NOTE,
            $s->id,
            Posting::VOID_PREFIX . substr($opening->revision, strlen(Posting::OPENING_PREFIX)),
            null,
            $s->reference,
            $changed,
            null,
            $s->reference,
            false,
            $on,
            $opening
        );
    }

    /**
     * The opening of a credit from before the Books start date, keyed
     * opening: plus the sixteen characters of the credit as it stood
     * while on account, so the row is the same one whenever the
     * ledger first meets the credit, and is claimed once.
     */
    private function creditOpeningUnit(CreditSnapshot $s): ?PostingUnit
    {
        $draft = $this->mapper->openingForCredit($s);
        if ($draft === null) {
            return null;
        }

        $held = [
            'status'                    => 'available',
            'applied_invoice_reference' => null,
            'refund_payment_id'         => null,
            'refund_method'             => null,
        ] + $s->fingerprint();

        return new PostingUnit(
            Posting::SOURCE_CREDIT_NOTE,
            $s->id,
            Posting::OPENING_PREFIX . AbstractDomainEvent::revisionOf($held),
            $draft,
            $s->reference,
            EntryMapper::day($s->issuedOn),
            null,
            $s->reference
        );
    }

    /**
     * The day the reversal of what stood for such a credit is dated:
     * the day of the change, or null, the engine's rule, while that
     * day is locked, since a reversal a date was chosen for is
     * refused inside the lock where the engine's own is moved past
     * it.
     */
    private function changeDay(?string $changed): ?string
    {
        if ($changed === null) {
            return null;
        }

        $lock = (new PeriodService())->lockDate();

        return $lock === null || $changed > $lock ? $changed : null;
    }

    private function unitForPayout(PayoutSnapshot $s): ?PostingUnit
    {
        $draft = $this->mapper->forPayout($s);

        return $draft === null ? null : new PostingUnit(
            Posting::SOURCE_PAYOUT,
            0,
            AbstractDomainEvent::revisionOf($s->fingerprint()),
            $draft,
            'payout ' . $s->id,
            $s->arrivalDate,
            null,
            $s->id,
            true
        );
    }

    /**
     * A void: reverse the source's live entry under void: plus the
     * revision it cancels, the CRM's previous revision when the event
     * carries one, else the revision the ledger last posted. Nothing
     * live means nothing to do and no row. $reverseOn dates the
     * reversal where the caller has a day for it (a credit from
     * before the Books start date, voided).
     */
    private function voidUnit(string $sourceType, int $sourceId, ?string $previousRevision, string $label, ?BillingDocumentSnapshot $invoice = null, ?string $reverseOn = null): ?PostingUnit
    {
        $live = $this->livePosting($sourceType, $sourceId);
        if ($live === null) {
            Log::debug('[af] void of ' . $sourceType . ' ' . $sourceId . ': nothing live to reverse');

            return null;
        }

        // An opening's own key fills the column, so its void is keyed
        // by the sixteen characters after opening:.
        $cancels = $previousRevision ?? ($live->isOpening() ? substr((string) $live->revision, strlen(Posting::OPENING_PREFIX)) : (string) $live->revision);

        return new PostingUnit(
            $sourceType,
            $sourceId,
            Posting::VOID_PREFIX . $cancels,
            null,
            $label,
            $invoice?->issueDate ?? ($live->document_date === null ? null : (string) $live->document_date),
            $invoice?->dueDate ?? ($live->due_date === null ? null : (string) $live->due_date),
            $invoice?->reference ?? ($live->reference === null ? null : (string) $live->reference),
            false,
            $reverseOn ?? $this->mergedOpeningVoidDate($live, $invoice)
        );
    }

    /**
     * A merge supersedes an invoice the ledger held as an opening
     * receivable: its reversal is dated the void's day, so the opening
     * balance sheet stands, and the consolidated invoice's entry carries
     * its share (POSTING.md 3, InvoiceVoided). Null for every other
     * void, and when that day is locked (the engine's rule moves it).
     */
    private function mergedOpeningVoidDate(Posting $live, ?BillingDocumentSnapshot $invoice): ?string
    {
        if ($invoice === null || $invoice->consolidatedInto === null || !$live->isOpening()) {
            return null;
        }

        $date = EntryMapper::day($invoice->updatedAt);
        $lock = (new PeriodService())->lockDate();

        return $date !== null && ($lock === null || $date > $lock) ? $date : null;
    }

    // -- The five steps

    public function postUnit(PostingUnit $unit): string
    {
        if (!BooksSetup::isLive()) {
            Log::debug('[af] Books setup is not finished; ' . self::logName($unit) . ' waits for the walk');

            return self::SKIPPED;
        }

        // A unit that follows another posts it first, and waits while
        // that one cannot stand.
        if ($unit->first !== null && $this->postUnit($unit->first) === self::FAILED) {
            return self::FAILED;
        }

        $unit = $this->keyed($unit);
        if ($unit === null) {
            return self::SKIPPED;
        }

        return $this->commit($unit);
    }

    /** Steps one to five for a unit already under the key it posts with. */
    private function commit(PostingUnit $unit): string
    {
        $rowId = $this->postings->claim(
            $unit->sourceType,
            $unit->sourceId,
            $unit->revision,
            $unit->documentDate,
            $unit->dueDate,
            $unit->reference
        );

        try {
            $result = Transaction::run(function () use ($unit, $rowId): string {
                $row = $this->postings->lockForUpdate($rowId);
                if ($row === null) {
                    throw new LedgerException('The posting row could not be locked.');
                }
                if ($row['journal_id'] !== null) {
                    return self::SKIPPED;
                }

                $meta = [
                    'source_type' => $unit->sourceType,
                    'source_id'   => $unit->sourceId,
                    'revision'    => $unit->revision,
                ];

                $journalId = null;
                if (!$unit->appendOnly) {
                    $live = $this->livePosting($unit->sourceType, $unit->sourceId);
                    if ($live !== null) {
                        $entry    = $this->entries->find((int) $live->journal_id);
                        $reversal = $this->journal->reverse(
                            $entry,
                            'Reversal of ' . $entry->reference . ' (' . $unit->label . ')',
                            null,
                            $meta,
                            $unit->reverseOn
                        );
                        $journalId       = (int) $reversal->id;
                        $this->lastEntry = $reversal;
                        $this->noteMoved($unit, $reversal);
                    }
                }

                if ($unit->draft !== null) {
                    $entry = $this->journal->post($unit->draft);
                    LedgerActivityLog::recordFor(
                        $entry,
                        LedgerActivityLog::ACTION_POSTED,
                        'Posted ' . $unit->label,
                        $meta
                    );
                    $journalId       = (int) $entry->id;
                    $this->lastEntry = $entry;
                    $this->noteMoved($unit, $entry);
                }

                if ($journalId === null) {
                    throw new LedgerException('Nothing to post or reverse.');
                }

                $this->postings->setJournalId($rowId, $journalId);
                Log::debug('[af] posted ' . self::logName($unit) . ' revision ' . $unit->revision . ' as journal ' . $journalId);

                return self::POSTED;
            });
        } catch (\Throwable $e) {
            Log::debug('[af] posting ' . self::logName($unit) . ' revision ' . $unit->revision . ' failed: ' . $e->getMessage());

            return self::FAILED;
        }

        if ($result === self::POSTED && $unit->sourceType === Posting::SOURCE_INVOICE && $unit->draft !== null) {
            $named = $this->nameLegsWaitingOn((string) ($unit->reference ?? ''));

            // A leg that just took the name of an invoice held as an
            // opening is one more thing off its receivable since the
            // start date; the invoice is mapped again.
            if ($named > 0 && str_starts_with($unit->revision, Posting::OPENING_PREFIX)) {
                $this->moved[$unit->sourceId] = true;
            }
        }

        return $result;
    }

    /**
     * The invoices dated before the Books start date that an entry's
     * receivable lines name, the unit's own aside: a payment or a
     * credit note on such an invoice, and a balance another invoice
     * carries from it, each move its receivable, and its opening is
     * settled after (settleOpening()). A reversal names what its
     * entry named, so a payment taken back notes its invoice too.
     */
    private function noteMoved(PostingUnit $unit, JournalEntry $entry): void
    {
        if (!in_array($unit->sourceType, [Posting::SOURCE_INVOICE, Posting::SOURCE_PAYMENT, Posting::SOURCE_CREDIT_NOTE], true)) {
            return;
        }

        $ar  = (int) $this->chart->systemAccount(SystemAccounts::AR)->id;
        $own = $unit->sourceType === Posting::SOURCE_INVOICE ? $unit->sourceId : 0;

        foreach ($entry->lines() as $line) {
            $invoiceId = $line->docType() === Posting::SOURCE_INVOICE ? (int) $line->docId() : 0;
            if ((int) $line->account_id !== $ar || $invoiceId <= 0 || $invoiceId === $own || isset($this->moved[$invoiceId])) {
                continue;
            }
            if ($this->mapper->isBeforeStart($invoiceId)) {
                $this->moved[$invoiceId] = true;
            }
        }
    }

    /**
     * The receivable legs posted before this invoice was, which
     * could not name it then; answers how many entries took a name.
     * A failure here is logged and never undoes the posting: a name
     * is a convenience of the reports, the entry is the books.
     */
    private function nameLegsWaitingOn(string $reference): int
    {
        try {
            return (new LegNamer($this->mapper))->waitingOn($reference);
        } catch (\Throwable $e) {
            Log::debug('[af] naming the legs that waited on ' . $reference . ' failed: ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * The unit under the key it posts with, or null when there is
     * nothing to do. A revision with no completed row posts, or
     * finishes an interrupted claim, under its own key. A completed one
     * is a duplicate delivery while the ledger stands at it (the live
     * posting's revision, repeat mark aside), and so is any opening, a
     * payout, and a void while nothing stands live. Otherwise the
     * document has come back to a state that posted once and was
     * reversed when it moved on (an invoice edited and edited back, a
     * deposit cancelled and restored, one trashed, restored and trashed
     * again), and it posts again as revision~2, ~3...: the key is
     * written once, so the first row stays as it was and the ledger
     * follows the document instead of standing at the state it left.
     */
    private function keyed(PostingUnit $unit): ?PostingUnit
    {
        $existing = $this->postings->findByKey($unit->sourceType, $unit->sourceId, $unit->revision);
        if (!$existing?->isPosted()) {
            return $unit;
        }

        if ($unit->appendOnly || $existing->isOpening()) {
            return null;
        }

        $live = $this->livePosting($unit->sourceType, $unit->sourceId);

        // A void's key is used up once; it posts again only when the
        // document posted again since and something stands to reverse.
        if ($existing->isVoid()) {
            if ($live === null) {
                return null;
            }
        } elseif ($live !== null && Posting::baseRevision((string) $live->revision) === $unit->revision) {
            return null;
        }

        $repeat = $this->nextRepeat($unit);
        Log::debug('[af] ' . self::logName($unit) . ' is back at revision ' . $unit->revision . '; posting it again as ' . $repeat);

        return $unit->withRevision($repeat);
    }

    /** The first repeat key of a unit's revision not yet completed: revision~2, then ~3. */
    private function nextRepeat(PostingUnit $unit): string
    {
        $count = 2;
        while (($repeat = $this->postings->findByKey($unit->sourceType, $unit->sourceId, $unit->revision . Posting::REPEAT_MARK . $count)) !== null) {
            if (!$repeat->isPosted()) {
                break;
            }
            $count++;
        }

        return $unit->revision . Posting::REPEAT_MARK . $count;
    }

    /**
     * The source's latest completed posting whose entry still stands:
     * not a reversal and not reversed. Null when the source has nothing
     * live, after a void or before its first posting.
     */
    private function livePosting(string $sourceType, int $sourceId): ?Posting
    {
        $latest = $this->postings->latestPosted($sourceType, $sourceId);
        if ($latest === null) {
            return null;
        }

        $entry = $this->entries->find((int) $latest->journal_id);
        if (!$entry instanceof JournalEntry || $entry->isReversal() || $entry->isReversed()) {
            return null;
        }

        return $latest;
    }

    /**
     * A unit as the debug log names it: the document's reference, or
     * its type and id, never the label, which for a Books document
     * carries the payee and the memo (security pass 5, R1 S8).
     */
    private static function logName(PostingUnit $unit): string
    {
        return $unit->reference !== null && $unit->reference !== '' ? $unit->reference : $unit->sourceType . ' ' . $unit->sourceId;
    }
}
