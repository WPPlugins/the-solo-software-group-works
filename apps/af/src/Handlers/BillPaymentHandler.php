<?php
// src/Handlers/BillPaymentHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Expenses\BillService;
use TSSG\Works\Af\Expenses\ExpenseService;
use TSSG\Works\Af\Expenses\PaymentDraft;
use TSSG\Works\Af\Handlers\Traits\ConfirmsFutureDates;
use TSSG\Works\Af\Handlers\Traits\ReadsAmounts;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\BillPayment;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Repository\BillPaymentRepository;
use TSSG\Works\Af\Repository\ExpenseRepository;
use TSSG\Works\Af\Repository\VendorCreditRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;

/**
 * The payment modal and a bill's Apply (modules/expenses.md 4 and 6):
 * items lists what a vendor is owed for the modal to allocate across,
 * record writes the payment with its allocations through BillService
 * in one transaction, apply puts an unapplied remainder on a bill, and
 * void, a Works Manager's, reverses the payment and reopens its bills.
 * A date after today asks first (ConfirmsFutureDates); every amount
 * arrives as a decimal string and becomes Money before the service
 * sees it (ReadsAmounts); the allocations arrive as one JSON payload.
 */
final class BillPaymentHandler extends AbstractAjaxHandler
{
    use ConfirmsFutureDates;
    use ReadsAmounts;

    private const FEATURES_ACTIONS = ['tssg_af_payment_void'];

