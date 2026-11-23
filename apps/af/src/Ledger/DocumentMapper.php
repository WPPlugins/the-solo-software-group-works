<?php
// src/Ledger/DocumentMapper.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\BankLine;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\BillPayment;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Model\VendorCredit;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Vendors\VendorService;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;

/**
 * The debit and credit table of modules/expenses.md 5 for one Books
 * document, accounts by system_key and the document's own columns and
 * never by a title, every amount Money. An expense debits each line's
 * account and credits the paying side: the account the money left
 * (Undeposited Funds while unset, POSTING.md 3), Owner's Investment
 * for the owner's own money, Accounts Payable under the staff vendor
 * for a team member's. A bill debits each line's account for its
 * amount plus its share of the tax, spread by Money::allocate() so
 * the shares sum to the figure (LEDGER.md 4.3), and credits Accounts
 * Payable for the total under the vendor; one dated before the Books
 * start date debits Opening Balance Equity for the total instead, on
 * the day before the start date (modules/setup.md 5). A payment debits Accounts
 * Payable against the paying account; a credit debits it against the
 * category the credit reduces; a trip debits the mileage account
 * against Owner's Investment. Every line carries the document's
 * client, job and vendor as dimensions; the entry is dated the
 * document's date with postingLabel() as its memo, and may move past
 * the lock date as the engine's entries do. A document with nothing to
 * post, an expense or a bill whose lines are all gone, maps to null,
 * and the poster reverses whatever stood for it. A statement line,
 * the sixth document, maps through BankLineMapper (modules/banking.md
 * 5), which this one hands it to. A sales tax payment, the seventh,
 * debits the agency's sub-account for the net due the filing claimed
 * and credits the paying account for what was paid, the difference
 * between them on the account the person named (modules/taxes.md 5).
 * Every line on Accounts Payable names the document it belongs to
 * (modules/reports.md 3): a bill's credit names the bill, a team
 * member's expense its expense, a payment one line for each bill or
 * expense it was put on, with what it holds unapplied on a line that
 * names none, and a vendor credit the bill it is applied to.
 */
final class DocumentMapper
{
    private ChartService $chart;

    public function __construct(?ChartService $chart = null)
    {
        $this->chart = $chart ?? new ChartService();
    }

    public function draftFor(PostsToLedger $document): ?EntryDraft
    {
        return match (true) {
            $document instanceof Expense      => $this->forExpense($document),
            $document instanceof Bill         => $this->forBill($document),
            $document instanceof BillPayment  => $this->forPayment($document),
            $document instanceof VendorCredit => $this->forCredit($document),
            $document instanceof MileageTrip  => $this->forTrip($document),
            $document instanceof TaxPeriod    => $this->forTaxPayment($document),
            // A statement line's table is the Banking module's, kept
            // beside this one (modules/banking.md 5).
            $document instanceof BankLine     => (new BankLineMapper($this->chart))->draftFor($document),
            default                           => throw new LedgerException('The document is not one the ledger posts.'),
        };
    }

    // -- Expenses

    private function forExpense(Expense $expense): ?EntryDraft
    {
        $currency = $expense->currency();
        $draft    = $this->draft($expense, $currency);
        $client   = $this->ref($expense->client_ref);
        $job      = $this->ref($expense->job_ref);
        $vendor   = $this->ref($expense->vendor_id);
        $total    = Money::ofMinor(0, $currency);

        foreach ($expense->lines() as $line) {
            $amount = $line->amount($currency);
            if ($amount->isZero()) {
                continue;
            }
            $draft->add(LineDraft::debit((int) $line->account_id, $amount, $this->description($line->description, $expense), $client, $job, null, $vendor));
            $total = $total->plus($amount);
        }

        if ($total->isZero()) {
            Log::debug('[af] ' . $expense->postingLabel() . ' has nothing on its lines; nothing stands for it');

            return null;
        }

        [$account, $creditVendor] = $this->paidFrom($expense);
        $credit                   = LineDraft::credit($account, $total, $expense->referenceLabel(), $client, $job, null, $creditVendor);

        // What a team member fronted is owed on this expense, so the
        // payable names it; every other paying side is no open leg.
        $draft->add((string) $expense->paid_by === Expense::PAID_BY_STAFF
            ? $credit->forDocument(Posting::SOURCE_EXPENSE, (int) $expense->id)
            : $credit);

        return $draft;
    }

