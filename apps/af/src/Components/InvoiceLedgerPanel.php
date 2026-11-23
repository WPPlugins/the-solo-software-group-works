<?php
// src/Components/InvoiceLedgerPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Ledger\LedgerPoster;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Repository\BankLineRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\BillingSource;
use TSSG\Works\Events\AbstractDomainEvent;
use TSSG\Works\Events\Billing\BillingDocumentSnapshot;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The Ledger panel on the invoice edit page (modules/ledger.md 4 and
 * 7), reached through AfApp::sidebarPanels() and drawn only for a
 * holder of the Books grant: the entries behind the invoice's posting
 * rows and its payments', each payment's deposit once a bank line has
 * matched it, the receivable Books still carries for it,
 * and the posting state read the way the walk reads it, the posted
 * revision against the document's current one, or for an invoice from
 * before the Books start date whether its opening balance stands at
 * what it owed that day. A balance carried
 * from one invoice to the next reads on both with a sentence. The CRM's page loads
 * no Books stylesheet, so the view uses core's classes alone.
 */
class InvoiceLedgerPanel extends Component
{
    /** The statuses the walk treats as open and as voided (LedgerPoster). */
    private const OPEN_STATUSES = ['sent', 'viewed', 'partial'];
    private const VOID_STATUSES = ['cancelled', 'superseded'];

    public int $invoiceId;
    public string $reference;
    public bool $ready = false;
    public bool $canOpen = false;
    /** @var list<array{reference: string, url: string, date: string, kind: string, source: string}> */
    public array $entries = [];
    public string $receivable = '';
    public string $receivableLabel = 'Receivable in Books';
    public string $state = '';
    public string $stateNote = '';
    public string $revision = '';
    public string $unpostedUrl = '';
    public string $depositNote = '';
    public string $carriedNote = '';

