<?php
// src/Tax/FilingService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the period, agency, date or figure it is about and is
// thrown to code, caught by the dispatch envelope or logged; none is
// written into HTML.

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Expenses\AccountOptions;
use TSSG\Works\Af\Expenses\ExpenseService;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\DocumentPoster;
use TSSG\Works\Af\Ledger\JournalService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\LedgerPoster;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\BillPayment;
use TSSG\Works\Af\Model\TaxActivityLog;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Repository\BankLineRepository;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Database\Transaction;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;

/**
 * Filing and paying (modules/taxes.md 5), a Works Manager's work.
 * Books records that a return was filed and files nothing. Periods
 * are filed in order, each once it has ended: markFiled() freezes the
 * figures on the row as the journal held them, and a period with
 * nothing due is filed and done. One payment per period, kept on the
 * row and posted as a document through DocumentPoster, the agency's
 * account against the paying account with any difference on the
 * account the person named; Undo payment voids it and the period
 * reads Filed again. reopen() takes back the agency's latest filing,
 * with a reason. Every refusal is a sentence the person reads.
 */
final class FilingService
{
    /** @var array<int, true> periods whose lock this request holds (holdingPeriod()) */
    private static array $heldPeriods = [];

    private TaxPeriodRepository $periods;
    private PeriodFigures $figures;

    public function __construct()
    {
        $this->periods = new TaxPeriodRepository();
        $this->figures = new PeriodFigures();
    }

    // -- Filing

    /** The agency's earliest open period, once ended: freezes the figures, stores filed_on and the confirmation, and records the payment when one is given; nothing due files as paid at 0.00. */
    public function markFiled(TaxPeriod $period, string $filedOn, ?string $confirmation, ?PaymentFacts $payment, int $actorId): TaxPeriod
    {
        return $this->holdingPeriod((int) $period->id, function () use ($period, $filedOn, $confirmation, $payment, $actorId): TaxPeriod {
            $period = TaxPeriod::findAny((int) $period->id) ?? $period;

            return $this->markFiledHeld($period, $filedOn, $confirmation, $payment, $actorId);
        });
    }

    /** markFiled(), under the period's lock, on the row as it stands. */
    private function markFiledHeld(TaxPeriod $period, string $filedOn, ?string $confirmation, ?PaymentFacts $payment, int $actorId): TaxPeriod
    {
        $label        = $period->displayTitle();
        $figures      = $this->prepare($period, $filedOn, $confirmation, $payment);
        $confirmation = self::confirmationOrRefuse($confirmation);
        $due          = $figures->due();

        return Transaction::run(function () use ($period, $filedOn, $confirmation, $payment, $figures, $due, $actorId, $label): TaxPeriod {
            $period->collected   = $figures->collected->toDecimal();
            $period->adjustments = $figures->adjustments->toDecimal();
            $period->carried     = $figures->carried->toDecimal();
            $period->breakdown   = wp_json_encode($figures->breakdown());
            $period->filed_on    = $filedOn;
            $period->filed_at    = current_time('mysql');
            $period->filed_by    = $actorId > 0 ? $actorId : null;
            $period->status      = TaxPeriod::STATUS_FILED;
            if ($confirmation !== null) {
                $period->confirmation = $confirmation;
            }

            // Nothing due is filed and done: paid at 0.00, with no entry.
            if ($due->isZero()) {
                $period->status  = TaxPeriod::STATUS_PAID;
                $period->paid    = '0.00';
                $period->paid_on = $filedOn;
                $period->paid_at = current_time('mysql');
            }

            if (!$period->save()) {
                throw new LedgerException('The filing could not be saved.');
            }

            TaxActivityLog::recordFor(
                $period,
                TaxActivityLog::ACTION_PERIOD_FILED,
                'Filed ' . $label . ', net due ' . $due->toDecimal(),
                [
                    'collected'    => $figures->collected->toDecimal(),
                    'adjustments'  => $figures->adjustments->toDecimal(),
                    'carried'      => $figures->carried->toDecimal(),
                    'net_due'      => $figures->netDue()->toDecimal(),
                    'total_sales'  => $figures->totalSales->toDecimal(),
                    'filed_on'     => $filedOn,
                    'confirmation' => (string) ($confirmation ?? ''),
                ],
                $actorId
            );
            Log::debug('[af] tax period ' . (int) $period->id . ' filed');

            if ($payment !== null && !$due->isZero()) {
                return $this->pay($period, $payment, $due, $actorId);
            }

            return $period;
        });
    }

