<?php
// src/Ledger/LegNamer.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\BillPayment;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Model\VendorCredit;
use TSSG\Works\Af\Repository\JournalLineRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\BillingSource;
use TSSG\Works\Events\Billing\CreditSnapshot;
use TSSG\Works\Utils\Log;

/**
 * Writes the document a receivable or payable line belongs to into
 * lines that were posted without it (modules/reports.md 3 and 14).
 * Two things leave a line unnamed that has a document. An entry
 * posted before the lines carried one, which is every entry of a
 * site that ran a release candidate. And a leg whose document the
 * CRM hands over by reference (a carried Previous Balance, a credit
 * note's two invoices) when that reference had not posted yet: the
 * walk reads documents in the order they last changed, so an invoice
 * can post before the earlier one it carries.
 *
 * nameRow() takes one posting row, maps its document as it stands
 * and, where the entry that stands for it holds the same lines in
 * the same order (account, side, amount), writes the document, the
 * job and the item into the columns that are empty, through
 * JournalLineRepository::nameDocument(), the one write a posted line
 * takes. Where the lines differ it writes nothing and says so: the
 * caller decides whether the document posts again. waitingOn() is
 * the poster's call after an invoice posts, for the entries whose
 * unnamed receivable lines mention its reference. Nothing here moves
 * a figure, and every call is safe to make twice.
 */
final class LegNamer
{
    public const NAMED    = 'named';
    public const NOTHING  = 'nothing';
    public const MISMATCH = 'mismatch';

    private ChartService $chart;
    private EntryMapper $mapper;
    private DocumentMapper $documents;
    private PostingRepository $postings;
    private JournalLineRepository $lines;

    public function __construct(?EntryMapper $mapper = null, ?DocumentMapper $documents = null)
    {
        $this->chart     = new ChartService();
        $this->mapper    = $mapper ?? new EntryMapper($this->chart);
        $this->documents = $documents ?? new DocumentMapper($this->chart);
        $this->postings  = new PostingRepository();
        $this->lines     = new JournalLineRepository();
    }

    // -- One posting row

    /**
     * NAMED when a column was written, NOTHING when the entry already
     * says all its document can, when nothing stands for the row or
     * when its source has no open leg, MISMATCH when the document as
     * it maps now is not the entry that stands.
     */
    public function nameRow(Posting $row): string
    {
        if (!$row->isPosted() || $row->isVoid()) {
            return self::NOTHING;
        }

        $entry = JournalEntry::find((int) $row->journal_id);
        if (!$entry instanceof JournalEntry || $entry->isReversal() || $entry->isReversed()) {
            return self::NOTHING;
        }

        $sourceType = (string) $row->source_type;
        $sourceId   = (int) $row->source_id;

        // A payment has no snapshot to ask for by id, and needs none:
        // its one receivable line belongs to the invoice the row's
        // reference names.
        if ($sourceType === Posting::SOURCE_PAYMENT) {
            return $this->namePayment($entry, (string) ($row->reference ?? ''));
        }

        try {
            $draft = $this->draftFor($row, $entry, $sourceType, $sourceId);
        } catch (LedgerException $e) {
            Log::debug('[af] naming ' . $sourceType . ' ' . $sourceId . ': the document did not map: ' . $e->getMessage());

            return self::NOTHING;
        }

        return $draft === null ? self::NOTHING : $this->nameEntry($entry, $draft);
    }

    /**
     * The entry's lines against a draft's, in order. The same count
     * and, line by line, the same account, side and amount: then
     * what the draft names goes into the lines that lack it.
     */
    public function nameEntry(JournalEntry $entry, EntryDraft $draft): string
    {
        $currency = (string) $entry->currency;
        $held     = array_values($entry->lines());
        $wanted   = array_values($draft->lines);

        if (count($held) !== count($wanted)) {
            return self::MISMATCH;
        }

        foreach ($held as $index => $line) {
            $mapped = $wanted[$index];
            $debit  = $mapped->debit?->toDecimal() ?? '0.00';
            $credit = $mapped->credit?->toDecimal() ?? '0.00';

            if ((int) $line->account_id !== $mapped->accountId
                || $line->debit($currency)->toDecimal() !== $debit
                || $line->credit($currency)->toDecimal() !== $credit
            ) {
                return self::MISMATCH;
            }
        }

        $written = 0;
        foreach ($held as $index => $line) {
            $mapped   = $wanted[$index];
            $written += $this->lines->nameDocument(
                (int) $line->id,
                $mapped->namesDocument() ? $mapped->docType : null,
                $mapped->namesDocument() ? $mapped->docId : null,
                $mapped->jobRef,
                $mapped->itemRef
            );
        }

        if ($written > 0) {
            Log::debug('[af] named ' . $written . ' column(s) on the lines of ' . $entry->reference);
        }

        return $written > 0 ? self::NAMED : self::NOTHING;
    }

