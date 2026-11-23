<?php
// src/Service/CreditOnAccountService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the invoices and the credit it is about and is thrown to
// code, caught by the dispatch envelope or turned into a field message;
// none is written into HTML.

use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Utils\FormatUtils;

/**
 * Credit on account (INVOICES.md, Credit on Account): money a client
 * has paid toward an invoice beyond what it asks for, held on that
 * invoice until it is drawn onto another one or refunded.
 *
 * onAccount() is the one figure: what the client funded (cash less
 * its own reversal refunds, the money received on live deposits, the
 * credits applied that were their money) less the total, less the
 * overpayment credits already drawn from it. A reduction credit plays
 * no part: it revises what the invoice asks for by exactly the credit
 * it became, and a write-off refund lowers what it asks for by the
 * money it returned, so the figure is never more than the money the
 * invoice still holds (beyond()). draw() turns some of it into an overpayment
 * credit note applied to another invoice. unbacked() is drawn credit
 * whose money left anyway, owed back on the invoice's balance.
 * release() keeps drawn credit backed when money is about to leave
 * the invoice: available drawn credits are voided to cover the
 * shortfall, and one that is in use refuses the action. Credit notes
 * are a paid feature, so drawing and voiding check CreditNoteService
 * first; the figure and the guard's check work in every build.
 *
 * A goodwill credit is no part of any of it (CREDIT_NOTES.md, Two
 * kinds of credit). It was the business's to give, so it funds
 * nothing: the client's own money is counted toward the total first,
 * and goodwill a lower total no longer needs is neither credit on
 * account nor the backing of a drawn credit, both of which can be
 * refunded. goodwillBeyond() is that surplus, which
 * CreditNoteService::releaseGoodwill() puts back on the account as
 * goodwill.
 */
final class CreditOnAccountService
{
    // -- The figure

    /**
     * Everything received toward the invoice, a goodwill credit
     * included; funded() is the part of it that was the client's. A
     * refund row that cashed out a credit is left out: the credit it
     * consumed already counts. So is a write-off refund, which gave
     * back part of the sale: it lowers the money and what the invoice
     * asks for alike. An unpaid deposit counts for nothing; the
     * deposit invoice is what the client owes.
     */
    public static function received(Invoice $invoice): float
    {
        $id   = (int) ($invoice->id ?? 0);
        $repo = new PaymentRepository();

        if ($id <= 0) {
            return 0.0;
        }

        $received = $repo->sumPayments($id) - $repo->sumOwnReversals($id)
                  + (float) ($invoice->credits_applied ?? 0);

        foreach (Invoice::findDepositsForParent($id) as $deposit) {
            if (in_array($deposit->status, Invoice::DEAD_STATUSES, true)) {
                continue;
            }

            $received += self::depositMoney($deposit);
        }

        return round($received, 2);
    }

    /**
     * The money a deposit holds for its invoice: paid, plus credits
     * applied to it, less its own refunds of either kind. No sale was
     * booked on a deposit, so a write-off on one only takes money away.
     */
    public static function depositMoney(Invoice $deposit): float
    {
        $repo = new PaymentRepository();
        $id   = (int) $deposit->id;

        return round(
            $repo->sumPayments($id) + (float) ($deposit->credits_applied ?? 0) - $repo->sumOwnRefunds($id),
            2
        );
    }

    /** The overpayment credits drawn from the invoice that still stand. */
    public static function drawnCredits(Invoice $invoice): array
    {
        if (empty($invoice->id)) {
            return [];
        }

        return array_values(array_filter(
            CreditNote::findBySourceInvoice((int) $invoice->id),
            static fn(CreditNote $credit): bool => $credit->source_kind === CreditNote::SOURCE_OVERPAYMENT
                && !$credit->isVoided()
        ));
    }

    public static function drawn(Invoice $invoice): float
    {
        $sum = 0.0;
        foreach (self::drawnCredits($invoice) as $credit) {
            $sum += (float) $credit->amount;
        }

        return round($sum, 2);
    }

    /**
     * What the client put toward the invoice: everything received
     * less the goodwill credit applied to it and to its live
     * deposits, which was never theirs.
     */
    public static function funded(Invoice $invoice): float
    {
        return round(self::received($invoice) - self::goodwillOn($invoice), 2);
    }

    /**
     * How much of the goodwill credit applied to an invoice an
     * obligation no longer needs, once the client's own money has
     * been counted toward it first.
     */
    public static function goodwillBeyond(Invoice $invoice, float $obligation): float
    {
        $goodwill = CreditNote::sumGoodwillApplied((int) ($invoice->id ?? 0));
        if ($goodwill < 0.005) {
            return 0.0;
        }

        return round(max($goodwill - max($obligation - self::funded($invoice), 0), 0), 2);
    }

    /** The goodwill credit applied to an invoice beyond what it asks for now. */
    public static function goodwillSurplus(Invoice $invoice): float
    {
        return self::goodwillBeyond($invoice, self::asked($invoice));
    }