    /**
     * The credit side of an expense and the vendor dimension it
     * carries: the paying account, Undeposited Funds while unset;
     * Owner's Investment; or Accounts Payable under the staff vendor
     * of the team member who fronted the money.
     *
     * @return array{0: int, 1: ?int}
     */
    private function paidFrom(Expense $expense): array
    {
        switch ((string) $expense->paid_by) {
            case Expense::PAID_BY_OWNER:
                return [$this->id(SystemAccounts::OWNER_INVESTMENT), $this->ref($expense->vendor_id)];

            case Expense::PAID_BY_STAFF:
                $userId = (int) ($expense->paid_by_user_id ?? 0);
                if ($userId <= 0) {
                    Log::debug('[af] ' . $expense->postingLabel() . ' is paid by a team member but names none');
                    throw new LedgerException("A team member's expense names who paid.");
                }

                return [$this->id(SystemAccounts::AP), (int) (new VendorService())->staffVendorFor($userId)->id];

            default:
                $accountId = (int) ($expense->paid_from_account_id ?? 0);
                $account   = $accountId > 0 ? Account::find($accountId) : null;

                return [
                    $account instanceof Account ? (int) $account->id : $this->id(SystemAccounts::UNDEPOSITED),
                    $this->ref($expense->vendor_id),
                ];
        }
    }

    // -- Bills

    private function forBill(Bill $bill): ?EntryDraft
    {
        $costs = $this->costLines($bill);

        if ($costs === []) {
            Log::debug('[af] ' . $bill->postingLabel() . ' has nothing on its lines; nothing stands for it');

            return null;
        }

        if ($bill->isOpening()) {
            return $this->openingForBill($bill);
        }

        $draft = $this->draft($bill, $bill->currency());
        foreach ($costs as $line) {
            $draft->add($line);
        }

        $draft->add(LineDraft::credit($this->id(SystemAccounts::AP), $bill->total(), $bill->referenceLabel(), null, null, null, $this->ref($bill->vendor_id))->forDocument(Posting::SOURCE_BILL, (int) $bill->id));

        return $draft;
    }

    /**
     * A bill's cost lines as its entry debits them: each line's
     * account for its amount plus its share of the tax, spread by
     * Money::allocate() so the shares sum to the figure, with the
     * line's client and job and the bill's vendor. They sum to the
     * bill's total. An opening bill's entry holds none of them, so
     * the cash view reads these in its place and counts each as the
     * bill is paid (modules/setup.md 5, The cash view).
     *
     * @return list<LineDraft>
     */
    public function costLines(Bill $bill): array
    {
        $currency = $bill->currency();
        $vendor   = $this->ref($bill->vendor_id);
        $lines    = [];
        $weights  = [];

        foreach ($bill->lines() as $index => $line) {
            $amount = $line->amount($currency);
            if ($amount->isZero() || $amount->isNegative()) {
                continue;
            }
            $lines[$index]   = $line;
            $weights[$index] = $amount->minor();
        }

        if ($lines === []) {
            return [];
        }

        $tax    = $bill->taxAmount();
        $shares = $tax->isZero() ? [] : $tax->allocate($weights);
        $costs  = [];

        foreach ($lines as $index => $line) {
            $amount = $line->amount($currency);
            if (isset($shares[$index])) {
                $amount = $amount->plus($shares[$index]);
            }
            $costs[] = LineDraft::debit(
                (int) $line->account_id,
                $amount,
                $this->description($line->description, $bill),
                $this->ref($line->client_ref),
                $this->ref($line->job_ref),
                null,
                $vendor
            );
        }

        return $costs;
    }

    /**
     * The one entry a bill from before the Books start date posts
     * (modules/setup.md 5, Bills from before the start date): what
     * was still owed, Opening Balance Equity against Accounts Payable
     * under the vendor, dated the day before the start date, as an
     * invoice from before the start posts its opening receivable
     * (EntryMapper::openingAt()). No category is debited: the cost
     * was the year before's.
     */
    private function openingForBill(Bill $bill): EntryDraft
    {
        $date = (new PeriodService())->dayBeforeStart();
        if ($date === null) {
            throw new LedgerException('The Books start date is not set.');
        }

        $vendor = $this->ref($bill->vendor_id);
        $total  = $bill->total();
        $memo   = 'Opening payable ' . $bill->referenceLabel();
        $draft  = new EntryDraft(JournalEntry::KIND_OPENING, $date, $bill->currency(), $memo, null, true);

        $draft->add(LineDraft::debit($this->id(SystemAccounts::OPENING_EQUITY), $total, $memo, null, null, null, $vendor));
        $draft->add(LineDraft::credit($this->id(SystemAccounts::AP), $total, $bill->referenceLabel(), null, null, null, $vendor)->forDocument(Posting::SOURCE_BILL, (int) $bill->id));

        return $draft;
    }

