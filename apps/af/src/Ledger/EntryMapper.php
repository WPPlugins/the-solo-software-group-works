<?php
// src/Ledger/EntryMapper.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Items\ItemAccounts;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Repository\JournalLineRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Tax\TaxSplit;
use TSSG\Works\Af\Tax\TaxSplitter;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\BillingSource;
use TSSG\Works\Events\Billing\BillingDocumentSnapshot;
use TSSG\Works\Events\Billing\CreditSnapshot;
use TSSG\Works\Events\Billing\PaymentSnapshot;
use TSSG\Works\Events\Billing\PayoutSnapshot;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;

/**
 * The debit and credit table of POSTING.md 3 for one snapshot,
 * accounts by system_key and never by name. Every amount is the
 * snapshot's stored figure as Money; a split (a write-off's tax share)
 * goes through Money::allocate(), so the parts sum to the stored cent.
 * A line posts to the default income account unless its kind or its
 * item says otherwise (incomeAccountFor()): a late fee to Late Fee
 * Income, a line picked from a Library item to the account that item
 * posts to, with the item on the line as item_ref.
 * The job an invoice bills (snapshot version 6) rides its receivable,
 * income, discount and tax lines as job_ref, and so do the lines that
 * give part of that sale back: a write-off refund's and a reduction
 * credit's (modules/reports.md 3 and 5).
 * A Previous Balance line whose carry is in effect (line_kind
 * carry_forward with carried_from, snapshot version 5) is no sale: it
 * credits the receivable, since the invoice it comes from booked the
 * sale and the debt only moves here (POSTING.md 3, Carried balances).
 * Tax is TaxSplitter's wherever it is written, in four places: the
 * invoice's own, the opening share of a merged invoice, a write-off
 * refund's share and a reduction credit's. Each tax line names its
 * part and the agency's sub-account and carries the amount the tax
 * was charged on (modules/taxes.md 5); tax no rate explains posts to
 * the parent Sales Tax Payable with no part, which is every document
 * while no rate was ever made. A credit note
 * posts its whole state in one entry (decided 3 November 2026): issued,
 * applied and refunded each build on the one before, since the walk
 * sees states, not events. One that arose before the Books start
 * date is issued against Opening Balance Equity whatever its kind,
 * with no return, no tax and no cash of the Books year, and posts
 * its own opening entry while it is on account
 * (modules/setup.md 5, Credits from before the start date). A document in another currency than the
 * ledger's waits for a rate (LEDGER.md 4.4) and maps to nothing. A
 * document before the Books start date maps to nothing, except an
 * open invoice, which maps to one opening receivable (POSTING.md 6).
 * Every line on Accounts Receivable names the invoice it belongs to
 * (modules/reports.md 3): an invoice's own receivable and its deposit
 * applied name the invoice, a carried Previous Balance the invoice it
 * came from, a payment and a refund that reopens the invoice paid, a
 * credit note the invoice it was drawn from and the one it was
 * applied to. The CRM hands the last three by reference, which the
 * postings table resolves; a reference the ledger has not posted yet
 * leaves its leg unnamed until it does (LegNamer::waitingOn()).
 */
final class EntryMapper
{
    private ChartService $chart;
    private ?BillingSource $billing;
    private PostingRepository $postings;
    private TaxSplitter $taxes;
    private ItemAccounts $items;
    private string $currency;
    private ?string $startDate;

    /** @var array<int, ?BillingDocumentSnapshot> */
    private array $invoices = [];