    public static function onAccount(Invoice $invoice): float
    {
        $extra = self::beyond($invoice, self::asked($invoice)) - self::drawn($invoice);

        return round(max($extra, 0), 2);
    }

    /**
     * The client's money on the invoice beyond an obligation; negative
     * when it falls short. Every figure here that sets the money
     * against what is asked reads it: credit on account, the backing
     * of a drawn credit, and what a reduction may credit
     * (InvoiceCreationService).
     *
     * received() leaves a write-off refund in, because it lowered the
     * money and what the invoice asks for alike. That is only true
     * while the invoice still asks for at least what was written off.
     * Once its lines are cut below that, the written-off money would
     * be counted as money still here, so an obligation is never read
     * as less than the write-offs: the answer is at most the money
     * the invoice really holds. Without it an invoice paid 100 with 80
     * refunded, then cut to 60, showed 40 on account against 20 held,
     * and 20 of credit stood after the last of the money had gone.
     */
    public static function beyond(Invoice $invoice, float $obligation): float
    {
        return round(self::funded($invoice) - max($obligation, self::writtenOff($invoice)), 2);
    }

    /** The invoice's own money a write-off refund already gave back. */
    private static function writtenOff(Invoice $invoice): float
    {
        $id = (int) ($invoice->id ?? 0);
        if ($id <= 0) {
            return 0.0;
        }

        $repo = new PaymentRepository();

        return round(max($repo->sumOwnRefunds($id) - $repo->sumOwnReversals($id), 0), 2);
    }

    /** The goodwill credit applied to the invoice and to its live deposits. */
    private static function goodwillOn(Invoice $invoice): float
    {
        $id = (int) ($invoice->id ?? 0);
        if ($id <= 0) {
            return 0.0;
        }

        $sum = CreditNote::sumGoodwillApplied($id);

        foreach (Invoice::findDepositsForParent($id) as $deposit) {
            if (!in_array($deposit->status, Invoice::DEAD_STATUSES, true)) {
                $sum += CreditNote::sumGoodwillApplied((int) $deposit->id);
            }
        }

        return round($sum, 2);
    }

    /**
     * What the invoice asks for here: its total less the balance a
     * later invoice carries, which is asked for there
     * (InvoiceCarryForward). Money a client sends to a carried invoice
     * all the same is beyond it, and held as credit on account.
     */
    private static function asked(Invoice $invoice): float
    {
        return round((float) ($invoice->total ?? 0) - (float) ($invoice->carried_forward ?? 0), 2);
    }

    // -- Using it

    /**
     * The client's sent invoices holding credit on account, for the
     * Apply Credit list on $targetId's page. Only a paid invoice can
     * hold any: one that still owes has nothing beyond its total.
     *
     * @return list<array{id: int, reference: string, amount: float, amountFormatted: string}>
     */
    public static function sourcesFor(int $clientId, int $targetId, string $currency): array
    {
        $rows = [];

        foreach ((new InvoiceRepository())->findPaidForClient($clientId) as $invoice) {
            if ((int) $invoice->id === $targetId || $invoice->isDeposit() || $invoice->effectiveCurrency() !== $currency) {
                continue;
            }

            $amount = self::onAccount($invoice);
            if ($amount < 0.005) {
                continue;
            }

            $rows[] = [
                'id'              => (int) $invoice->id,
                'reference'       => (string) $invoice->reference_number,
                'amount'          => $amount,
                'amountFormatted' => FormatUtils::currency($amount, $currency),
            ];
        }

        return $rows;
    }

    /**
     * Draw $source's credit on account onto $target: an overpayment
     * credit note sourced from $source, for the smaller of the credit
     * on account and what $target still owes, applied at once and
     * announced to nobody (the owner made the move). Returns the credit.
     *
     * @throws \InvalidArgumentException the refusal the person reads
     */
    public static function draw(Invoice $source, Invoice $target): CreditNote
    {
        if (!class_exists(CreditNoteService::class)) {
            throw new \InvalidArgumentException('Credit notes are not part of this edition.');
        }

        $sourceRef = (string) ($source->reference_number ?? $source->id);
        $targetRef = (string) ($target->reference_number ?? $target->id);
        $currency  = $target->effectiveCurrency();

        if ((int) $source->id === (int) $target->id) {
            throw new \InvalidArgumentException("An invoice's credit on account goes to another invoice.");
        }
        if ((int) $source->client_id !== (int) $target->client_id) {
            throw new \InvalidArgumentException($sourceRef . ' belongs to another client.');
        }
        if ($source->effectiveCurrency() !== $currency) {
            throw new \InvalidArgumentException($sourceRef . ' is in ' . $source->effectiveCurrency() . ' and this invoice is in ' . $currency . '.');
        }
        if ($source->isDeleted() || $source->status !== Invoice::STATUS_PAID) {
            throw new \InvalidArgumentException($sourceRef . ' holds no credit on account to use.');
        }

        $available = self::onAccount($source);
        if ($available < 0.005) {
            throw new \InvalidArgumentException($sourceRef . ' has no credit on account left.');
        }

        if ($target->isDeleted() || in_array($target->status, Invoice::DEAD_STATUSES, true)) {
            throw new \InvalidArgumentException($targetRef . ' is ' . strtolower($target->statusLabel()) . ' and takes no credit.');
        }

        $owed = round((float) ($target->balance_due ?? 0), 2);
        if ($owed < 0.005) {
            throw new \InvalidArgumentException($targetRef . ' owes nothing.');
        }

        $amount = round(min($available, $owed), 2);

        $credit = CreditNoteService::issue(
            (int) $source->client_id,
            $amount,
            (int) $source->id,
            'Credit on account from ' . $sourceRef,
            notifyClient: false,
            sourceKind: CreditNote::SOURCE_OVERPAYMENT,
            notify: false
        );

        if (!$credit instanceof CreditNote) {
            throw new \InvalidArgumentException('The credit could not be written.');
        }

        CreditNoteService::apply($credit, $target);

        ActivityLog::recordAdmin(
            $source,
            InvoiceActivityLog::ACTION_CREDIT_DRAWN,
            'Credit on account: ' . FormatUtils::currency($amount, $currency) . ' used on ' . $targetRef . ' as ' . $credit->reference_number
        );

        return $credit;
    }