    // -- Payments and credits

    private function forPayment(BillPayment $payment): EntryDraft
    {
        $draft  = $this->draft($payment, $payment->currency());
        $vendor = $this->ref($payment->vendor_id);
        $amount = $payment->amount();

        if ($amount->isZero() || $amount->isNegative()) {
            throw new LedgerException('A payment posts an amount above zero.');
        }

        $ap = $this->id(SystemAccounts::AP);

        // One payable line for each bill or expense the payment was
        // put on, in the order the allocations were written, and one
        // more, naming none, for what it still holds unapplied. The
        // lines sum to the payment whatever the allocations say: more
        // allocated than paid is a fault in the rows, and the ledger
        // follows the money.
        $left  = $amount;
        $named = [];
        foreach ($payment->allocations() as $allocation) {
            $share = $allocation->amount();
            if ($share->isZero() || $share->isNegative()) {
                continue;
            }
            if ($share->compare($left) > 0) {
                Log::debug('[af] ' . $payment->postingLabel() . ' is allocated beyond its amount; the payable posts unnamed');
                $named = [];
                $left  = $amount;
                break;
            }

            $expenseId = (int) ($allocation->expense_id ?? 0);
            $named[]   = LineDraft::debit($ap, $share, $payment->referenceLabel(), null, null, null, $vendor)->forDocument(
                $expenseId > 0 ? Posting::SOURCE_EXPENSE : Posting::SOURCE_BILL,
                $expenseId > 0 ? $expenseId : (int) ($allocation->bill_id ?? 0)
            );
            $left      = $left->minus($share);
        }

        foreach ($named as $line) {
            $draft->add($line);
        }
        if (!$left->isZero()) {
            $draft->add(LineDraft::debit($ap, $left, $payment->referenceLabel(), null, null, null, $vendor));
        }
        $draft->add(LineDraft::credit((int) $payment->paying_account_id, $amount, $payment->referenceLabel(), null, null, null, $vendor));

        return $draft;
    }

    private function forCredit(VendorCredit $credit): EntryDraft
    {
        $vendor = $this->ref($credit->vendor_id);
        $amount = $credit->amount();

        if ($amount->isZero() || $amount->isNegative()) {
            throw new LedgerException('A credit posts an amount above zero.');
        }

        // A credit comes off the bill it is applied to; one still
        // available names none and stands against the vendor.
        $billId  = $credit->isApplied() ? (int) ($credit->applied_bill_id ?? 0) : 0;
        $payable = LineDraft::debit($this->id(SystemAccounts::AP), $amount, $credit->referenceLabel(), null, null, null, $vendor)->forDocument(Posting::SOURCE_BILL, $billId);

        if ($credit->isOpening()) {
            return $this->openingForCredit($credit, $payable);
        }

        $draft = $this->draft($credit, $credit->currency());
        $draft->add($payable);
        $draft->add(LineDraft::credit((int) $credit->account_id, $amount, $credit->referenceLabel(), null, null, null, $vendor));

        return $draft;
    }

    /**
     * A credit from before the Books start date (modules/setup.md 5,
     * A vendor credit held with its vendor): what a vendor owed the
     * business when the books began, so its other side is Opening
     * Balance Equity and never its category, dated the day before the
     * start date and movable, as an opening bill's entry is. The
     * payable line is the credit's own: under the vendor, naming the
     * bill once the credit is applied.
     */
    private function openingForCredit(VendorCredit $credit, LineDraft $payable): EntryDraft
    {
        $date = (new PeriodService())->dayBeforeStart();
        if ($date === null) {
            throw new LedgerException('The Books start date is not set.');
        }

        $memo  = 'Opening vendor credit ' . $credit->referenceLabel();
        $draft = new EntryDraft(JournalEntry::KIND_OPENING, $date, $credit->currency(), $memo, null, true);

        $draft->add($payable);
        $draft->add(LineDraft::credit($this->id(SystemAccounts::OPENING_EQUITY), $credit->amount(), $memo, null, null, null, $this->ref($credit->vendor_id)));

        return $draft;
    }