    protected static function nonceAction(): string
    {
        return 'tssg_af_payment';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_payment_items'  => 'items',
            'tssg_af_payment_record' => 'record',
            'tssg_af_payment_apply'  => 'apply',
            'tssg_af_payment_void'   => 'void',
        ];
    }

    protected static function capability(): string
    {
        return in_array(self::dispatchedAction(), self::FEATURES_ACTIONS, true)
            ? Access::CAP_FEATURES
            : Access::capabilityForHandler(static::class);
    }

    // -- The modal's list

    /**
     * POST: vendor_id. The vendor's open bills oldest first with their
     * balances, what already waits unapplied and, for a team member's
     * staff vendor, the expenses they fronted and are still owed
     * (round C).
     */
    public static function items(): array
    {
        $vendor   = self::requireModel(Vendor::class, 'vendor_id');
        $currency = AfSettings::currency();
        $bills    = [];
        $expenses = [];

        if ($vendor->isStaff()) {
            $service = new BillService();
            foreach ((new ExpenseRepository())->findFrontedByUser((int) $vendor->user_id) as $expense) {
                $owed = $service->owedOnExpense($expense);
                if ($owed->isZero() || $owed->isNegative()) {
                    continue;
                }

                $expenses[] = [
                    'id'            => (int) $expense->id,
                    'reference'     => $expense->referenceLabel(),
                    'date_label'    => FormatUtils::date((string) $expense->expense_date),
                    'paid_to'       => $expense->paidTo(),
                    'balance'       => $owed->toDecimal(),
                    'balance_label' => FormatUtils::currency($owed->toDecimal(), $currency),
                ];
            }
        }

        foreach (Bill::findOpenByVendor((int) $vendor->id) as $bill) {
            $bills[] = [
                'id'            => (int) $bill->id,
                'reference'     => $bill->referenceLabel(),
                'bill_date'     => (string) $bill->bill_date,
                'due_date'      => (string) ($bill->due_date ?? ''),
                'due_label'     => FormatUtils::date((string) ($bill->due_date ?? '')),
                'balance'       => $bill->balanceDue()->toDecimal(),
                'balance_label' => FormatUtils::currency($bill->balanceDue()->toDecimal(), $currency),
            ];
        }

        $unapplied = [];
        foreach ((new BillPaymentRepository())->findUnappliedByVendor((int) $vendor->id) as $payment) {
            $unapplied[] = [
                'id'        => (int) $payment->id,
                'reference' => $payment->referenceLabel(),
                'amount'    => $payment->unapplied()->toDecimal(),
                'label'     => $payment->referenceLabel() . ', ' . FormatUtils::currency($payment->unapplied()->toDecimal(), $currency) . ' unapplied',
            ];
        }

        $credits = [];
        foreach ((new VendorCreditRepository())->findAvailableByVendor((int) $vendor->id) as $credit) {
            $credits[] = [
                'id'        => (int) $credit->id,
                'reference' => $credit->referenceLabel(),
                'amount'    => $credit->amount()->toDecimal(),
                'label'     => $credit->referenceLabel() . ', ' . FormatUtils::currency($credit->amount()->toDecimal(), $currency),
            ];
        }

        return [
            'vendor'    => $vendor->displayTitle(),
            'currency'  => $currency,
            'staff'     => $vendor->isStaff(),
            'bills'     => $bills,
            'expenses'  => $expenses,
            'unapplied' => $unapplied,
            'credits'   => $credits,
        ];
    }

    // -- Recording

    /**
     * POST: vendor_id, paid_on (Y-m-d), amount, method, reference_note,
     * paying_account_id, memo, allocations (JSON: bill_id or expense_id
     * and amount each), future_ok. The service's refusals come back as
     * their sentences.
     */
    public static function record(): array
    {
        $vendor   = self::requireModel(Vendor::class, 'vendor_id');
        $paidOn   = trim(self::requireString('paid_on'));
        $currency = AfSettings::currency();
        $amount   = self::requireAmount('amount', $currency);
        $method   = self::optionalKey('method', BillPayment::METHOD_OTHER);
        $account  = self::requireInt('paying_account_id');
        $note     = trim(self::optionalString('reference_note'));
        $memo     = trim(self::optionalTextarea('memo'));

        self::requireFutureConfirmed($paidOn, 'payment');

        $allocations = [];
        foreach (self::optionalJson('allocations') ?? [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $allocations[] = [
                'bill_id'    => (int) ($row['bill_id'] ?? 0),
                'expense_id' => (int) ($row['expense_id'] ?? 0),
                'amount'     => self::amountFrom($row['amount'] ?? '', 'amount', $currency),
            ];
        }

        $draft = new PaymentDraft($paidOn, $amount, $method, $account, $note === '' ? null : $note, $memo === '' ? null : $memo);

        try {
            $payment = (new BillService())->recordPayment($vendor, $draft, $allocations, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        // The account the person paid from, kept for their next payment
        // and expense (modules/expenses.md 4, the person's last used).
        if (get_current_user_id() > 0 && (int) UserSettings::get(ExpenseService::LAST_PAID_FROM, 0) !== $account) {
            UserSettings::set(ExpenseService::LAST_PAID_FROM, $account);
        }

        return [
            'message'         => 'Recorded ' . $payment->referenceLabel() . '.',
            'id'              => (int) $payment->id,
            'reference'       => $payment->referenceLabel(),
            'unapplied'       => $payment->unapplied()->toDecimal(),
            'unapplied_label' => $payment->unapplied()->isZero() ? '' : 'Unapplied ' . FormatUtils::currency($payment->unapplied()->toDecimal(), $currency) . ', kept for a later bill',
        ];
    }

    /** POST: bill_id, payment_id, amount. An unapplied remainder onto a bill. */
    public static function apply(): array
    {
        $bill    = self::requireModel(Bill::class, 'bill_id');
        $payment = self::requireModel(BillPayment::class, 'payment_id');
        $amount  = self::requireAmount('amount', AfSettings::currency());

        try {
            (new BillService())->applyPayment($bill, $payment, $amount, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        $bill = Bill::find((int) $bill->id) ?? $bill;

        return [
            'message'       => 'Applied ' . FormatUtils::currency($amount->toDecimal(), $bill->currency()) . ' to ' . $bill->referenceLabel() . '.',
            'balance_label' => FormatUtils::currency($bill->balanceDue()->toDecimal(), $bill->currency()),
            'status'        => (string) $bill->status,
        ];
    }

    /** POST: payment_id, reason. A Works Manager's: the entry reverses, the allocations drop and the bills reopen. */
    public static function void(): array
    {
        $payment = self::requireModel(BillPayment::class, 'payment_id');
        $reason  = trim(self::requireString('reason'));

        try {
            (new BillService())->voidPayment($payment, $reason, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Voided ' . $payment->referenceLabel() . '.'];
    }
}