    // -- Keeping it backed

    /**
     * Drawn credit the money above the total no longer covers, once
     * that money left anyway (a refund Stripe already made) or the
     * total rose. The client used it on another invoice, so it is owed
     * here; every balance adds it (INVOICES.md, Left short).
     */
    public static function unbacked(Invoice $invoice): float
    {
        $drawn = self::drawn($invoice);
        if ($drawn < 0.005) {
            return 0.0;
        }

        $backing = self::beyond($invoice, self::asked($invoice));

        return round(max($drawn - max($backing, 0.0), 0.0), 2);
    }

    /**
     * Why taking $amount of the money $invoice holds would leave a
     * drawn credit unbacked, or null when it would not. Only the part
     * this removal adds counts, so a credit some earlier change already
     * left short (and put back on the balance) does not block an
     * unrelated one. A null $amount means the invoice itself goes, by
     * a merge or the trash, and takes that balance with it, so every
     * drawn credit counts. Available drawn credits can cover the need
     * (release() voids them); one that is applied or refunded cannot.
     */
    public static function refusal(Invoice $invoice, ?float $amount): ?string
    {
        $need = self::need($invoice, $amount);
        if ($need < 0.005) {
            return null;
        }

        $available = 0.0;
        $inUse     = null;
        foreach (array_reverse(self::drawnCredits($invoice)) as $credit) {
            if ($credit->isAvailable()) {
                $available += (float) $credit->amount;
            } else {
                $inUse ??= $credit;
            }
        }

        if ($available + 0.004 >= $need || $inUse === null) {
            return null;
        }

        $ref    = (string) ($invoice->reference_number ?? $invoice->id);
        $credit = (string) $inUse->reference_number;

        if ($inUse->isRefunded()) {
            return $ref . "'s credit on account was refunded to the client as " . $credit . ", so the money behind it can't move.";
        }

        $applied = $inUse->appliedInvoiceRef();

        return $ref . "'s credit on account went to " . $applied . ' as ' . $credit . '. Remove ' . $credit . ' from ' . $applied . ' first.';
    }

    /**
     * Money is about to leave $invoice: void its available drawn
     * credits, newest first, until the ones left are backed, or refuse.
     * Callers run it before the money moves.
     *
     * @throws \InvalidArgumentException the refusal the person reads
     */
    public static function release(Invoice $invoice, ?float $amount): void
    {
        $refusal = self::refusal($invoice, $amount);
        if ($refusal !== null) {
            throw new \InvalidArgumentException($refusal);
        }

        $need = self::need($invoice, $amount);
        if ($need < 0.005 || !class_exists(CreditNoteService::class)) {
            return;
        }

        $ref    = (string) ($invoice->reference_number ?? $invoice->id);
        $voided = 0.0;

        foreach (array_reverse(self::drawnCredits($invoice)) as $credit) {
            if ($voided + 0.004 >= $need) {
                break;
            }
            if (!$credit->isAvailable()) {
                continue;
            }

            if (CreditNoteService::void($credit, 'its credit on account left ' . $ref)) {
                $voided += (float) $credit->amount;
            }
        }
    }

    /**
     * How much drawn credit $amount leaving would newly leave unbacked:
     * drawn credit beyond what the money above the total covers, after
     * the removal less before it. All of it when the invoice itself
     * goes ($amount null).
     */
    private static function need(Invoice $invoice, ?float $amount): float
    {
        $drawn = self::drawn($invoice);
        if ($amount === null || $drawn < 0.005) {
            return $drawn;
        }
        if ($amount <= 0) {
            return 0.0;
        }

        $backing = self::beyond($invoice, self::asked($invoice));
        $after   = max(0.0, $drawn - max($backing - $amount, 0.0));

        return round(max($after - self::unbacked($invoice), 0.0), 2);
    }
}