    /**
     * Everything markFiled() refuses, with nothing written, and the
     * figures the filing would freeze: the period's state and its
     * place in the agency's order, the filed date, the confirmation's
     * length and, with a payment on a period that owes, the payment's
     * own refusals. markFiled() opens on it, and a caller that
     * proposes before it files (the assistant's mark_tax_period_filed)
     * asks it first, so the proposal and the filing cannot disagree.
     */
    public function prepare(TaxPeriod $period, string $filedOn, ?string $confirmation, ?PaymentFacts $payment): Figures
    {
        $today = current_time('Y-m-d');
        $label = $period->displayTitle();

        if (!$period->isOpen()) {
            throw new LedgerException($label . ' is already filed.');
        }
        if (!$period->hasEnded($today)) {
            throw new LedgerException($label . ' runs through ' . FormatUtils::date((string) $period->period_end) . '. File it once it has ended.');
        }

        $earliest = $this->periods->earliestOpen((int) $period->agency_id);
        if ($earliest instanceof TaxPeriod && (int) $earliest->id !== (int) $period->id) {
            throw new LedgerException('Periods are filed in order. File ' . $earliest->label() . ' first.');
        }

        if (!JournalService::isDate($filedOn)) {
            throw new LedgerException('Enter Filed on as a calendar date.');
        }
        if ($filedOn < (string) $period->period_end) {
            throw new LedgerException('Filed on is on or after ' . FormatUtils::date((string) $period->period_end) . ', the day the period ended.');
        }
        if ($filedOn > $today) {
            throw new LedgerException('Filed on is not after today.');
        }

        self::confirmationOrRefuse($confirmation);

        $figures = $this->figures->for($period);
        $due     = $figures->due();

        if ($payment !== null && !$due->isZero()) {
            $this->refusePayment($payment, $due);
        }

        return $figures;
    }

    /** The periods among the given ones that have nothing due, each filed in its agency's order; the rest are left and counted. */
    public function markManyFiled(array $periodIds, string $filedOn, int $actorId): BulkResult
    {
        $result  = new BulkResult();
        $periods = [];

        foreach (array_unique(array_map('intval', $periodIds)) as $id) {
            $period = $id > 0 ? TaxPeriod::find($id) : null;
            if ($period instanceof TaxPeriod) {
                $periods[] = $period;
            }
        }

        usort($periods, static fn(TaxPeriod $a, TaxPeriod $b): int => [(int) $a->agency_id, (string) $a->period_start] <=> [(int) $b->agency_id, (string) $b->period_start]);

        foreach ($periods as $period) {
            try {
                if (!$this->figures->for($period)->due()->isZero()) {
                    throw new LedgerException($period->displayTitle() . ' has tax due. Use Mark filed on its row.');
                }

                // A period filed in bulk is dated the later of the day
                // it ended and the day chosen, so one date serves all.
                $this->markFiled($period, max($filedOn, (string) $period->period_end), null, null, $actorId);
                $result->filed++;
            } catch (LedgerException $e) {
                $result->refused++;
                if ($result->firstRefusal === '') {
                    $result->firstRefusal = $e->getMessage();
                }
            }
        }

        return $result;
    }

    // -- Paying

