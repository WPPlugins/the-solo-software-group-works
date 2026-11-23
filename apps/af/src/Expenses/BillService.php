<?php
// src/Expenses/BillService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Expenses;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the bill, the payment, the vendor or the figure that
// holds it and is thrown to code, caught by the dispatch envelope or
// logged; none is written into HTML.

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\DocumentPoster;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\LedgerPoster;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Ledger\PostsToLedger;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\BillLine;
use TSSG\Works\Af\Model\BillPayment;
use TSSG\Works\Af\Model\BillPaymentAllocation;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\ExpenseActivityLog;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Model\VendorCredit;
use TSSG\Works\Af\Repository\BillPaymentAllocationRepository;
use TSSG\Works\Database\Transaction;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\ValidationError;

/**
 * Bills and the money that settles them (modules/expenses.md 5). The
 * model calls the hooks, which hand a promoted bill to DocumentPoster
 * as the expense's do. recordPayment() writes one payment, its
 * allocations across the vendor's bills oldest first as the modal sent
 * them (and, for a staff vendor, across the expenses the team member
 * fronted, round C), settles each bill and posts the payment, in one
 * Transaction::run(); the remainder stays unapplied until
 * applyPayment() puts it on a bill. voidPayment() reverses the entry,
 * drops the allocations and reopens the bills. credit() issues a vendor
 * credit and applies it to one bill at once, refused above the balance
 * with the split; holdCredit() makes one with its vendor and no bill,
 * for the move from another product; applyCredit() takes an available
 * one, and splits one that is more than the bill owes; voidCredit()
 * and void() reverse through the poster, a bill's void refused while
 * payments stand. Every refusal is a LedgerException with the sentence
 * the person reads; every action is logged with the actor; every
 * amount is Money.
 */
final class BillService
{
    private DocumentPoster $poster;
    private BillPaymentAllocationRepository $allocations;
    private PeriodService $periods;

    /** The lock every money move on one vendor's bills runs under (holdingVendor()). */
    private const VENDOR_LOCK      = 'af_vendor_money_';
    private const VENDOR_LOCK_TTL  = 60;
    private const VENDOR_LOCK_WAIT = 15;

    /** @var array<int, true> vendors whose lock this request holds */
    private static array $heldVendors = [];

    public function __construct(?DocumentPoster $poster = null)
    {
        $this->poster      = $poster ?? new DocumentPoster();
        $this->allocations = new BillPaymentAllocationRepository();
        $this->periods     = new PeriodService();
    }

    // -- The model's hooks

    /** Promotion and fingerprint changes to DocumentPoster; a draft, a trashed or a voided bill posts nothing. */
    public function afterSave(Bill $bill): void
    {
        if (!$bill->isPostable()) {
            return;
        }

        $this->poster->post($bill);
    }

    public function afterTrash(Bill $bill): void
    {
        $this->poster->void($bill);
    }

    public function afterRestore(Bill $bill): void
    {
        $this->poster->post($bill);
    }

    // -- The bill

    /** A draft only: the row goes for good, its lines with it. */
    public function discard(Bill $bill, int $actorId): void
    {
        if (!$bill->isDraft()) {
            throw new LedgerException('Only an unfinished bill is discarded; a saved one is voided or trashed.');
        }

        if (!$bill->forceDelete()) {
            throw new LedgerException('The bill could not be discarded.');
        }

        Log::debug('[af] bill draft ' . $bill->id . ' discarded by ' . $actorId);
    }

    /** deleteRefusal() first, then the model's delete(), which voids the posting: a trash is a void plus hide. */
    public function trash(Bill $bill, int $actorId): void
    {
        $refusal = $bill->deleteRefusal();
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }

        if (!$bill->delete()) {
            throw new LedgerException('The bill could not be trashed.');
        }