    // -- Legs that waited for a reference

    /**
     * After an invoice posts: the standing entries whose unnamed
     * receivable lines mention its reference are mapped again, now
     * that the postings table resolves it. The mention only finds
     * the candidates; the mapper decides what each line names.
     * Answers how many entries gained a name.
     */
    public function waitingOn(string $reference): int
    {
        $reference = trim($reference);
        if ($reference === '' || !BooksSetup::isLive()) {
            return 0;
        }

        $ar    = (int) $this->chart->systemAccount(SystemAccounts::AR)->id;
        $named = 0;

        foreach ($this->lines->entriesWaitingOn($ar, $reference) as $entryId) {
            $row = $this->postings->findByJournalId($entryId);
            if ($row instanceof Posting && $this->nameRow($row) === self::NAMED) {
                $named++;
            }
        }

        return $named;
    }

    // -- The document as it maps now

    private function draftFor(Posting $row, JournalEntry $entry, string $sourceType, int $sourceId): ?EntryDraft
    {
        switch ($sourceType) {
            case Posting::SOURCE_INVOICE:
                $invoice = $this->mapper->invoiceSnapshot($sourceId);
                if ($invoice === null) {
                    return null;
                }

                return $row->isOpening() ? $this->mapper->openingFor($invoice) : $this->mapper->forInvoice($invoice);

            case Posting::SOURCE_CREDIT_NOTE:
                $credit = $this->creditSnapshot($entry, $sourceId);
                if ($credit === null) {
                    return null;
                }

                return $row->isOpening() ? $this->mapper->openingForCredit($credit) : $this->mapper->forCredit($credit);

            case Posting::SOURCE_EXPENSE:
                $document = Expense::find($sourceId);
                break;

            case Posting::SOURCE_BILL:
                $document = Bill::find($sourceId);
                break;

            case Posting::SOURCE_BILL_PAYMENT:
                $document = BillPayment::find($sourceId);
                break;

            case Posting::SOURCE_VENDOR_CREDIT:
                $document = VendorCredit::find($sourceId);
                break;

            default:
                // A payout, a trip, a tax payment and a statement line
                // put nothing on either account that a document owns.
                return null;
        }

        return $document instanceof PostsToLedger && $document->isPostable() ? $this->documents->draftFor($document) : null;
    }

    /**
     * A credit note as the CRM holds it. The contract lists a
     * client's credits and has no lookup by id, so the client comes
     * from the entry's own lines.
     */
    private function creditSnapshot(JournalEntry $entry, int $creditId): ?CreditSnapshot
    {
        $billing = Apps::provider(BillingSource::class);
        if (!$billing instanceof BillingSource) {
            return null;
        }

        $clients = [];
        foreach ($entry->lines() as $line) {
            $client = (int) ($line->client_ref ?? 0);
            if ($client > 0) {
                $clients[$client] = true;
            }
        }

        foreach (array_keys($clients) as $clientId) {
            foreach ($billing->creditsForClient($clientId) as $credit) {
                if ((int) $credit->id === $creditId) {
                    return $credit;
                }
            }
        }

        return null;
    }

    /** A payment's or a reopening refund's receivable line names the invoice it was paid on. */
    private function namePayment(JournalEntry $entry, string $invoiceReference): string
    {
        $invoiceId = $invoiceReference === '' ? null : $this->postings->sourceIdForReference(Posting::SOURCE_INVOICE, $invoiceReference);
        if ($invoiceId === null || !BooksSetup::isLive()) {
            return self::NOTHING;
        }

        $ar      = (int) $this->chart->systemAccount(SystemAccounts::AR)->id;
        $written = 0;
        foreach ($entry->lines() as $line) {
            if ((int) $line->account_id === $ar) {
                $written += $this->lines->nameDocument((int) $line->id, Posting::SOURCE_INVOICE, $invoiceId);
            }
        }

        return $written > 0 ? self::NAMED : self::NOTHING;
    }
}