    public function __construct(int $invoiceId = 0, string $reference = '')
    {
        $this->invoiceId = $invoiceId;
        $this->reference = trim($reference);

        if (!$this->shouldRender()) {
            return;
        }

        $this->ready = BooksSetup::isLive();
        if (!$this->ready) {
            return;
        }

        // The entry view and the Unposted panel open at the features
        // tier; a Works User reads the references as text.
        $this->canOpen = Access::can(Access::CAP_FEATURES);
        if ($this->canOpen) {
            $this->unpostedUrl = admin_url('admin.php?page=tssg-accounting&tab=journal&unposted=1');
        }

        $query    = new LedgerQuery();
        $snapshot = $this->documentSnapshot();
        // The client's credit notes count toward the invoice they concern
        // (POSTING.md 3, Partial payments); a draft or trashed invoice
        // has no snapshot to name the client.
        $clientId = $snapshot instanceof BillingDocumentSnapshot ? $snapshot->clientId : null;

        if ($this->reference !== '') {
            foreach ($query->entriesForReference($this->reference, $clientId) as $row) {
                /** @var JournalEntry $entry */
                $entry = $row['entry'];

                $this->entries[] = [
                    'id'        => (int) $entry->id,
                    'reference' => (string) $entry->reference,
                    'url'       => admin_url('admin.php?page=tssg-journal-view&id=' . (int) $entry->id),
                    'date'      => FormatUtils::date((string) $entry->entry_date),
                    'kind'      => $entry->kindLabel(),
                    'source'    => $row['source'],
                    'deposit'   => '',
                ];
            }
            $this->noteDeposits();
            $receivable = $query->receivableForReference($this->reference, $clientId);

            // Below zero Books holds the client's money: the CRM's Credit
            // on Account (NAVIGATION.md 5).
            if ($receivable->isNegative()) {
                $this->receivableLabel = 'Credit in Books';
                $receivable            = $receivable->negate();
            }
            $this->receivable = $query->format($receivable);
        } else {
            // An invoice with no reference yet (a draft) carries nothing
            // in Books; a zero, so the panel reads the same after a redraw.
            $this->receivable = $query->format(Money::ofMinor(0, Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD')));
        }

        [$this->state, $this->stateNote, $this->revision] = $this->postingState($snapshot);

        if ($snapshot instanceof BillingDocumentSnapshot && $snapshot->isDeposit && $snapshot->status !== 'unsent') {
            $this->depositNote = $this->unappliedNote($snapshot);
        }

        if ($snapshot instanceof BillingDocumentSnapshot && $this->reference !== '') {
            $this->carriedNote = $this->carriedNoteFor($snapshot->clientId);
        }
    }

    /**
     * What a carried balance did to this invoice in Books (POSTING.md
     * 3, Carried balances), from the pairs the CRM gives: an invoice
     * whose balance moved on reads no receivable here, and the invoice
     * carrying it holds that receivable with no sale booked for it.
     * '' for an invoice on neither side.
     */
    private function carriedNoteFor(int $clientId): string
    {
        $provider = Apps::provider(BillingSource::class);
        if (!$provider instanceof BillingSource || $clientId <= 0) {
            return '';
        }

        $notes = [];
        foreach ($provider->carriedForClient($clientId) as $pair) {
            if ($pair['from'] === $this->reference) {
                $notes[] = 'Its balance is carried on ' . $pair['into'] . '. Books moved the receivable there, in the entry of ' . $pair['into'] . ' listed here.';
            }
            if ($pair['into'] === $this->reference) {
                $notes[] = 'Carries the balance of ' . $pair['from'] . ': its entry moves that receivable here and books no sale for it.';
            }
        }

        return implode(' ', $notes);
    }

    /**
     * The deposit line under a payment's entry (modules/banking.md 4):
     * "Deposited to Operating Checking, Oct 12" once a bank line has
     * matched the payment's leg in Undeposited Funds, read in one query
     * for the panel's entries; nothing while the deposit is still out.
     */
    private function noteDeposits(): void
    {
        $ids = array_map(static fn(array $row): int => $row['id'], $this->entries);
        if ($ids === []) {
            return;
        }

        $deposits = (new BankLineRepository())->depositsForEntries($ids);
        foreach ($this->entries as &$row) {
            $deposit = $deposits[$row['id']] ?? null;
            if ($deposit !== null) {
                $row['deposit'] = 'Deposited to ' . $deposit['nickname'] . ', ' . FormatUtils::date($deposit['posted_on']);
            }
        }
        unset($row);
    }

    /** The invoice as the CRM offers it, or null for a draft, a trashed or a missing one. */
    private function documentSnapshot(): ?BillingDocumentSnapshot
    {
        $provider = Apps::provider(BillingSource::class);

        return $provider instanceof BillingSource ? $provider->snapshot(Posting::SOURCE_INVOICE, $this->invoiceId) : null;
    }

    /**
     * The note on a deposit no live invoice uses (modules/ledger.md 4,
     * NAVIGATION.md 5), from the same list as the Accounting pill: the
     * reason first when the invoice it was applied to is gone, then what
     * Books does with it and what to do. '' for a deposit its invoice
     * still uses.
     */
    private function unappliedNote(BillingDocumentSnapshot $snapshot): string
    {
        foreach ((new LedgerQuery())->unappliedDeposits($snapshot->clientId) as $row) {
            if ($row['id'] === $this->invoiceId) {
                return $row['reason'] . '. Books holds it as a customer deposit until it is applied: open the invoice it pays and use Apply Deposit.';
            }
        }

        return '';
    }

    public function shouldRender(): bool
    {
        return $this->invoiceId > 0 && Access::hasApp('af');
    }

    /**
     * Core's badge for the state, since the Books kind badges live in
     * a stylesheet this page never loads: teal for posted, the
     * archived grey for a void, the resting grey for anything the
     * walk has yet to do.
     */
    public function stateBadgeClass(): string
    {
        return match ($this->state) {
            'Posted' => 'tssg-badge-active',
            'Voided' => 'tssg-badge-archived',
            default  => 'tssg-badge-inactive',
        };
    }

    public function isWaiting(): bool
    {
        return $this->state === 'Pending';
    }

    /**
     * The posting state as the walk would read it (LedgerPoster): a
     * claim the walk has not finished, then the latest completed
     * posting's revision against the document's current one, and the
     * reasons an invoice stays out of the ledger. The states are the
     * four of NAVIGATION.md 5 (Posted, Pending, Not posted, Voided);
     * the revision stays in the answer for the component's own reads
     * and never reaches the panel.
     *
     * @return array{0: string, 1: string, 2: string} state, note, revision
     */
    private function postingState(?BillingDocumentSnapshot $snapshot): array
    {
        $postings = new PostingRepository();

        foreach ($postings->findUnposted() as $claimed) {
            if ((string) $claimed->source_type === Posting::SOURCE_INVOICE && (int) $claimed->source_id === $this->invoiceId) {
                return ['Pending', 'Posting now. Books finishes it on its next hourly check.', self::bareRevision($claimed)];
            }
        }

        $latest   = $postings->latestPosted(Posting::SOURCE_INVOICE, $this->invoiceId);
        $posted   = $latest instanceof Posting ? FormatUtils::date($latest->postedAtLocal()) : '';

        if (!$snapshot instanceof BillingDocumentSnapshot) {
            return $latest instanceof Posting
                ? ['Posted', 'Posted ' . $posted . '.', self::bareRevision($latest)]
                : ['Not posted', 'Nothing has posted for this invoice.', ''];
        }

        if ($snapshot->status === 'unsent') {
            return ['Not posted', "An unsent invoice doesn't post. Sending it does.", ''];
        }

        // A deposit refunded in full is a void as well (POSTING.md 3).
        if (in_array($snapshot->status, self::VOID_STATUSES, true) || ($snapshot->isDeposit && $snapshot->status === 'refunded')) {
            if ($latest instanceof Posting && $latest->isVoid()) {
                return ['Voided', 'Its entry was reversed ' . $posted . '.', self::bareRevision($latest)];
            }

            return $latest instanceof Posting
                ? ['Pending', 'Voided after it posted. Books reverses the entry on its next hourly check.', self::bareRevision($latest)]
                : ['Not posted', 'A voided invoice with nothing posted stays out of the ledger.', ''];
        }

        $current = AbstractDomainEvent::revisionOf($snapshot->fingerprint());
        $start   = Settings::string(SettingKeys::AF_BOOKS_START_DATE, '');
        $date    = substr((string) ($snapshot->issueDate ?? $snapshot->updatedAt), 0, 10);
        $before  = $start !== '' && $date !== '' && $date < $start;

        // An invoice dated before the Books start date is in the
        // ledger as an opening balance or not at all, and neither is
        // read off a revision: an opening's key holds its figure and
        // the row it follows, so it never equals the document's. The
        // walk's own question is asked instead, whether the opening
        // stands at what the invoice owed on the start date.
        if ($before && $latest instanceof Posting && ($latest->isOpening() || $latest->isVoid())) {
            if (!(new LedgerPoster())->openingSettled($snapshot)) {
                return ['Pending', 'Changed since its opening balance posted. Books corrects it on its next hourly check.', self::bareRevision($latest)];
            }

            return $latest->isOpening()
                ? ['Posted', 'Posted ' . $posted . ' as an opening balance, dated before the Books start date.', $current]
                : ['Not posted', 'It owed nothing on the Books start date, so it holds no opening balance. Its entry was reversed ' . $posted . '.', self::bareRevision($latest)];
        }

        if ($latest instanceof Posting) {
            if (self::bareRevision($latest) === $current) {
                return ['Posted', 'Posted ' . $posted . '.', $current];
            }

            return ['Pending', 'Edited since it posted. Books posts the change on its next hourly check.', self::bareRevision($latest)];
        }

        if ($before && !in_array($snapshot->status, self::OPEN_STATUSES, true)) {
            return ['Not posted', 'Dated before the Books start date and settled, so it stays out of the ledger.', ''];
        }

        return ['Pending', 'Not posted yet. Books posts it on its next hourly check.', ''];
    }

    /** The revision without the prefix or repeat mark a posting row may carry (Posting::baseRevision()). */
    private static function bareRevision(Posting $posting): string
    {
        return Posting::baseRevision((string) $posting->revision);
    }

    public function render(): string
    {
        return 'admin.components.invoice-ledger-panel';
    }
}