    public function recordPayment(TaxPeriod $period, PaymentFacts $payment, int $actorId): TaxPeriod
    {
        return $this->holdingPeriod((int) $period->id, function () use ($period, $payment, $actorId): TaxPeriod {
            $period = TaxPeriod::findAny((int) $period->id) ?? $period;

            return $this->recordPaymentHeld($period, $payment, $actorId);
        });
    }

    /** recordPayment(), under the period's lock, on the row as it stands. */
    private function recordPaymentHeld(TaxPeriod $period, PaymentFacts $payment, int $actorId): TaxPeriod
    {
        $label = $period->displayTitle();

        if ($period->isOpen()) {
            throw new LedgerException('Mark ' . $label . ' filed before recording its payment.');
        }
        if ($period->isPaid()) {
            throw new LedgerException($label . ' is already paid. Undo the payment to record another.');
        }

        $due = $period->claimed();
        $this->refusePayment($payment, $due);

        return Transaction::run(fn(): TaxPeriod => $this->pay($period, $payment, $due, $actorId));
    }

    /** Voids the payment's entry and clears the payment columns; the period reads Filed. */
    public function undoPayment(TaxPeriod $period, int $actorId): TaxPeriod
    {
        return $this->holdingPeriod((int) $period->id, function () use ($period, $actorId): TaxPeriod {
            $period = TaxPeriod::findAny((int) $period->id) ?? $period;

            return $this->undoPaymentHeld($period, $actorId);
        });
    }

    /** undoPayment(), under the period's lock, on the row as it stands. */
    private function undoPaymentHeld(TaxPeriod $period, int $actorId): TaxPeriod
    {
        $label = $period->displayTitle();

        if (!$period->isPaid() || $period->paid()->isZero()) {
            throw new LedgerException($label . ' has no payment to undo.');
        }

        $lock = (new PeriodService())->lockDate();
        $date = (string) ($period->paid_on ?? '');
        if ($lock !== null && $date !== '' && $date <= $lock) {
            throw new LedgerException('The payment is dated on or before the lock date, ' . FormatUtils::date($lock) . '. Reverse it with a journal entry, or move the lock date.');
        }

        // A payment a reconciled statement line names stands until the
        // reconciliation is reopened, in the journal's own sentence.
        $entryId   = (int) ($period->payment_entry_id ?? 0);
        $bankLines = new BankLineRepository();
        if ($entryId > 0 && $bankLines->isReconciledEntry($entryId)) {
            throw new LedgerException($bankLines->reconciledSentence((int) ($bankLines->reconciliationIdForEntry($entryId) ?? 0)));
        }

        $amount = $period->paid();

        return Transaction::run(function () use ($period, $amount, $actorId, $label): TaxPeriod {
            foreach (TaxPeriod::PAYMENT_COLUMNS as $column) {
                $period->{$column} = null;
            }
            $period->status = TaxPeriod::STATUS_FILED;

            if (!$period->save()) {
                throw new LedgerException('The payment could not be undone.');
            }

            $poster = DocumentPoster::immediate();
            if ($poster->void($period) === LedgerPoster::FAILED) {
                throw new LedgerException($poster->lastFailure());
            }

            TaxActivityLog::recordFor(
                $period,
                TaxActivityLog::ACTION_PAYMENT_UNDONE,
                'Undid the payment of ' . $amount->toDecimal() . ' on ' . $label,
                ['amount' => $amount->toDecimal()],
                $actorId
            );

            return $period;
        });
    }

    /**
     * A filed period with no payment on it, the agency's latest filed
     * one: the frozen figures cleared, a reason required. A period
     * filed with nothing due reopens the same way, since it carries no
     * payment either.
     */
    public function reopen(TaxPeriod $period, string $reason, int $actorId): TaxPeriod
    {
        return $this->holdingPeriod((int) $period->id, function () use ($period, $reason, $actorId): TaxPeriod {
            $period = TaxPeriod::findAny((int) $period->id) ?? $period;

            return $this->reopenHeld($period, $reason, $actorId);
        });
    }

