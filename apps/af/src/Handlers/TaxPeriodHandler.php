<?php
// src/Handlers/TaxPeriodHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Handlers\Traits\ConfirmsFutureDates;
use TSSG\Works\Af\Handlers\Traits\ReadsAmounts;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Tax\Figures;
use TSSG\Works\Af\Tax\FilingService;
use TSSG\Works\Af\Tax\PaymentFacts;
use TSSG\Works\Af\Tax\Percent;
use TSSG\Works\Af\Tax\PeriodFigures;
use TSSG\Works\Af\Tax\TaxService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * The filing work (modules/taxes.md 6), a Works Manager's: the filing
 * modal's figures, Mark filed with or without the payment, Record
 * payment on a filed period, Undo payment, Reopen, the bulk bar's
 * Mark filed for periods with nothing due, and Assign. A payment
 * dated after today asks first (ConfirmsFutureDates); an amount
 * arrives as a decimal string and becomes Money before the service
 * sees it (ReadsAmounts). Every refusal is FilingService's or
 * TaxService's sentence, the lock date's and the journal's among
 * them, answered as it is. Books records the filing and files nothing.
 */
final class TaxPeriodHandler extends AbstractAjaxHandler
{
    use ConfirmsFutureDates;
    use ReadsAmounts;

    protected static function nonceAction(): string
    {
        return 'tssg_af_tax_period';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_tax_period_preview'      => 'preview',
            'tssg_af_tax_period_file'         => 'markFiled',
            'tssg_af_tax_period_pay'          => 'recordPayment',
            'tssg_af_tax_period_undo_payment' => 'undoPayment',
            'tssg_af_tax_period_reopen'       => 'reopen',
            'tssg_af_tax_period_bulk'         => 'bulkFile',
            'tssg_af_tax_assign'              => 'assign',
        ];
    }

    // -- The modal's figures

    /**
     * POST: period_id, and amount once the person has typed one. The
     * period's figures with what the modal needs to open on it (the
     * day it ended, whether it is filed already and with which date
     * and confirmation) and, for an amount that differs from the net
     * due, the difference in words and the accounts to count it as:
     * the expense accounts for more, Taxes and Licenses first when the
     * chart has it; the income accounts for less, Other Income first.
     */
    public static function preview(): array
    {
        $period  = self::requireModel(TaxPeriod::class, 'period_id');
        $ledger  = new LedgerQuery();
        $figures = (new PeriodFigures($ledger))->for($period);
        $due     = $figures->due();

        $answer = [
            'period'       => $period->displayTitle(),
            'figures'      => self::figuresFor($figures, $ledger),
            'due'          => $due->toDecimal(),
            'ended_on'     => (string) $period->period_end,
            'filed'        => $period->isFiled(),
            'filed_on'     => (string) ($period->filed_on ?? ''),
            'confirmation' => (string) ($period->confirmation ?? ''),
        ];

        if (!self::hasPosted('amount') || trim(self::optionalString('amount')) === '') {
            return $answer;
        }

        $difference = self::requireAmount('amount', $period->currency())->minus($due);
        if ($difference->isZero()) {
            return $answer + ['difference' => '0.00'];
        }

        $less = $difference->isNegative();
        $type = $less ? Account::TYPE_INCOME : Account::TYPE_EXPENSE;
        $pick = (new AccountRepository())->findByName($less ? 'Other Income' : 'Taxes and Licenses', $type);

        $accounts = [];
        foreach ((new AccountRepository())->findByType($type) as $account) {
            $accounts[] = ['id' => (int) $account->id, 'name' => (string) $account->name];
        }

        return $answer + [
            'difference' => $difference->toDecimal(),
            'sentence'   => 'You paid ' . $ledger->format($less ? $difference->negate() : $difference) . ($less ? ' less' : ' more')
                . ' than the ' . $ledger->format($due) . ' due. Count the rest as:',
            'accounts'   => $accounts,
            'preselect'  => $pick instanceof Account && !$pick->isArchived() ? (int) $pick->id : 0,
        ];
    }

    // -- Filing and paying

    /** POST: period_id, filed_on, confirmation, with_payment, and the payment's fields when it is set. */
    public static function markFiled(): array
    {
        $period       = self::requireModel(TaxPeriod::class, 'period_id');
        $filedOn      = trim(self::requireString('filed_on'));
        $confirmation = trim(self::optionalString('confirmation'));
        $payment      = self::optionalBool('with_payment') ? self::paymentFacts($period) : null;

        try {
            $period = (new FilingService())->markFiled($period, $filedOn, $confirmation === '' ? null : $confirmation, $payment, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return self::answer($period, $period->isPaid() && !$period->paid()->isZero() ? 'Marked filed and paid.' : 'Marked filed.');
    }

    /** POST: period_id and the payment's fields, on a filed period. */
    public static function recordPayment(): array
    {
        $period  = self::requireModel(TaxPeriod::class, 'period_id');
        $payment = self::paymentFacts($period);

        try {
            $period = (new FilingService())->recordPayment($period, $payment, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return self::answer($period, 'Payment recorded.');
    }

    public static function undoPayment(): array
    {
        $period = self::requireModel(TaxPeriod::class, 'period_id');

        try {
            $period = (new FilingService())->undoPayment($period, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return self::answer($period, 'Payment undone. The period reads Filed.');
    }

    /** POST: period_id, reason. */
    public static function reopen(): array
    {
        $period = self::requireModel(TaxPeriod::class, 'period_id');
        $reason = trim(self::optionalTextarea('reason'));

        try {
            $period = (new FilingService())->reopen($period, $reason, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return self::answer($period, 'Period reopened.');
    }

    /** POST: ids, filed_on. The selected periods with nothing due, each filed in its agency's order. */
    public static function bulkFile(): array
    {
        $ids     = self::optionalIds();
        $filedOn = trim(self::optionalString('filed_on', current_time('Y-m-d')));

        if ($ids === []) {
            throw new AjaxException('Select the periods to mark filed.', 400);
        }

        $result = (new FilingService())->markManyFiled($ids, $filedOn, get_current_user_id());

        return [
            'message' => $result->sentence(),
            'filed'   => $result->filed,
            'refused' => $result->refused,
        ];
    }

    // -- Not assigned

    /** Posts each invoice whose tax no rate explained again, split by agency, inside the budget. */
    public static function assign(): array
    {
        try {
            $result = (new TaxService())->assign(get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'message'  => $result->sentence(),
            'assigned' => $result->assigned,
            'left'     => $result->left,
            'more'     => $result->more,
        ];
    }

    // -- Helpers

    /**
     * The payment section as the modal posts it: paid_from_account_id
     * is 0 for Not sure yet, and the difference account rides only
     * when the amount differs from the net due.
     */
    private static function paymentFacts(TaxPeriod $period): PaymentFacts
    {
        $paidOn  = trim(self::requireString('paid_on'));
        $amount  = self::requireAmount('amount', $period->currency());
        $from    = self::optionalInt('paid_from_account_id');
        $method  = self::optionalKey('method');
        $note    = trim(self::optionalString('reference'));
        $counted = self::optionalInt('difference_account_id');

        self::requireFutureConfirmed($paidOn, 'payment');

        return new PaymentFacts(
            $amount,
            $paidOn,
            $from > 0 ? $from : null,
            $method === '' ? null : $method,
            $note === '' ? null : $note,
            $counted > 0 ? $counted : null
        );
    }

    /**
     * @return array<string, mixed> the figures as the modal draws them, each amount formatted beside its decimal
     */
    private static function figuresFor(Figures $figures, LedgerQuery $ledger): array
    {
        $parts = [];
        foreach ($figures->parts as $part) {
            $parts[] = [
                'name'      => $part['name'] . ' ' . Percent::label($part['percent']),
                'taxable'   => $ledger->format($part['taxable']),
                'collected' => $ledger->format($part['collected']->minus($part['adjustments'])),
            ];
        }

        return [
            'total_sales' => $ledger->format($figures->totalSales),
            'parts'       => $parts,
            'collected'   => $ledger->format($figures->collected),
            'adjustments' => $ledger->format($figures->adjustments),
            'carried'     => $ledger->format($figures->carried),
            'net_due'     => $ledger->format($figures->netDue()),
            'due'         => $ledger->format($figures->due()),
        ];
    }

    /** @return array<string, mixed> */
    private static function answer(TaxPeriod $period, string $message): array
    {
        return [
            'message'    => $message,
            'id'         => (int) $period->id,
            'state'      => $period->state(),
            'stateLabel' => $period->stateLabel(),
            'url'        => $period->adminEditUrl(),
        ];
    }
}