    public function __construct(?ChartService $chart = null, ?BillingSource $billing = null)
    {
        $this->chart    = $chart ?? new ChartService();
        $this->billing  = $billing ?? self::provider();
        $this->postings = new PostingRepository();
        $this->taxes    = new TaxSplitter();
        $this->items    = new ItemAccounts();
        $this->currency = strtoupper(Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD'));

        $start           = Settings::string(SettingKeys::AF_BOOKS_START_DATE, '');
        $this->startDate = JournalService::isDate($start) ? $start : null;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function startDate(): ?string
    {
        return $this->startDate;
    }

    // -- Invoices

    public function forInvoice(BillingDocumentSnapshot $s): ?EntryDraft
    {
        if (!$this->inLedgerCurrency($s->currency, $s->reference)) {
            return null;
        }

        $date  = self::day($s->issueDate) ?? self::day($s->updatedAt);
        $draft = new EntryDraft(JournalEntry::KIND_POSTING, $date, $this->currency, $s->reference, null, true);
        $total = $this->money($s->total);
        $ar    = $this->id(SystemAccounts::AR);
        $job   = self::job($s);

        if ($s->isDeposit) {
            // A deposit holds its total less the write-off refunds that
            // returned part of it (snapshot version 3); one refunded in
            // full voids instead (LedgerPoster::unitForInvoice()).
            $held = $total->minus($this->money($s->writtenOff));
            if ($held->isZero() || $held->isNegative()) {
                return null;
            }
            $draft->add(LineDraft::debit($ar, $held, $s->reference, clientRef: $this->client($s->clientId), jobRef: $job)->forDocument(Posting::SOURCE_INVOICE, $s->id));
            $draft->add(LineDraft::credit($this->id(SystemAccounts::CUSTOMER_DEPOSITS), $held, $s->reference, clientRef: $this->client($s->clientId)));

            return $draft;
        }

        if (!$total->isZero()) {
            $draft->add(LineDraft::debit($ar, $total, $s->reference, clientRef: $this->client($s->clientId), jobRef: $job)->forDocument(Posting::SOURCE_INVOICE, $s->id));
        }

        $discount = $this->money($s->discount);
        if (!$discount->isZero()) {
            $draft->add(LineDraft::debit($this->id(SystemAccounts::DISCOUNTS), $discount, 'Discount on ' . $s->reference, clientRef: $this->client($s->clientId), jobRef: $job));
        }

        foreach ($s->lines as $line) {
            $amount = $this->money((string) ($line['amount'] ?? '0'));
            if ($amount->isZero()) {
                continue;
            }

            // The balance of an earlier invoice, carried here: the
            // receivable above holds it as part of this total, so the
            // line gives it back to the receivable and the client's
            // debt stands once. The leg names the invoice it came
            // from, which is what LedgerQuery counts it toward
            // (carryLegs()).
            $from = self::carriedFrom($line);
            if ($from !== null) {
                $label = self::carriedLabel($from, $s->reference);
                $leg   = $amount->isNegative()
                    ? LineDraft::debit($ar, $amount->negate(), $label, clientRef: $this->client($s->clientId), jobRef: $job)
                    : LineDraft::credit($ar, $amount, $label, clientRef: $this->client($s->clientId), jobRef: $job);
                $draft->add($leg->forDocument(Posting::SOURCE_INVOICE, self::carriedFromId($line) ?? $this->invoiceIdFor($from)));
                continue;
            }

            $account     = $this->incomeAccountFor($line);
            $description = trim((string) ($line['description'] ?? ''));
            $description = $description === '' ? $s->reference : $description;
            $item        = isset($line['item_id']) && (int) $line['item_id'] > 0 ? (int) $line['item_id'] : null;

            if ($amount->isNegative()) {
                $draft->add(LineDraft::debit($account, $amount->negate(), $description, clientRef: $this->client($s->clientId), jobRef: $job, itemRef: $item));
            } else {
                $draft->add(LineDraft::credit($account, $amount, $description, clientRef: $this->client($s->clientId), jobRef: $job, itemRef: $item));
            }
        }

        $this->addTax($draft, $this->taxes->forInvoice($s), true, 'Sales tax on ' . $s->reference, $this->client($s->clientId), $job);

        // The parent of a deposit invoice relieves the deposit the CRM
        // allocated to it: the deposit's own entry put the money in
        // Customer Deposits, the final sale takes it out against the
        // receivable (POSTING.md 3, Deposit chain).
        $deposit = $this->money($s->depositApplied);
        if (!$deposit->isZero()) {
            $draft->add(LineDraft::debit($this->id(SystemAccounts::CUSTOMER_DEPOSITS), $deposit, 'Deposit applied to ' . $s->reference, clientRef: $this->client($s->clientId)));
            $draft->add(LineDraft::credit($ar, $deposit, 'Deposit applied to ' . $s->reference, clientRef: $this->client($s->clientId), jobRef: $job)->forDocument(Posting::SOURCE_INVOICE, $s->id));
        }

        foreach ($s->consolidatedFrom as $originalId) {
            $this->addOpeningShare($draft, (int) $originalId, $s);
        }

        // Lines that net below zero: the CRM holds such an invoice at
        // 0.00 (CalculationUtils::computeTotal()), and the lines left
        // to post cannot balance, so the entry was refused on every
        // run and the invoice walk stood on it for good. It holds
        // nothing, as the CRM says, and maps to nothing; whatever it
        // posted before comes off (security pass 5, R1 L5).
        if ($total->isZero() && $this->money($s->subtotal)->isNegative()) {
            Log::debug('[af] ' . $s->reference . ' nets below zero and the CRM holds it at 0.00; nothing posts');

            return null;
        }

        return $draft->lines === [] ? null : $draft;
    }

    /**
     * A merge folded in an invoice the ledger held as an opening
     * receivable (POSTING.md 3, InvoiceVoided): its sale was made before
     * the Books start date and lives in Opening Balance Equity, and what
     * settled it then never posted. Its total comes off the default
     * income account and Sales Tax Payable in its tax ratio, its opening
     * amount goes back to Opening Balance Equity, and the rest comes off
     * the receivable, so the consolidated invoice holds what the original
     * still owed.
     */
    private function addOpeningShare(EntryDraft $draft, int $originalId, BillingDocumentSnapshot $merged): void
    {
        $opening  = $this->openingAmount($originalId);
        $original = $opening === null ? null : $this->invoice($originalId);
        if ($original === null || !$this->inLedgerCurrency($original->currency, $original->reference)) {
            return;
        }

        $total           = $this->money($original->total);
        [$revenue, $tax] = $this->taxSplit($total, $original);
        $label           = 'Opening receivable ' . $original->reference . ' merged into ' . $merged->reference;
        $client          = $this->client($merged->clientId);
        $job             = self::job($merged);

        if (!$revenue->isZero()) {
            $draft->add(LineDraft::debit((int) $this->chart->defaultIncomeAccount()->id, $revenue, $label, clientRef: $client, jobRef: $job));
        }
        $this->addTax($draft, $this->taxes->forShare($tax, $original), false, $label, $client, $job);
        $draft->add(LineDraft::credit($this->id(SystemAccounts::OPENING_EQUITY), $opening, $label, clientRef: $client));

        // What the original had settled before the start date comes
        // off the merged invoice's receivable, so the leg is its own.
        $settled = $total->minus($opening);
        if ($settled->isNegative()) {
            $draft->add(LineDraft::debit($this->id(SystemAccounts::AR), $settled->negate(), $label, clientRef: $client, jobRef: $job)->forDocument(Posting::SOURCE_INVOICE, $merged->id));
        } elseif (!$settled->isZero()) {
            $draft->add(LineDraft::credit($this->id(SystemAccounts::AR), $settled, $label, clientRef: $client, jobRef: $job)->forDocument(Posting::SOURCE_INVOICE, $merged->id));
        }
    }

    /** The receivable an invoice's opening entry posted, or null when the ledger never held it as one. */
    private function openingAmount(int $invoiceId): ?Money
    {
        foreach ($this->postings->findBySource(Posting::SOURCE_INVOICE, $invoiceId) as $posting) {
            if (!$posting->isOpening()) {
                continue;
            }

            $entry = JournalEntry::find((int) $posting->journal_id);
            if (!$entry instanceof JournalEntry) {
                return null;
            }

            $amount = Money::ofMinor(0, $this->currency);
            foreach ($entry->lines() as $line) {
                if ((int) $line->account_id === $this->id(SystemAccounts::AR)) {
                    $amount = $amount->plus($line->debit($this->currency));
                }
            }

            return $amount->isZero() ? null : $amount;
        }

        return null;
    }

    /**
     * The one opening receivable an invoice dated before the Books
     * start date posts: what it owed on that date against Opening
     * Balance Equity, dated the day before the start (POSTING.md 6).
     * Null for an invoice that owed nothing then.
     */
    public function openingFor(BillingDocumentSnapshot $s): ?EntryDraft
    {
        return $this->openingAt($s, $this->owedAtStart($s, $this->standingOpening($s->id)));
    }

    /** The opening entry for a figure already worked out; null when it is not above zero. */
    public function openingAt(BillingDocumentSnapshot $s, Money $owed): ?EntryDraft
    {
        if ($this->startDate === null || !$this->inLedgerCurrency($s->currency, $s->reference)) {
            return null;
        }
        if ($owed->isZero() || $owed->isNegative()) {
            return null;
        }

        $date  = (new \DateTimeImmutable($this->startDate))->modify('-1 day')->format('Y-m-d');
        $draft = new EntryDraft(JournalEntry::KIND_OPENING, $date, $this->currency, 'Opening receivable ' . $s->reference, null, true);
        $draft->add(LineDraft::debit($this->id(SystemAccounts::AR), $owed, $s->reference, clientRef: $this->client($s->clientId))->forDocument(Posting::SOURCE_INVOICE, $s->id));
        $draft->add(LineDraft::credit($this->id(SystemAccounts::OPENING_EQUITY), $owed, 'Opening receivable ' . $s->reference, clientRef: $this->client($s->clientId)));

        return $draft;
    }

    /**
     * What an invoice dated before the Books start date owed on that
     * date, as the ledger can know it: what it owes today and what
     * the ledger has taken off its receivable since. A payment or an
     * applied credit dated on or after the start posts a receivable
     * leg of its own, so an opening at today's balance counted it
     * twice: after a 400.00 payment an invoice read 200.00 owed where
     * the CRM held 600.00, and one paid in full read 500.00 below
     * zero. Whatever the receivable holds for the invoice outside the
     * opening entry that stands for it is that movement; an opening
     * that was reversed cancels against its reversal. With this
     * figure as the opening, the receivable holds for the invoice
     * what the CRM says it owes, whenever the ledger first met it.
     */
    public function owedAtStart(BillingDocumentSnapshot $s, ?JournalEntry $standing): Money
    {
        $moved = (new JournalLineRepository())->documentNet(
            $this->id(SystemAccounts::AR),
            Posting::SOURCE_INVOICE,
            $s->id,
            $standing === null ? 0 : (int) $standing->id
        );

        return $this->money($s->balanceDue)->minus($this->money($moved));
    }

    /**
     * The opening entry that stands for an invoice: its latest
     * posting is an opening whose entry was not reversed. Null while
     * none stands.
     */
    public function standingOpening(int $invoiceId): ?JournalEntry
    {
        $latest = $this->postings->latestPosted(Posting::SOURCE_INVOICE, $invoiceId);
        if ($latest === null || !$latest->isOpening()) {
            return null;
        }

        $entry = JournalEntry::find((int) $latest->journal_id);

        return $entry instanceof JournalEntry && !$entry->isReversal() && !$entry->isReversed() ? $entry : null;
    }

    /**
     * True for an invoice dated before the Books start date, the only
     * kind that can hold an opening entry. Read from the snapshot
     * this mapper already holds where it has mapped the invoice or a
     * payment on it.
     */
    public function isBeforeStart(int $invoiceId): bool
    {
        $invoice = $this->startDate === null ? null : $this->invoice($invoiceId);
        $date    = $invoice === null ? null : (self::day($invoice->issueDate) ?? self::day($invoice->updatedAt));

        return $date !== null && $date < $this->startDate;
    }

    /** What an entry puts on Accounts Receivable, debits less credits: an opening entry's figure. */
    public function receivableOf(JournalEntry $entry): Money
    {
        $ar     = $this->id(SystemAccounts::AR);
        $amount = Money::ofMinor(0, $this->currency);

        foreach ($entry->lines() as $line) {
            if ((int) $line->account_id === $ar) {
                $amount = $amount->plus($line->debit($this->currency))->minus($line->credit($this->currency));
            }
        }

        return $amount;
    }

    // -- Carried balances

    /**
     * The reference of the invoice whose balance a line carries, or
     * null for every other line. The CRM names it only while the carry
     * is in effect, so a line that lost its invoice posts as a line.
     *
     * @param array<string, mixed> $line
     */
    public static function carriedFrom(array $line): ?string
    {
        $from = trim((string) ($line['carried_from'] ?? ''));

        return ($line['line_kind'] ?? '') === 'carry_forward' && $from !== '' ? $from : null;
    }

    /**
     * The id of the invoice whose balance a line carries, where the
     * snapshot hands one over beside the reference. An invoice dated
     * before the Books start date that owes nothing has no posting
     * row for a reference to resolve through, so only the id can name
     * the leg that came off it. Null from a snapshot that carries the
     * reference alone.
     *
     * @param array<string, mixed> $line
     */
    public static function carriedFromId(array $line): ?int
    {
        $id = (int) ($line['carried_from_id'] ?? 0);

        return ($line['line_kind'] ?? '') === 'carry_forward' && $id > 0 ? $id : null;
    }

    /** The description of the receivable leg a carried balance posts, which LedgerQuery reads it back by. */
    public static function carriedLabel(string $from, string $into): string
    {
        return 'Previous balance of ' . $from . ' carried to ' . $into;
    }

    /**
     * What an invoice billed of its own: its total less the balances
     * its lines carry from earlier invoices, which are no part of its
     * sale and carry none of its tax.
     */
    private function ownTotal(BillingDocumentSnapshot $invoice): Money
    {
        $total = $this->money($invoice->total);

        foreach ($invoice->lines as $line) {
            if (self::carriedFrom($line) !== null) {
                $total = $total->minus($this->money((string) ($line['amount'] ?? '0')));
            }
        }

        return $total;
    }

    // -- Payments and refunds

    public function forPayment(PaymentSnapshot $s): ?EntryDraft
    {
        if ($s->status !== 'completed') {
            return null;
        }
        if ($s->creditNoteReference !== null) {
            // The cash leg of a credit note the client was paid out;
            // the credit's own state posts it (POSTING.md 3).
            return null;
        }

        $signed = $this->money($s->amount);
        if ($signed->isZero()) {
            return null;
        }

        $invoice  = $this->invoice($s->invoiceId);

        // Money on an invoice in another currency waits with its invoice
        // for a rate (LEDGER.md 4.4). Until pass 5 of the security review
        // it posted the foreign figure as the ledger's own (R1 L6).
        if ($invoice !== null && !$this->inLedgerCurrency($invoice->currency, $s->invoiceReference)) {
            return null;
        }

        $client   = $invoice ? $this->client($invoice->clientId) : null;
        $date     = self::day($s->paidAt) ?? self::day($s->updatedAt);
        $cash     = $this->cashAccount($s->method);
        $ar       = $this->id(SystemAccounts::AR);
        $amount   = $signed->isNegative() ? $signed->negate() : $signed;
        $isRefund = $signed->isNegative();

        if (!$isRefund) {
            $draft = new EntryDraft(JournalEntry::KIND_POSTING, $date, $this->currency, 'Payment on ' . $s->invoiceReference, null, true);
            $draft->add(LineDraft::debit($cash, $amount, 'Payment on ' . $s->invoiceReference, clientRef: $client));
            $draft->add(LineDraft::credit($ar, $amount, 'Payment on ' . $s->invoiceReference, clientRef: $client)->forDocument(Posting::SOURCE_INVOICE, $s->invoiceId));

            return $draft;
        }

        $draft = new EntryDraft(JournalEntry::KIND_POSTING, $date, $this->currency, 'Refund on ' . $s->invoiceReference, null, true);

        // No sale was booked on a deposit, so a refund on one never
        // reaches Sales Returns: it reopens the deposit's receivable,
        // and a deposit refunded in full then voids (POSTING.md 3).
        if ($s->refundKind === 'writeoff' && !($invoice && $invoice->isDeposit)) {
            // The debt stayed closed and the sale shrinks: revenue and
            // tax take the refund in the invoice's own ratio.
            // Both come off the job the invoice billed, as its sale
            // went onto it.
            [$revenue, $tax] = $this->taxSplit($amount, $invoice);
            $job             = $invoice === null ? null : self::job($invoice);
            if (!$revenue->isZero()) {
                $draft->add(LineDraft::debit($this->id(SystemAccounts::RETURNS), $revenue, 'Refund on ' . $s->invoiceReference, clientRef: $client, jobRef: $job));
            }
            if ($invoice !== null) {
                $this->addTax($draft, $this->taxes->forShare($tax, $invoice), false, 'Sales tax refunded on ' . $s->invoiceReference, $client, $job);
            }
        } else {
            $draft->add(LineDraft::debit($ar, $amount, 'Refund on ' . $s->invoiceReference, clientRef: $client)->forDocument(Posting::SOURCE_INVOICE, $s->invoiceId));
        }

        $draft->add(LineDraft::credit($cash, $amount, 'Refund on ' . $s->invoiceReference, clientRef: $client));

        return $draft;
    }

    // -- Credit notes

    /**
     * True for a credit that arose before the Books start date, by
     * the day the snapshot says it arose (version 4): what the
     * business owed a client in credit when the books began. False
     * from a source that does not say, whose credits post as they
     * did.
     */
    public function aroseBeforeStart(CreditSnapshot $s): bool
    {
        $arose = self::day($s->issuedOn);

        return $this->startDate !== null && $arose !== null && $arose < $this->startDate;
    }

    /**
     * The opening entry of a credit that arose before the Books start
     * date and was on account that day: its amount, Opening Balance
     * Equity against Customer Credits under the client, dated the day
     * before the start date, as an invoice's opening receivable is
     * (openingAt()). Null for a credit with no amount.
     */
    public function openingForCredit(CreditSnapshot $s): ?EntryDraft
    {
        $amount = $this->money($s->amount);
        if ($this->startDate === null || $amount->isZero() || $amount->isNegative()) {
            return null;
        }

        $client = $this->client($s->clientId);
        $date   = (new \DateTimeImmutable($this->startDate))->modify('-1 day')->format('Y-m-d');
        $memo   = 'Opening credit ' . $s->reference;
        $draft  = new EntryDraft(JournalEntry::KIND_OPENING, $date, $this->currency, $memo, null, true);

        $draft->add(LineDraft::debit($this->id(SystemAccounts::OPENING_EQUITY), $amount, $memo, clientRef: $client));
        $draft->add(LineDraft::credit($this->id(SystemAccounts::CUSTOMER_CREDITS), $amount, $s->reference, clientRef: $client));

        return $draft;
    }

    public function forCredit(CreditSnapshot $s): ?EntryDraft
    {
        if ($s->status === 'voided') {
            return null;
        }

        $amount = $this->money($s->amount);
        if ($amount->isZero() || $amount->isNegative()) {
            return null;
        }

        // A credit from an invoice in another currency waits with it
        // for a rate, as a payment does (R1 L6).
        $originId = $this->creditInvoiceId($s->sourceInvoiceId ?? null, $s->sourceInvoiceReference);
        $origin   = $originId === null ? null : $this->invoice((int) $originId);
        if ($origin !== null && !$this->inLedgerCurrency($origin->currency, $s->reference)) {
            return null;
        }

        $client  = $this->client($s->clientId);
        $credits = $this->id(SystemAccounts::CUSTOMER_CREDITS);
        $ar      = $this->id(SystemAccounts::AR);
        $date    = self::day($s->updatedAt);
        $draft   = new EntryDraft(JournalEntry::KIND_POSTING, $date, $this->currency, $s->reference . ' (' . $s->status . ')', null, true);

        if ($this->aroseBeforeStart($s)) {
            // The return, the tax and the money all belong to the year
            // before: the whole amount comes off Opening Balance
            // Equity, whatever the credit's kind.
            $draft->add(LineDraft::debit($this->id(SystemAccounts::OPENING_EQUITY), $amount, $s->reference, clientRef: $client));
        } elseif ($s->sourceKind === 'payment') {
            // Money a client paid that no invoice has taken.
            $draft->add(LineDraft::debit($this->id(SystemAccounts::UNDEPOSITED), $amount, $s->reference, clientRef: $client));
        } elseif ($s->sourceKind === 'overpayment') {
            // The client paid more than the rebuilt invoice asks; the
            // negative receivable becomes a credit on account.
            $draft->add(LineDraft::debit($ar, $amount, $s->reference . ' on ' . ($s->sourceInvoiceReference ?? ''), clientRef: $client)->forDocument(Posting::SOURCE_INVOICE, $this->creditInvoiceId($s->sourceInvoiceId ?? null, $s->sourceInvoiceReference)));
        } else {
            $source = $this->invoice((int) ($this->creditInvoiceId($s->sourceInvoiceId ?? null, $s->sourceInvoiceReference) ?? 0));
            // A reduction comes off the job its invoice billed, where
            // the ledger's copy of that invoice names one.
            [$revenue, $tax] = $this->taxSplit($amount, $source);
            $job             = $source === null ? null : self::job($source);
            if (!$revenue->isZero()) {
                $draft->add(LineDraft::debit($this->id(SystemAccounts::RETURNS), $revenue, $s->reference, clientRef: $client, jobRef: $job));
            }
            if ($source !== null) {
                $this->addTax($draft, $this->taxes->forShare($tax, $source), false, 'Sales tax on ' . $s->reference, $client, $job);
            }
        }
        $draft->add(LineDraft::credit($credits, $amount, $s->reference, clientRef: $client));

        if ($s->status === 'applied' && $s->appliedInvoiceReference !== null) {
            $draft->add(LineDraft::debit($credits, $amount, $s->reference . ' applied to ' . $s->appliedInvoiceReference, clientRef: $client));
            $draft->add(LineDraft::credit($ar, $amount, $s->reference . ' applied to ' . $s->appliedInvoiceReference, clientRef: $client)->forDocument(Posting::SOURCE_INVOICE, $this->creditInvoiceId($s->appliedInvoiceId ?? null, $s->appliedInvoiceReference)));
        }

        if ($s->status === 'refunded') {
            $draft->add(LineDraft::debit($credits, $amount, $s->reference . ' refunded', clientRef: $client));
            $draft->add(LineDraft::credit($this->cashAccount($s->refundMethod ?? 'other'), $amount, $s->reference . ' refunded', clientRef: $client));
        }

        return $draft;
    }

    // -- Payouts

    public function forPayout(PayoutSnapshot $s): ?EntryDraft
    {
        if (!$this->inLedgerCurrency($s->currency, 'payout ' . $s->id)) {
            return null;
        }

        $gross = $this->money($s->gross);
        $fees  = $this->money($s->fees);
        $net   = $this->money($s->net);
        if ($gross->isZero()) {
            return null;
        }

        $date  = self::day($s->arrivalDate) ?? current_time('Y-m-d');
        $draft = new EntryDraft(JournalEntry::KIND_POSTING, $date, $this->currency, 'Payout ' . $s->id, null, true);

        // The net lands in the account the Banking tab names (Pay out
        // to, modules/banking.md 13) and in Undeposited Funds while none
        // is chosen, which is every free-edition site; the statement's
        // deposit then matches the leg from either (modules/ledger.md 5).
        if (!$net->isZero()) {
            $payout = AfSettings::payoutAccount();
            $draft->add(LineDraft::debit($payout instanceof Account ? (int) $payout->id : $this->id(SystemAccounts::UNDEPOSITED), $net, 'Payout ' . $s->id));
        }
        if (!$fees->isZero()) {
            $draft->add(LineDraft::debit($this->id(SystemAccounts::STRIPE_FEES), $fees, 'Fees on payout ' . $s->id));
        }
        $draft->add(LineDraft::credit($this->id(SystemAccounts::STRIPE_CLEARING), $gross, 'Payout ' . $s->id));

        return $draft;
    }

    // -- Tax

    /**
     * One line per share of a split: the part's sub-account with the
     * part and the taxable amount on it, and the parent Sales Tax
     * Payable for what no rate explains, the taxable amount kept the
     * same way. $collected says which side an amount above zero
     * takes: a credit for tax charged, a debit for tax returned.
     */
    private function addTax(EntryDraft $draft, TaxSplit $split, bool $collected, string $label, ?int $client, ?int $job = null): void
    {
        foreach ($split->shares() as $share) {
            $draft->add($this->taxLine($share->accountId, $share->amount, $collected, $label, $client, $share->componentId, $share->base, $job));
        }

        foreach ($split->unassigned() as $group) {
            if (!$group->tax->isZero()) {
                $draft->add($this->taxLine($this->id(SystemAccounts::TAX_PAYABLE), $group->tax, $collected, $label, $client, null, $group->base, $job));
            }
        }
    }

    private function taxLine(int $accountId, Money $amount, bool $collected, string $label, ?int $client, ?int $componentId, Money $base, ?int $job = null): LineDraft
    {
        $credit = $collected !== $amount->isNegative();
        $amount = $amount->isNegative() ? $amount->negate() : $amount;
        $base   = $base->isNegative() ? $base->negate() : $base;

        return $credit
            ? LineDraft::credit($accountId, $amount, $label, clientRef: $client, jobRef: $job, taxComponentId: $componentId, taxBase: $base)
            : LineDraft::debit($accountId, $amount, $label, clientRef: $client, jobRef: $job, taxComponentId: $componentId, taxBase: $base);
    }

    // -- Accounts

    private function id(string $systemKey): int
    {
        return (int) $this->chart->systemAccount($systemKey)->id;
    }

    /** Stripe money sits in Stripe Clearing until the payout; everything else in Undeposited Funds. */
    private function cashAccount(string $method): int
    {
        return $this->id($method === 'stripe' ? SystemAccounts::STRIPE_CLEARING : SystemAccounts::UNDEPOSITED);
    }

    /**
     * The income account of one line: a late fee to Late Fee Income
     * when the snapshot says so, a billable cost passed on to the
     * client to the billable income account when one is set
     * (modules/expenses.md 5; POSTING.md 2), a line picked from a
     * Library item to the account that item posts to while it is a
     * live income account (modules/reports.md 3), and every other
     * line to the default income account.
     *
     * @param array<string, mixed> $line
     */
    private function incomeAccountFor(array $line): int
    {
        $kind = (string) ($line['line_kind'] ?? '');
        if ($kind === 'late_fee') {
            return $this->id(SystemAccounts::LATE_FEES);
        }
        if ($kind === 'billable') {
            $account = AfSettings::billableIncomeAccount();
            if ($account instanceof Account) {
                return (int) $account->id;
            }
        }

        $account = $this->items->incomeAccountFor((int) ($line['item_id'] ?? 0));
        if ($account instanceof Account) {
            return (int) $account->id;
        }

        return (int) $this->chart->defaultIncomeAccount()->id;
    }

    /** The job an invoice bills (snapshot version 6), or null for none. */
    private static function job(BillingDocumentSnapshot $invoice): ?int
    {
        return $invoice->jobId !== null && $invoice->jobId > 0 ? $invoice->jobId : null;
    }

    // -- Lookups

    /** An invoice as the CRM holds it now, read fresh: what a repost maps again (LedgerPoster::repost()). */
    public function invoiceSnapshot(int $id): ?BillingDocumentSnapshot
    {
        unset($this->invoices[$id]);

        return $this->invoice($id);
    }

    private function invoice(int $id): ?BillingDocumentSnapshot
    {
        if ($id <= 0 || $this->billing === null) {
            return null;
        }
        if (!array_key_exists($id, $this->invoices)) {
            $this->invoices[$id] = $this->billing->snapshot('invoice', $id);
        }

        return $this->invoices[$id];
    }

    /**
     * The invoice one side of a credit note names: by id where the
     * snapshot hands one over, else by reference through the postings
     * table. The id is what names a leg on an invoice dated before
     * the Books start date that the ledger holds no entry for.
     */
    private function creditInvoiceId(?int $id, ?string $reference): ?int
    {
        return $id !== null && $id > 0 ? $id : $this->invoiceIdFor($reference);
    }

    /**
     * The id of the invoice a reference names, from the postings
     * table; null for no reference and while the ledger has not
     * posted the invoice, in which case the leg that asked stands
     * unnamed until it has.
     */
    private function invoiceIdFor(?string $reference): ?int
    {
        $reference = trim((string) ($reference ?? ''));

        return $reference === '' ? null : $this->postings->sourceIdForReference(Posting::SOURCE_INVOICE, $reference);
    }

    /**
     * A refund or credit split between revenue and tax in the invoice's
     * tax to total ratio, by largest remainder (POSTING.md 3, 8.4). All
     * revenue when the invoice is unknown or carried no tax. The total
     * is the invoice's own: a balance it carries from an earlier
     * invoice is neither its revenue nor its tax.
     *
     * @return array{0: Money, 1: Money}
     */
    private function taxSplit(Money $amount, ?BillingDocumentSnapshot $invoice): array
    {
        if ($invoice === null) {
            return [$amount, Money::ofMinor(0, $this->currency)];
        }

        $total = $this->ownTotal($invoice);
        $tax   = $this->money($invoice->tax);
        if ($tax->isZero() || $total->isZero() || $tax->compare($total) >= 0) {
            return [$amount, Money::ofMinor(0, $this->currency)];
        }

        $parts = $amount->allocate(['revenue' => $total->minus($tax)->minor(), 'tax' => $tax->minor()]);

        return [$parts['revenue'], $parts['tax']];
    }

    private function client(int $clientId): ?int
    {
        return $clientId > 0 ? $clientId : null;
    }

    private function money(string $decimal): Money
    {
        return Money::fromDecimal($decimal === '' ? '0' : $decimal, $this->currency);
    }

    private function inLedgerCurrency(string $currency, string $label): bool
    {
        if (strtoupper($currency) === $this->currency) {
            return true;
        }

        Log::debug('[af] ' . $label . ' is in ' . $currency . ', the ledger in ' . $this->currency . '; it waits for a rate');

        return false;
    }

    /** The date part of a date or datetime, null for none. */
    public static function day(?string $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '' || str_starts_with($value, '0000')) {
            return null;
        }

        $day = substr($value, 0, 10);

        return JournalService::isDate($day) ? $day : null;
    }

    private static function provider(): ?BillingSource
    {
        $provider = Apps::provider(BillingSource::class);

        return $provider instanceof BillingSource ? $provider : null;
    }
}
