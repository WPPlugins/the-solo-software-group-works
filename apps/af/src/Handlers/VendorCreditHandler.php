<?php
// src/Handlers/VendorCreditHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Expenses\BillService;
use TSSG\Works\Af\Expenses\CreditDraft;
use TSSG\Works\Af\Handlers\Traits\ConfirmsFutureDates;
use TSSG\Works\Af\Handlers\Traits\ReadsAmounts;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\VendorCredit;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Utils\FormatUtils;

/**
 * The vendor credit modal and a bill's Apply (modules/expenses.md 4
 * and 6): issue writes a credit against a bill and applies it in one
 * transaction, refused above the balance with the split; apply takes
 * an available credit onto a bill; void, a Works Manager's, reverses
 * it. A date after today asks first; the amount becomes Money before
 * the service sees it.
 */
final class VendorCreditHandler extends AbstractAjaxHandler
{
    use ConfirmsFutureDates;
    use ReadsAmounts;

    private const FEATURES_ACTIONS = ['tssg_af_credit_void'];

    protected static function nonceAction(): string
    {
        return 'tssg_af_credit';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_credit_issue' => 'issue',
            'tssg_af_credit_apply' => 'apply',
            'tssg_af_credit_void'  => 'void',
        ];
    }

    protected static function capability(): string
    {
        return in_array(self::dispatchedAction(), self::FEATURES_ACTIONS, true)
            ? Access::CAP_FEATURES
            : Access::capabilityForHandler(static::class);
    }

    /** POST: bill_id, credit_date (Y-m-d), amount, account_id, reason, future_ok. */
    public static function issue(): array
    {
        $bill    = self::requireModel(Bill::class, 'bill_id');
        $date    = trim(self::requireString('credit_date'));
        $amount  = self::requireAmount('amount', AfSettings::currency());
        $account = self::requireInt('account_id');
        $reason  = trim(self::optionalTextarea('reason'));

        self::requireFutureConfirmed($date, 'credit');

        try {
            $credit = (new BillService())->credit($bill, new CreditDraft($date, $amount, $account, $reason === '' ? null : $reason), get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        $bill = Bill::find((int) $bill->id) ?? $bill;

        return [
            'message'       => 'Issued ' . $credit->referenceLabel() . ' against ' . $bill->referenceLabel() . '.',
            'id'            => (int) $credit->id,
            'reference'     => $credit->referenceLabel(),
            'balance_label' => FormatUtils::currency($bill->balanceDue()->toDecimal(), $bill->currency()),
            'status'        => (string) $bill->status,
        ];
    }

    /** POST: bill_id, credit_id. */
    public static function apply(): array
    {
        $bill   = self::requireModel(Bill::class, 'bill_id');
        $credit = self::requireModel(VendorCredit::class, 'credit_id');

        try {
            $result = (new BillService())->applyCredit($bill, $credit, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        $bill = Bill::find((int) $bill->id) ?? $bill;
        $held = $result['held'];

        // A credit that was more than the bill owed was split: the
        // bill took what it owed and the rest stays with the vendor.
        $message = $held instanceof VendorCredit
            ? 'Applied ' . FormatUtils::currency($result['applied']->amount()->toDecimal(), $bill->currency()) . ' of ' . $credit->referenceLabel() . ' to ' . $bill->referenceLabel()
                . '. ' . $held->referenceLabel() . ' holds the ' . FormatUtils::currency($held->amount()->toDecimal(), $bill->currency()) . ' left.'
            : 'Applied ' . $credit->referenceLabel() . ' to ' . $bill->referenceLabel() . '.';

        return [
            'message'       => $message,
            'balance_label' => FormatUtils::currency($bill->balanceDue()->toDecimal(), $bill->currency()),
            'status'        => (string) $bill->status,
        ];
    }

    /** POST: credit_id, reason. A Works Manager's. */
    public static function void(): array
    {
        $credit = self::requireModel(VendorCredit::class, 'credit_id');
        $reason = trim(self::requireString('reason'));

        try {
            (new BillService())->voidCredit($credit, $reason, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Voided ' . $credit->referenceLabel() . '.'];
    }
}