        Log::debug('[af] bill ' . $bill->referenceLabel() . ' trashed by ' . $actorId);
    }

    public function restore(Bill $bill, int $actorId): void
    {
        $refusal = $bill->lockRefusal();
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }

        if (!$bill->restore()) {
            throw new LedgerException('The bill could not be restored.');
        }

        Log::debug('[af] bill ' . $bill->referenceLabel() . ' restored by ' . $actorId);
    }

    /** "BILL-000012 has payments. Void them to change it." */
    public function refuseChangeWithPayments(Bill $bill): void
    {
        $refusal = $bill->paymentsRefusal(true);
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }
    }

    /** Refused with payments and behind the lock; the entry reverses and the bill reads Void. */
    public function void(Bill $bill, string $reason, int $actorId): void
    {
        $this->holdingVendor((int) $bill->vendor_id, function () use ($bill, $reason, $actorId): void {
            $bill = Bill::findAny((int) $bill->id) ?? $bill;

            $this->voidHeld($bill, $reason, $actorId);
        });
    }

    /** void(), under its vendor's lock, on the rows as they stand. */
    private function voidHeld(Bill $bill, string $reason, int $actorId): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new LedgerException('Say why the bill is voided.');
        }
        if ($bill->isDraft()) {
            throw new LedgerException('Finish the bill first.');
        }
        if ($bill->isVoid()) {
            throw new LedgerException($bill->referenceLabel() . ' is already void.');
        }

        $refusal = $bill->paymentsRefusal() ?? $bill->billedRefusal() ?? $bill->lockRefusal();
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }

        Transaction::run(function () use ($bill, $reason, $actorId): void {
            $bill->voided_at = current_time('mysql');
            if (!$bill->save()) {
                throw new LedgerException('The bill could not be voided.');
            }

            $this->reverseOrRefuse($bill);

            ExpenseActivityLog::recordFor($bill, ExpenseActivityLog::ACTION_BILL_VOIDED, 'Voided ' . $bill->referenceLabel() . ': ' . $reason, ['reason' => $reason], $actorId);
        });
    }

    /** amount_paid, credits_applied, balance_due and status from the allocations and credits, in Money. */
    public function settle(Bill $bill): void
    {
        $bill->settle();
    }

    // -- Payments

    /**
     * One payment, one paying account, the allocations as the modal
     * sent them, each bill settled, then the posting, in one
     * transaction (modules/expenses.md 4 and 5).
     *
     * @param list<array{bill_id: int, amount: Money}> $allocations
     */
    public function recordPayment(Vendor $vendor, PaymentDraft $draft, array $allocations, int $actorId): BillPayment
    {
        return $this->holdingVendor((int) $vendor->id, function () use ($vendor, $draft, $allocations, $actorId): BillPayment {
            return $this->recordPaymentHeld($vendor, $draft, $allocations, $actorId);
        });
    }

    /** recordPayment(), under its vendor's lock, on the rows as they stand. */
    private function recordPaymentHeld(Vendor $vendor, PaymentDraft $draft, array $allocations, int $actorId): BillPayment
    {
        if ($vendor->isDraft() || $vendor->isDeleted()) {
            throw new LedgerException('Choose a vendor from the list.');
        }
        if ($vendor->isArchived()) {
            throw new LedgerException($vendor->displayTitle() . ' is archived. Restore it to record a payment.');
        }
        if ($draft->amount->isZero() || $draft->amount->isNegative()) {
            throw new LedgerException('Enter an amount above zero.');
        }
        if (!isset(BillPayment::METHOD_LABELS[$draft->method])) {
            throw new LedgerException('Choose how it was paid.');
        }

        $dateRefusal = $this->periods->documentDateRefusal($draft->paidOn);
        if ($dateRefusal !== null) {
            throw new LedgerException($dateRefusal);
        }

        $account = $this->payingAccount($draft->payingAccountId);
        $rows    = $this->checkAllocations($vendor, $allocations, $draft->amount);

        return Transaction::run(function () use ($vendor, $draft, $account, $rows, $actorId): BillPayment {
            $payment                    = new BillPayment();
            $payment->vendor_id         = (int) $vendor->id;
            $payment->paid_on           = $draft->paidOn;
            $payment->amount            = $draft->amount->toDecimal();
            $payment->method            = $draft->method;
            $payment->reference_note    = $this->text($draft->referenceNote, 100);
            $payment->paying_account_id = (int) $account->id;
            $payment->memo              = $this->text($draft->memo);
            $payment->recorded_by       = $actorId > 0 ? $actorId : null;

            if (!$payment->save()) {
                throw new LedgerException('The payment could not be saved.');
            }

            $references = [];
            foreach ($rows as $row) {
                if ($row['expense'] instanceof Expense) {
                    $this->allocateExpense($payment, $row['expense'], $row['amount']);
                    $references[] = $row['expense']->referenceLabel();

                    ExpenseActivityLog::recordFor(
                        $row['expense'],
                        ExpenseActivityLog::ACTION_PAYMENT_APPLIED,
                        $payment->referenceLabel() . ' paid back ' . FormatUtils::currency($row['amount']->toDecimal(), $payment->currency()) . ' of ' . $row['expense']->referenceLabel(),
                        ['payment_id' => (int) $payment->id, 'amount' => $row['amount']->toDecimal()],
                        $actorId
                    );
                    continue;
                }

                $this->allocate($payment, $row['bill'], $row['amount']);
                $row['bill']->settle();
                $references[] = $row['bill']->referenceLabel();

                ExpenseActivityLog::recordFor(
                    $row['bill'],
                    ExpenseActivityLog::ACTION_PAYMENT_APPLIED,
                    $payment->referenceLabel() . ' put ' . FormatUtils::currency($row['amount']->toDecimal(), $payment->currency()) . ' on ' . $row['bill']->referenceLabel(),
                    ['payment_id' => (int) $payment->id, 'amount' => $row['amount']->toDecimal()],
                    $actorId
                );
            }

            ExpenseActivityLog::recordFor(
                $payment,
                ExpenseActivityLog::ACTION_PAYMENT_RECORDED,
                'Recorded ' . $payment->referenceLabel() . ': ' . FormatUtils::currency($draft->amount->toDecimal(), $payment->currency())
                    . ' by ' . strtolower($payment->methodLabel()) . ' to ' . $vendor->displayTitle()
                    . ($references === [] ? '' : ' for ' . implode(', ', $references)),
                ['amount' => $draft->amount->toDecimal(), 'account_id' => (int) $account->id, 'bills' => $references],
                $actorId
            );

            $this->poster->post($payment);

            return $payment;
        });
    }

    /** An unapplied remainder onto a bill (modules/expenses.md 4, Apply). */
    public function applyPayment(Bill $bill, BillPayment $payment, Money $amount, int $actorId): void
    {
        $this->holdingVendor((int) $bill->vendor_id, function () use ($bill, $payment, $amount, $actorId): void {
            $bill    = Bill::findAny((int) $bill->id) ?? $bill;
            $payment = BillPayment::findAny((int) $payment->id) ?? $payment;

            $this->applyPaymentHeld($bill, $payment, $amount, $actorId);
        });
    }

    /** applyPayment(), under its vendor's lock, on the rows as they stand. */
    private function applyPaymentHeld(Bill $bill, BillPayment $payment, Money $amount, int $actorId): void
    {
        if ($payment->isVoided()) {
            throw new LedgerException($payment->referenceLabel() . ' is voided.');
        }
        if ((int) $payment->vendor_id !== (int) $bill->vendor_id) {
            throw new LedgerException($payment->referenceLabel() . ' was paid to another vendor.');
        }

        $this->requireOutstanding($bill);

        if ($amount->isZero() || $amount->isNegative()) {
            throw new LedgerException('Enter an amount above zero.');
        }

        $unapplied = $payment->unapplied();
        if ($amount->compare($unapplied) > 0) {
            throw new LedgerException($payment->referenceLabel() . ' has ' . FormatUtils::currency($unapplied->toDecimal(), $payment->currency()) . ' unapplied. Apply that or less.');
        }
        if ($amount->compare($bill->balanceDue()) > 0) {
            throw new LedgerException($bill->referenceLabel() . ' has ' . FormatUtils::currency($bill->balanceDue()->toDecimal(), $bill->currency()) . ' due. Apply that or less.');
        }

        // Putting it on a bill posts the payment again, which reverses
        // the entry that stands; one a reconciled line names is frozen.
        $refusal = $payment->reconciledRefusal();
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }

        Transaction::run(function () use ($bill, $payment, $amount, $actorId): void {
            $this->allocate($payment, $bill, $amount);
            $bill->settle();

            ExpenseActivityLog::recordFor(
                $bill,
                ExpenseActivityLog::ACTION_PAYMENT_APPLIED,
                'Applied ' . FormatUtils::currency($amount->toDecimal(), $payment->currency()) . ' of ' . $payment->referenceLabel() . ' to ' . $bill->referenceLabel(),
                ['payment_id' => (int) $payment->id, 'amount' => $amount->toDecimal()],
                $actorId
            );

            // The payable line now names this bill, so the payment
            // posts again, whole (modules/reports.md 3).
            $this->poster->post($payment);
        });
    }

    /** The entry reverses, the allocations drop and the bills reopen, with a reason. */
    public function voidPayment(BillPayment $payment, string $reason, int $actorId): void
    {
        $this->holdingVendor((int) $payment->vendor_id, function () use ($payment, $reason, $actorId): void {
            $payment = BillPayment::findAny((int) $payment->id) ?? $payment;

            $this->voidPaymentHeld($payment, $reason, $actorId);
        });
    }

    /** voidPayment(), under its vendor's lock, on the rows as they stand. */
    private function voidPaymentHeld(BillPayment $payment, string $reason, int $actorId): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new LedgerException('Say why the payment is voided.');
        }
        if ($payment->isVoided()) {
            throw new LedgerException($payment->referenceLabel() . ' is already voided.');
        }

        $refusal = $payment->lockRefusal() ?? $payment->reconciledRefusal();
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }

        Transaction::run(function () use ($payment, $reason, $actorId): void {
            $bills    = [];
            $expenses = [];
            foreach ($payment->allocations() as $allocation) {
                $bill = $allocation->bill_id ? Bill::find((int) $allocation->bill_id) : null;
                if ($bill instanceof Bill) {
                    $bills[(int) $bill->id] = $bill;
                }
                $expense = $allocation->expense_id ? Expense::find((int) $allocation->expense_id) : null;
                if ($expense instanceof Expense) {
                    $expenses[(int) $expense->id] = $expense;
                }
            }

            $payment->voided_at = current_time('mysql');
            if (!$payment->save()) {
                throw new LedgerException('The payment could not be voided.');
            }

            $this->allocations->deleteByPayment((int) $payment->id);
            foreach ($bills as $bill) {
                $bill->settle();
                ExpenseActivityLog::recordFor($bill, ExpenseActivityLog::ACTION_PAYMENT_VOIDED, $payment->referenceLabel() . ' voided: ' . $reason, ['payment_id' => (int) $payment->id, 'reason' => $reason], $actorId);
            }
            foreach ($expenses as $expense) {
                ExpenseActivityLog::recordFor($expense, ExpenseActivityLog::ACTION_PAYMENT_VOIDED, $payment->referenceLabel() . ' voided: ' . $reason . '; the expense is owed again', ['payment_id' => (int) $payment->id, 'reason' => $reason], $actorId);
            }

            $this->reverseOrRefuse($payment);

            ExpenseActivityLog::recordFor($payment, ExpenseActivityLog::ACTION_PAYMENT_VOIDED, 'Voided ' . $payment->referenceLabel() . ': ' . $reason, ['reason' => $reason], $actorId);
        });
    }

    // -- Credits

    /** Issued and applied to the bill in one transaction; refused above the balance with the split (modules/expenses.md 4). */
    public function credit(Bill $bill, CreditDraft $draft, int $actorId): VendorCredit
    {
        return $this->holdingVendor((int) $bill->vendor_id, function () use ($bill, $draft, $actorId): VendorCredit {
            $bill = Bill::findAny((int) $bill->id) ?? $bill;

            return $this->creditHeld($bill, $draft, $actorId);
        });
    }

    /** credit(), under its vendor's lock, on the rows as they stand. */
    private function creditHeld(Bill $bill, CreditDraft $draft, int $actorId): VendorCredit
    {
        $this->requireOutstanding($bill);
        $this->requireCreditable($draft);
        $this->requireWithinBalance($bill, $draft->amount);

        return Transaction::run(function () use ($bill, $draft, $actorId): VendorCredit {
            $credit = $this->issue((int) $bill->vendor_id, $draft->creditDate, $draft->amount, $draft->accountId, $draft->reason, $actorId, $bill);

            $bill->settle();

            ExpenseActivityLog::recordFor(
                $credit,
                ExpenseActivityLog::ACTION_CREDIT_ISSUED,
                'Issued ' . $credit->referenceLabel() . ': ' . FormatUtils::currency($draft->amount->toDecimal(), $credit->currency()) . ' against ' . $bill->referenceLabel(),
                ['amount' => $draft->amount->toDecimal(), 'bill_id' => (int) $bill->id, 'account_id' => $draft->accountId],
                $actorId
            );
            ExpenseActivityLog::recordFor(
                $bill,
                ExpenseActivityLog::ACTION_CREDIT_APPLIED,
                $credit->referenceLabel() . ' took ' . FormatUtils::currency($draft->amount->toDecimal(), $credit->currency()) . ' off ' . $bill->referenceLabel(),
                ['credit_id' => (int) $credit->id, 'amount' => $draft->amount->toDecimal()],
                $actorId
            );

            $this->poster->post($credit);

            return $credit;
        });
    }

    /**
     * A credit held with its vendor and no bill (modules/setup.md 5, A
     * vendor credit held with its vendor): what a vendor owed the
     * business in the product it came from, a vendor credit or a
     * payment no bill had taken. The move is its one caller; by hand
     * a credit is made from a bill. It checks what credit() checks
     * but the bill and its balance, and its date may precede the
     * Books start date: the credit is then an opening one, and the
     * lock is asked about the day its entry carries.
     */
    public function holdCredit(Vendor $vendor, CreditDraft $draft, int $actorId): VendorCredit
    {
        return $this->holdingVendor((int) $vendor->id, function () use ($vendor, $draft, $actorId): VendorCredit {
            return $this->holdCreditHeld($vendor, $draft, $actorId);
        });
    }

    /** holdCredit(), under its vendor's lock, on the rows as they stand. */
    private function holdCreditHeld(Vendor $vendor, CreditDraft $draft, int $actorId): VendorCredit
    {
        if (!$vendor->id || $vendor->isDraft() || $vendor->isDeleted() || $vendor->isStaff()) {
            throw new LedgerException('Choose the vendor the credit is held with.');
        }

        $this->requireCreditable($draft, true);

        return Transaction::run(function () use ($vendor, $draft, $actorId): VendorCredit {
            $credit = $this->issue((int) $vendor->id, $draft->creditDate, $draft->amount, $draft->accountId, $draft->reason, $actorId);

            ExpenseActivityLog::recordFor(
                $credit,
                ExpenseActivityLog::ACTION_CREDIT_ISSUED,
                'Held ' . $credit->referenceLabel() . ' with ' . $vendor->displayTitle() . ': ' . FormatUtils::currency($draft->amount->toDecimal(), $credit->currency()),
                ['amount' => $draft->amount->toDecimal(), 'account_id' => $draft->accountId, 'held' => true],
                $actorId
            );

            $this->poster->post($credit);

            return $credit;
        });
    }

    /**
     * An available credit onto a bill of its vendor. One that is more
     * than the bill owes is split (splitOnto()): the bill takes what
     * it owes and the rest stays with the vendor.
     *
     * @return array{applied: VendorCredit, held: ?VendorCredit} the credit now on the bill, and the one that holds the rest after a split
     */
    public function applyCredit(Bill $bill, VendorCredit $credit, int $actorId): array
    {
        return $this->holdingVendor((int) $bill->vendor_id, function () use ($bill, $credit, $actorId): array {
            $bill   = Bill::findAny((int) $bill->id) ?? $bill;
            $credit = VendorCredit::findAny((int) $credit->id) ?? $credit;

            return $this->applyCreditHeld($bill, $credit, $actorId);
        });
    }

    /** applyCredit(), under its vendor's lock, on the rows as they stand. */
    private function applyCreditHeld(Bill $bill, VendorCredit $credit, int $actorId): array
    {
        if (!$credit->isAvailable()) {
            throw new LedgerException($credit->referenceLabel() . ' is not available.');
        }
        if ((int) $credit->vendor_id !== (int) $bill->vendor_id) {
            throw new LedgerException($credit->referenceLabel() . ' was issued by another vendor.');
        }

        $this->requireOutstanding($bill);

        if ($credit->amount()->compare($bill->balanceDue()) > 0) {
            return $this->splitOnto($bill, $credit, $actorId);
        }

        Transaction::run(function () use ($bill, $credit, $actorId): void {
            $credit->status          = VendorCredit::STATUS_APPLIED;
            $credit->applied_bill_id = (int) $bill->id;
            $credit->applied_at      = current_time('mysql');

            if (!$credit->save()) {
                throw new LedgerException('The credit could not be applied.');
            }

            $bill->settle();

            ExpenseActivityLog::recordFor(
                $bill,
                ExpenseActivityLog::ACTION_CREDIT_APPLIED,
                $credit->referenceLabel() . ' took ' . FormatUtils::currency($credit->amount()->toDecimal(), $credit->currency()) . ' off ' . $bill->referenceLabel(),
                ['credit_id' => (int) $credit->id, 'amount' => $credit->amount()->toDecimal()],
                $actorId
            );

            // The payable line now names this bill, so the credit
            // posts again (modules/reports.md 3).
            $this->poster->post($credit);
        });

        return ['applied' => $credit, 'held' => null];
    }

    /**
     * A credit that is more than the bill owes (modules/setup.md 5,
     * Applying). A credit's amount is frozen once posted, so the
     * credit ends and two stand in its place, each with its date, its
     * category and its reason: one applied for what the bill owes,
     * one available for the rest. The three entries net to the move
     * of what the bill took, from the vendor's credit to the bill.
     *
     * It is not refused for the lock date as a void by hand is:
     * nothing leaves the books, and an entry dated in a locked month
     * takes the first open day (POSTING.md 5).
     *
     * @return array{applied: VendorCredit, held: VendorCredit}
     */
    private function splitOnto(Bill $bill, VendorCredit $credit, int $actorId): array
    {
        $takes = $bill->balanceDue();
        $rest  = $credit->amount()->minus($takes);

        return Transaction::run(function () use ($bill, $credit, $takes, $rest, $actorId): array {
            $date     = $credit->postingDate();
            $account  = (int) $credit->account_id;
            $reason   = $credit->reason === null ? null : (string) $credit->reason;
            $currency = $credit->currency();

            $applied = $this->issue((int) $credit->vendor_id, $date, $takes, $account, $reason, $actorId, $bill);
            $held    = $this->issue((int) $credit->vendor_id, $date, $rest, $account, $reason, $actorId);
            $split   = 'Split into ' . $applied->referenceLabel() . ' and ' . $held->referenceLabel();

            $credit->status    = VendorCredit::STATUS_VOIDED;
            $credit->voided_at = current_time('mysql');
            if (!$credit->save()) {
                throw new LedgerException('The credit could not be split.');
            }

            $bill->settle();

            $whole = FormatUtils::currency($credit->amount()->toDecimal(), $currency);
            $took  = FormatUtils::currency($takes->toDecimal(), $currency);
            $left  = FormatUtils::currency($rest->toDecimal(), $currency);

            ExpenseActivityLog::recordFor($credit, ExpenseActivityLog::ACTION_CREDIT_VOIDED, 'Voided ' . $credit->referenceLabel() . ': ' . $split, ['reason' => $split, 'split' => [(int) $applied->id, (int) $held->id]], $actorId);
            ExpenseActivityLog::recordFor($applied, ExpenseActivityLog::ACTION_CREDIT_ISSUED, 'Issued ' . $applied->referenceLabel() . ': ' . $took . ' of ' . $credit->referenceLabel() . ' (' . $whole . '), against ' . $bill->referenceLabel(), ['amount' => $takes->toDecimal(), 'bill_id' => (int) $bill->id, 'account_id' => $account, 'split_from' => (int) $credit->id], $actorId);
            ExpenseActivityLog::recordFor($held, ExpenseActivityLog::ACTION_CREDIT_ISSUED, 'Held ' . $held->referenceLabel() . ' with ' . $held->vendorName() . ': ' . $left . ' left of ' . $credit->referenceLabel(), ['amount' => $rest->toDecimal(), 'account_id' => $account, 'split_from' => (int) $credit->id, 'held' => true], $actorId);
            ExpenseActivityLog::recordFor($bill, ExpenseActivityLog::ACTION_CREDIT_APPLIED, $applied->referenceLabel() . ' took ' . $took . ' off ' . $bill->referenceLabel(), ['credit_id' => (int) $applied->id, 'amount' => $takes->toDecimal()], $actorId);

            $this->poster->void($credit);
            $this->poster->post($applied);
            $this->poster->post($held);

            return ['applied' => $applied, 'held' => $held];
        });
    }

    /** The entry reverses and the credit comes off its bill, with a reason. */
    public function voidCredit(VendorCredit $credit, string $reason, int $actorId): void
    {
        $this->holdingVendor((int) $credit->vendor_id, function () use ($credit, $reason, $actorId): void {
            $credit = VendorCredit::findAny((int) $credit->id) ?? $credit;

            $this->voidCreditHeld($credit, $reason, $actorId);
        });
    }

    /** voidCredit(), under its vendor's lock, on the rows as they stand. */
    private function voidCreditHeld(VendorCredit $credit, string $reason, int $actorId): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new LedgerException('Say why the credit is voided.');
        }
        if ($credit->isVoided()) {
            throw new LedgerException($credit->referenceLabel() . ' is already voided.');
        }

        $refusal = $credit->lockRefusal();
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }

        Transaction::run(function () use ($credit, $reason, $actorId): void {
            $bill = $credit->applied_bill_id ? Bill::find((int) $credit->applied_bill_id) : null;

            $credit->status    = VendorCredit::STATUS_VOIDED;
            $credit->voided_at = current_time('mysql');
            if (!$credit->save()) {
                throw new LedgerException('The credit could not be voided.');
            }

            if ($bill instanceof Bill) {
                $bill->settle();
                ExpenseActivityLog::recordFor($bill, ExpenseActivityLog::ACTION_CREDIT_VOIDED, $credit->referenceLabel() . ' voided: ' . $reason, ['credit_id' => (int) $credit->id, 'reason' => $reason], $actorId);
            }

            $this->reverseOrRefuse($credit);

            ExpenseActivityLog::recordFor($credit, ExpenseActivityLog::ACTION_CREDIT_VOIDED, 'Voided ' . $credit->referenceLabel() . ': ' . $reason, ['reason' => $reason], $actorId);
        });
    }

    // -- Helpers

    /**
     * Runs $work under the vendor's money lock, taken once a request:
     * a payment, an apply, a credit or a void on one vendor's bills is
     * decided on the rows as they stand once the one before it has
     * written. Until pass 5 of the security review each was decided on
     * the rows as loaded, so two requests at once could pay one bill
     * twice over, put one payment on bills past its amount, split one
     * credit twice, or void a bill a payment had just reached (R2, a
     * second door to P5-21).
     */
    private function holdingVendor(int $vendorId, callable $work): mixed
    {
        if (isset(self::$heldVendors[$vendorId])) {
            return $work();
        }

        $lock = self::VENDOR_LOCK . $vendorId;
        if (!Lock::acquire($lock, self::VENDOR_LOCK_TTL, self::VENDOR_LOCK_WAIT)) {
            throw new LedgerException('Another payment or credit for this vendor is being recorded. Try again in a moment.');
        }

        self::$heldVendors[$vendorId] = true;
        try {
            return $work();
        } finally {
            unset(self::$heldVendors[$vendorId]);
            Lock::release($lock);
        }
    }


    /**
     * A void's reversal, inside the void's own transaction: where the
     * ledger refuses it the void is refused whole, so a document never
     * reads void while its entry stands. The poster's answer went
     * unread until pass 5 of the security review.
     */
    private function reverseOrRefuse(AbstractModel&PostsToLedger $document): void
    {
        if ($this->poster->void($document) === LedgerPoster::FAILED) {
            throw new LedgerException($document->referenceLabel() . ' was not voided: the ledger could not reverse its entry. Nothing was changed.');
        }
    }

    /**
     * The modal's allocations against the vendor's bills: each bill the
     * vendor's and outstanding, each amount above zero and within the
     * bill's balance, no bill twice, and the sum within the payment.
     *
     * @param  list<array{bill_id: int, amount: Money}> $allocations
     * @return list<array{bill: Bill, amount: Money}>
     */
    private function checkAllocations(Vendor $vendor, array $allocations, Money $amount): array
    {
        $rows = [];
        $sum  = Money::ofMinor(0, $amount->currency());
        $seen = [];

        foreach ($allocations as $allocation) {
            $billId    = (int) ($allocation['bill_id'] ?? 0);
            $expenseId = (int) ($allocation['expense_id'] ?? 0);
            $share     = $allocation['amount'] ?? null;
            if (($billId <= 0 && $expenseId <= 0) || ($billId > 0 && $expenseId > 0) || !$share instanceof Money) {
                throw new LedgerException('Each allocation names a bill or an expense, and an amount.');
            }

            $key = $billId > 0 ? 'bill:' . $billId : 'expense:' . $expenseId;
            if (isset($seen[$key])) {
                throw new LedgerException('A bill or an expense is allocated once in a payment.');
            }
            $seen[$key] = true;

            if ($share->isZero()) {
                continue;
            }
            if ($share->isNegative()) {
                throw new LedgerException('An allocation is an amount above zero.');
            }

            if ($expenseId > 0) {
                $expense = $this->frontedExpense($vendor, $expenseId);
                $owed    = $this->owedOnExpense($expense);

                if ($share->compare($owed) > 0) {
                    throw new LedgerException($expense->referenceLabel() . ' has ' . FormatUtils::currency($owed->toDecimal(), $expense->currency()) . ' to pay back. Allocate that or less.');
                }

                $rows[] = ['bill' => null, 'expense' => $expense, 'amount' => $share];
                $sum    = $sum->plus($share);
                continue;
            }

            $bill = Bill::find($billId);
            if (!$bill instanceof Bill || (int) $bill->vendor_id !== (int) $vendor->id) {
                throw new LedgerException('Choose bills of ' . $vendor->displayTitle() . '.');
            }

            $this->requireOutstanding($bill);

            if ($share->compare($bill->balanceDue()) > 0) {
                throw new LedgerException($bill->referenceLabel() . ' has ' . FormatUtils::currency($bill->balanceDue()->toDecimal(), $bill->currency()) . ' due. Allocate that or less.');
            }

            $rows[] = ['bill' => $bill, 'expense' => null, 'amount' => $share];
            $sum    = $sum->plus($share);
        }

        if ($sum->compare($amount) > 0) {
            throw new LedgerException('The allocations are more than the payment.');
        }

        return $rows;
    }

    /** One allocation row per payment and bill: a second application of the same payment rewrites the row with the sum. */
    private function allocate(BillPayment $payment, Bill $bill, Money $amount): void
    {
        foreach ($this->allocations->findByPayment((int) $payment->id) as $existing) {
            if ((int) $existing->bill_id === (int) $bill->id) {
                $amount = $amount->plus($existing->amount());
                $this->allocations->hardDelete((int) $existing->id);
            }
        }

        $row             = new BillPaymentAllocation();
        $row->payment_id = (int) $payment->id;
        $row->bill_id    = (int) $bill->id;
        $row->amount     = $amount->toDecimal();

        if (!$row->save()) {
            throw new LedgerException('The allocation could not be saved.');
        }
    }

    /** A payment's share of a team member's expense; a second allocation to the same expense adds to the first. */
    private function allocateExpense(BillPayment $payment, Expense $expense, Money $amount): void
    {
        foreach ($this->allocations->findByPayment((int) $payment->id) as $existing) {
            if ((int) ($existing->expense_id ?? 0) === (int) $expense->id) {
                $amount = $amount->plus($existing->amount());
                $this->allocations->hardDelete((int) $existing->id);
            }
        }

        $row             = new BillPaymentAllocation();
        $row->payment_id = (int) $payment->id;
        $row->expense_id = (int) $expense->id;
        $row->amount     = $amount->toDecimal();

        if (!$row->save()) {
            throw new LedgerException('The allocation could not be saved.');
        }
    }

    /** A promoted expense the staff vendor's own team member paid for, else the sentence (round C). */
    private function frontedExpense(Vendor $vendor, int $expenseId): Expense
    {
        $expense = Expense::find($expenseId);

        if (!$vendor->isStaff()
            || !$expense instanceof Expense
            || $expense->isDraft()
            || $expense->isDeleted()
            || (string) $expense->paid_by !== Expense::PAID_BY_STAFF
            || (int) $expense->paid_by_user_id !== (int) $vendor->user_id
        ) {
            throw new LedgerException('Choose expenses ' . $vendor->displayTitle() . ' paid for.');
        }

        return $expense;
    }

    /** What a team member is still owed on one expense: its total less what the payments not voided paid back. */
    public function owedOnExpense(Expense $expense): Money
    {
        $paid = Money::fromDecimal((string) ($this->allocations->sumForExpense((int) $expense->id) ?: '0'), $expense->currency());

        return $expense->total()->minus($paid);
    }

    /**
     * A credit written whole: applied to the bill given, else
     * available with its vendor. The caller logs it and posts it.
     */
    private function issue(int $vendorId, string $date, Money $amount, int $accountId, ?string $reason, int $actorId, ?Bill $bill = null): VendorCredit
    {
        $credit              = new VendorCredit();
        $credit->vendor_id   = $vendorId;
        $credit->credit_date = $date;
        $credit->amount      = $amount->toDecimal();
        $credit->account_id  = $accountId;
        $credit->reason      = $this->text($reason);
        $credit->status      = $bill instanceof Bill ? VendorCredit::STATUS_APPLIED : VendorCredit::STATUS_AVAILABLE;
        $credit->created_by  = $actorId > 0 ? $actorId : null;

        if ($bill instanceof Bill) {
            $credit->applied_bill_id = (int) $bill->id;
            $credit->applied_at      = current_time('mysql');
        }

        if (!$credit->save()) {
            throw new LedgerException('The credit could not be saved.');
        }

        return $credit;
    }

    /**
     * What any new credit must have: an amount above zero, a date the
     * books take and a category. A credit held with its vendor may be
     * dated before the Books start date ($held).
     */
    private function requireCreditable(CreditDraft $draft, bool $held = false): void
    {
        if ($draft->amount->isZero() || $draft->amount->isNegative()) {
            throw new LedgerException('Enter an amount above zero.');
        }

        $dateRefusal = $this->periods->documentDateRefusal($draft->creditDate, $held, 'Credits');
        if ($dateRefusal !== null) {
            throw new LedgerException($dateRefusal);
        }

        $category = BillLine::validateCategory($draft->accountId, 'account_id');
        if ($category instanceof ValidationError) {
            throw new LedgerException($category->message);
        }
        if ($draft->accountId <= 0) {
            throw new LedgerException('Choose the category the credit reduces.');
        }
    }

    /** Open or partial: "Finish the bill first." for a draft, "Nothing is owed on this bill." otherwise. */
    private function requireOutstanding(Bill $bill): void
    {
        if ($bill->isDraft()) {
            throw new LedgerException('Finish the bill first.');
        }
        if (!$bill->isOutstanding() || $bill->balanceDue()->isZero() || $bill->balanceDue()->isNegative()) {
            throw new LedgerException('Nothing is owed on this bill.');
        }
    }

    /** "The credit is more than the $120.00 balance. Enter $120.00 here and a second credit for the rest." */
    private function requireWithinBalance(Bill $bill, Money $amount): void
    {
        $balance = $bill->balanceDue();
        if ($amount->compare($balance) > 0) {
            $figure = FormatUtils::currency($balance->toDecimal(), $bill->currency());
            throw new LedgerException('The credit is more than the ' . $figure . ' balance. Enter ' . $figure . ' here and a second credit for the rest.');
        }
    }

    /**
     * A live bank, card or cash account, one the paying picker lists
     * (AccountOptions::payingAccounts()), or Owner's Investment for the
     * owner's own money. Any asset or liability used to pass, so a
     * payment could be recorded as paid from Accounts Payable itself.
     */
    private function payingAccount(int $accountId): Account
    {
        $account = $accountId > 0 ? Account::find($accountId) : null;

        if (!$account instanceof Account || $account->isDraft() || $account->isArchived()) {
            throw new LedgerException('Choose a live bank, card or cash account, or My own money.');
        }

        $moneyAccount = isset(AccountOptions::payingAccounts()[(int) $account->id])
            || (string) $account->system_key === SystemAccounts::OWNER_INVESTMENT;

        if (!$moneyAccount) {
            throw new LedgerException('Choose a live bank, card or cash account, or My own money.');
        }

        return $account;
    }

    private function text(?string $value, ?int $max = null): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }

        return $max === null ? $value : mb_substr($value, 0, $max);
    }

    // -- The reminder's gate (modules/expenses.md 8)

    /**
     * Whether af-bill-due still goes out: the bill stands, open or
     * partial, with a balance owed. The reconciler drops the queued
     * row when a save changes that; this catches a payment that lands
     * between its read and the send.
     */
    public static function stillOwed(object $recipient, array $context): bool
    {
        $bill = Bill::find((int) ($context['bill_id'] ?? 0));

        return $bill instanceof Bill && !$bill->isDeleted() && $bill->owes();
    }
}