    // -- Trips

    private function forTrip(MileageTrip $trip): EntryDraft
    {
        $draft  = $this->draft($trip, $trip->currency());
        $amount = $trip->amount();

        if ($amount->isZero() || $amount->isNegative()) {
            Log::debug('[af] ' . $trip->postingLabel() . ' has no amount; the rate was not frozen');
            throw new LedgerException('A trip posts once its rate is set.');
        }

        $client = $this->ref($trip->client_ref);
        $job    = $this->ref($trip->job_ref);

        $draft->add(LineDraft::debit($this->mileageAccount(), $amount, $this->description($trip->purpose, $trip), $client, $job));
        $draft->add(LineDraft::credit($this->id(SystemAccounts::OWNER_INVESTMENT), $amount, $trip->referenceLabel(), $client, $job));

        return $draft;
    }

    // -- Sales tax payments

    /**
     * The one payment a filing period carries: the agency's account
     * debited for the net due claimed, which is paid less the
     * difference; the difference debited for a penalty or interest and
     * credited for a discount; the paying account credited for what
     * left it, Undeposited Funds while the person was not sure yet.
     */
    private function forTaxPayment(TaxPeriod $period): EntryDraft
    {
        $draft  = $this->draft($period, $period->currency());
        $label  = $period->postingLabel();
        $paid   = $period->paid();
        $agency = $period->agency();
        $owed   = $agency instanceof TaxAgency ? (int) ($agency->liability_account_id ?? 0) : 0;

        if ($paid->isZero() || $paid->isNegative()) {
            throw new LedgerException('A tax payment posts an amount above zero.');
        }
        if ($owed <= 0) {
            Log::debug('[af] ' . $label . ' has no agency account to post to');
            throw new LedgerException("The agency's account is missing. Restore it on the chart of accounts.");
        }

        $difference = $period->difference();
        $claimed    = $paid->minus($difference);
        $other      = (int) ($period->difference_account_id ?? 0);

        if (!$difference->isZero() && $other <= 0) {
            throw new LedgerException('Choose the account that takes the difference between what was due and what was paid.');
        }

        if (!$claimed->isZero() && !$claimed->isNegative()) {
            $draft->add(LineDraft::debit($owed, $claimed, $label));
        }
        if ($difference->isNegative()) {
            $draft->add(LineDraft::credit($other, $difference->negate(), $label));
        } elseif (!$difference->isZero()) {
            $draft->add(LineDraft::debit($other, $difference, $label));
        }

        $from    = (int) ($period->paid_from_account_id ?? 0);
        $account = $from > 0 ? Account::find($from) : null;
        $draft->add(LineDraft::credit($account instanceof Account ? (int) $account->id : $this->id(SystemAccounts::UNDEPOSITED), $paid, $label));

        return $draft;
    }

    /**
     * The af_mileage_account_id account, a live expense account. While
     * the setting is unset, the chart's Vehicle Expenses becomes it
     * (ChartService::ensureMileageAccount()), so a chart applied before
     * that seeding existed still posts its trips; refused by sentence
     * when there is still none.
     */
    private function mileageAccount(): int
    {
        $account = AfSettings::mileageAccount();
        if (!$account instanceof Account) {
            $this->chart->ensureMileageAccount();
            $account = AfSettings::mileageAccount();
        }
        if (!$account instanceof Account) {
            throw new LedgerException('No mileage account is set. Choose one on the Accounting settings tab.');
        }

        return (int) $account->id;
    }

    // -- Helpers

    /** An automatic entry dated the document's date, labelled by it, movable past the lock date as the engine's are. */
    private function draft(PostsToLedger $document, string $currency): EntryDraft
    {
        return new EntryDraft(JournalEntry::KIND_POSTING, $document->postingDate(), $currency, $document->postingLabel(), null, true);
    }

    private function id(string $systemKey): int
    {
        return (int) $this->chart->systemAccount($systemKey)->id;
    }

    private function ref(mixed $value): ?int
    {
        $id = (int) ($value ?? 0);

        return $id > 0 ? $id : null;
    }

    /** The line's description, else the document's reference. */
    private function description(mixed $text, PostsToLedger $document): string
    {
        $text = trim((string) ($text ?? ''));

        return $text !== '' ? $text : (string) ($document->postingReference() ?? $document->postingLabel());
    }
}