    /** reopen(), under the period's lock, on the row as it stands. */
    private function reopenHeld(TaxPeriod $period, string $reason, int $actorId): TaxPeriod
    {
        $label  = $period->displayTitle();
        $reason = trim($reason);

        if ($period->isOpen()) {
            throw new LedgerException($label . ' is not filed.');
        }
        if ($period->isPaid() && !$period->paid()->isZero()) {
            throw new LedgerException($label . ' is paid. Undo the payment first.');
        }
        if ($reason === '') {
            throw new LedgerException('Say why the period is reopened.');
        }

        $latest = $this->periods->latestFiled((int) $period->agency_id);
        if ($latest instanceof TaxPeriod && (int) $latest->id !== (int) $period->id) {
            throw new LedgerException('Periods reopen from the latest filed one back. Reopen ' . $latest->label() . ' first.');
        }

        foreach (array_merge(TaxPeriod::FIGURE_COLUMNS, TaxPeriod::PAYMENT_COLUMNS, ['filed_on', 'filed_at', 'filed_by']) as $column) {
            $period->{$column} = null;
        }
        $period->status = TaxPeriod::STATUS_OPEN;

        if (!$period->save()) {
            throw new LedgerException('The period could not be reopened.');
        }

        TaxActivityLog::recordFor(
            $period,
            TaxActivityLog::ACTION_PERIOD_REOPENED,
            'Reopened ' . $label . ': ' . mb_substr($reason, 0, 200),
            ['reason' => $reason],
            $actorId
        );

        return $period;
    }

    // -- The reminder's gate (modules/taxes.md 8)

    /**
     * Whether af-tax-due still goes out: the period stands and is not
     * paid. The reconciler drops the queued row when a save changes
     * that; this catches a payment that lands between its read and
     * the send.
     */
    public static function stillUnpaid(object $recipient, array $context): bool
    {
        $period = TaxPeriod::find((int) ($context['tax_period_id'] ?? 0));

        return $period instanceof TaxPeriod && !$period->isPaid();
    }

    // -- The payment

    /**
     * The payment's columns and its entry, inside the caller's
     * transaction: a post the ledger refuses takes the columns back
     * with it.
     */
    private function pay(TaxPeriod $period, PaymentFacts $payment, Money $due, int $actorId): TaxPeriod
    {
        $difference = $payment->amount->minus($due);

        $period->paid                  = $payment->amount->toDecimal();
        $period->paid_on               = $payment->paidOn;
        $period->paid_at               = current_time('mysql');
        $period->paid_from_account_id  = $payment->paidFromAccountId;
        $period->method                = $payment->method;
        $period->reference             = $payment->reference === null ? null : mb_substr(trim($payment->reference), 0, 100);
        $period->difference            = $difference->isZero() ? null : $difference->toDecimal();
        $period->difference_account_id = $difference->isZero() ? null : $payment->differenceAccountId;
        $period->status                = TaxPeriod::STATUS_PAID;

        if (!$period->save()) {
            throw new LedgerException('The payment could not be saved.');
        }

        $poster = DocumentPoster::immediate();
        if ($poster->post($period) !== LedgerPoster::POSTED) {
            throw new LedgerException($poster->lastFailure() !== '' ? $poster->lastFailure() : 'The payment could not be posted. Finish Books setup first.');
        }

        $entry = $poster->lastEntry();
        if ($entry !== null) {
            $period->payment_entry_id = (int) $entry->id;
            $period->save();
        }

        $userId = get_current_user_id();
        if ($payment->paidFromAccountId !== null && $userId > 0) {
            UserSettings::set(ExpenseService::LAST_PAID_FROM, $payment->paidFromAccountId, $userId);
        }

        TaxActivityLog::recordFor(
            $period,
            TaxActivityLog::ACTION_PERIOD_PAID,
            'Paid ' . $payment->amount->toDecimal() . ' on ' . $period->displayTitle(),
            [
                'amount'                => $payment->amount->toDecimal(),
                'paid_on'               => $payment->paidOn,
                'paid_from_account_id'  => $payment->paidFromAccountId,
                'difference'            => $difference->toDecimal(),
                'difference_account_id' => $difference->isZero() ? null : $payment->differenceAccountId,
            ],
            $actorId
        );

        return $period;
    }

    /**
     * Why a payment may not be recorded: an amount that is not above
     * zero, a date the ledger refuses (before the books, on or before
     * the lock date, past the next fiscal year), a paying account
     * that is not one money is paid from, a method the list does not
     * hold, or a difference with no account, or the wrong kind of
     * account, to count it as.
     */
    private function refusePayment(PaymentFacts $payment, Money $due): void
    {
        if ($payment->amount->isZero() || $payment->amount->isNegative()) {
            throw new LedgerException('Enter the amount paid, above zero.');
        }

        $refusal = (new PeriodService())->documentDateRefusal($payment->paidOn);
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }

        if ($payment->paidFromAccountId !== null && !isset(self::payingAccounts()[$payment->paidFromAccountId])) {
            throw new LedgerException('Choose the account the payment left, or Not sure yet.');
        }

        if ($payment->method !== null && !isset(BillPayment::METHOD_LABELS[$payment->method])) {
            throw new LedgerException('A payment is by check, ACH, card, cash or other.');
        }

        $difference = $payment->amount->minus($due);
        if ($difference->isZero()) {
            return;
        }

        $ledger  = new LedgerQuery();
        $account = $payment->differenceAccountId === null ? null : Account::find($payment->differenceAccountId);
        $wanted  = $difference->isNegative() ? Account::TYPE_INCOME : Account::TYPE_EXPENSE;

        if (!$account instanceof Account || $account->isArchived() || $account->isDraft() || (string) $account->type !== $wanted) {
            throw new LedgerException(
                $difference->isNegative()
                    ? 'You paid ' . $ledger->format($difference->negate()) . ' less than the ' . $ledger->format($due) . ' due. Choose the income account the rest is counted as.'
                    : 'You paid ' . $ledger->format($difference) . ' more than the ' . $ledger->format($due) . ' due. Choose the expense account the rest is counted as.'
            );
        }
    }

    /**
     * The accounts a tax payment may leave: the bank, card and cash
     * accounts and Owner's Investment for My own money.
     *
     * @return array<int, string> account id => name
     */
    public static function payingAccounts(): array
    {
        $accounts = AccountOptions::payingAccounts();

        try {
            $owner = (new ChartService())->systemAccount(SystemAccounts::OWNER_INVESTMENT);
            $accounts[(int) $owner->id] = 'My own money';
        } catch (LedgerException) {
            // No chart yet: nothing pays, and the payment is refused by its own checks.
        }

        return $accounts;
    }

    private static function confirmationOrRefuse(?string $confirmation): ?string
    {
        $confirmation = trim((string) ($confirmation ?? ''));
        if ($confirmation === '') {
            return null;
        }
        if (mb_strlen($confirmation) > 100) {
            throw new LedgerException('A confirmation number is at most 100 characters.');
        }

        return $confirmation;
    }

    /**
     * Runs $work under the period's lock, taken once a request: Mark
     * filed, a payment, its undo and Reopen are decided one after the
     * other on the row as the one before left it. Until pass 5 of the
     * security review a Reopen that loaded the row before a payment
     * committed wrote the period open with the payment still on it (R2,
     * a second door to P5-21).
     */
    private function holdingPeriod(int $periodId, callable $work): TaxPeriod
    {
        if (isset(self::$heldPeriods[$periodId])) {
            return $work();
        }

        $lock = 'af_tax_period_' . $periodId;
        if (!Lock::acquire($lock, 60, 15)) {
            throw new LedgerException('This period is being changed in another window. Try again in a moment.');
        }

        self::$heldPeriods[$periodId] = true;
        try {
            return $work();
        } finally {
            unset(self::$heldPeriods[$periodId]);
            Lock::release($lock);
        }
    }
}
