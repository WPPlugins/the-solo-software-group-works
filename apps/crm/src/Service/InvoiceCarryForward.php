<?php
// src/Service/InvoiceCarryForward.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Model\InvoiceLineItem;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Utils\CalculationUtils;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Log;

/**
 * Carry forward (BILLING_WORKFLOW.md, Carry-forward): the unpaid
 * balance of a recurring chain's last invoice moves onto the next one
 * as a Previous Balance line, and the earlier invoice is settled as
 * carried, so one debt is asked for in one place (the owner's
 * decision of 10 November 2026).
 *
 * The line is the record: line_kind carry_forward, with the invoice
 * it carries in carried_from_id. The earlier invoice's
 * carried_forward and carried_into_id are settled from it by
 * settle(), the way a parent's deposit_applied is settled from its
 * deposits (InvoiceCreationService::syncParentDepositAllocation()):
 * idempotent, and run after every write that can move it, which the
 * Invoice model and the line's own delete see to.
 *
 * A carry is in effect once the invoice holding the line is issued,
 * and while that invoice is live. An unsent invoice asks the client
 * for nothing, so until it goes out its line only follows what the
 * earlier invoice owes. In effect, the earlier invoice owes that much
 * less; when that settles it, it reads Carried and takes no payment,
 * reminder or late fee (Invoice::settledByCarry()), though its stored
 * status stays what it was, so a recurring source goes on generating
 * and its lines stay the template. The line never asks for more than
 * the earlier invoice owes: while the carrying invoice is open it
 * follows a balance that drops, and it never rises. The balance comes
 * back when the carrying invoice is cancelled, superseded with no
 * invoice taking the line over, trashed, or loses the line.
 */
final class InvoiceCarryForward
{
    public const LINE_TITLE = 'Previous Balance';

    /** How many links of a chain of carried balances are followed. */
    private const CHAIN_LIMIT = 60;

    /** True while a settle runs: the saves it makes do not start another. */
    private static bool $settling = false;

    // -- The generator's line

    /**
     * Add the Previous Balance line to a recurring child just
     * generated, when the chain's last issued invoice still owes. The
     * child is unsent, so nothing is settled yet: the line follows the
     * earlier invoice until the child goes out. It starts not taxable,
     * since the invoice it comes from charged tax on what it carries
     * (CRM_V2.md, section 11).
     */
    public static function addLine(Invoice $chainSource, Invoice $child): ?InvoiceLineItem
    {
        $earlier = self::earlierInvoice($chainSource, $child);
        $amount  = $earlier === null ? 0.0 : self::owedBeforeCarry($earlier);

        // An invoice another one already carries owes nothing here.
        if ($earlier === null || self::isCarried($earlier) || $amount <= 0.004) {
            return null;
        }

        $line                   = new InvoiceLineItem();
        $line->invoice_id       = $child->id;
        $line->title            = self::LINE_TITLE;
        $line->description      = 'Unpaid balance from ' . self::ref($earlier);
        $line->amount           = $amount;
        $line->line_kind        = InvoiceLineItem::KIND_CARRY_FORWARD;
        $line->is_carry_forward = 1;
        $line->carried_from_id  = (int) $earlier->id;
        $line->taxable          = 0;
        $line->sort_order       = 999;

        if (!$line->save()) {
            return null;
        }

        self::keepDiscountOffTheLine($child, $amount);

        return $line;
    }

    /**
     * A percentage discount copied from the recurring source is the
     * cycle's own. Taken on a subtotal that now holds the Previous
     * Balance line it would also lower the balance carried, cycle
     * after cycle, so it is restated as the amount it comes to on the
     * child's own lines. The generator's recompute writes it; an
     * amount discount already stands apart from the line.
     */
    private static function keepDiscountOffTheLine(Invoice $child, float $carried): void
    {
        $percent = (float) ($child->discount_amount ?? 0);
        if (empty($child->discount_is_percent) || $percent <= 0) {
            return;
        }

        $own = (new InvoiceLineItemRepository())->sumForInvoice((int) $child->id) - $carried;

        $child->discount_amount     = round(max($own, 0) * ($percent / 100), 2);
        $child->discount_is_percent = 0;
    }

    /**
     * The discount of an invoice that carries a balance is on its own
     * lines, at every recompute: a percentage is restated as the amount
     * it comes to on them, and an amount is at most what they come to.
     * The generator restated a percentage once, when it added the line
     * (keepDiscountOffTheLine()); one set afterwards, by hand, by a
     * promo code or by the assistant, was taken on the balance carried
     * too and all of it came off the other lines' tax base, so part of
     * the earlier invoice was never asked for again and its tax not
     * collected (security pass 5, R6 M6 and R4 P14).
     *
     * @param array<int|string, array{amount: float, discountable?: bool}> $lines DocumentTax::lines()
     */
    public static function keepDiscountOnOwnLines(Invoice $invoice, array $lines): void
    {
        $own     = 0.0;
        $carries = false;
        foreach ($lines as $line) {
            if (($line['discountable'] ?? true) === false) {
                $carries = true;
                continue;
            }
            $own += (float) ($line['amount'] ?? 0);
        }

        $amount = (float) ($invoice->discount_amount ?? 0);
        if (!$carries || $amount <= 0) {
            return;
        }

        $own = round(max($own, 0), 2);
        if (!empty($invoice->discount_is_percent)) {
            $invoice->discount_amount     = round($own * ($amount / 100), 2);
            $invoice->discount_is_percent = 0;
        } elseif ($amount > $own) {
            $invoice->discount_amount = $own;
        }
    }

    /**
     * The chain's last issued invoice before $child, when it is still
     * open: the newest child first, then the source. An unsent, a
     * cancelled or a superseded one billed nothing that stands, so the
     * walk passes it; the first invoice that did go out decides, and a
     * settled one means nothing is carried.
     */
    private static function earlierInvoice(Invoice $chainSource, Invoice $child): ?Invoice
    {
        $chain = (new InvoiceRepository())->findGeneratedFromSource((int) $chainSource->id);

        // created_at is to the second, and two cycles can share one.
        usort($chain, static fn(Invoice $a, Invoice $b): int => [(string) $b->created_at, (int) $b->id] <=> [(string) $a->created_at, (int) $a->id]);
        $chain[] = $chainSource;

        foreach ($chain as $invoice) {
            if ((int) $invoice->id === (int) $child->id || $invoice->isDraft() || $invoice->isDeleted()) {
                continue;
            }
            if (in_array($invoice->status, [Invoice::STATUS_UNSENT, Invoice::STATUS_CANCELLED, Invoice::STATUS_SUPERSEDED], true)) {
                continue;
            }

            return in_array($invoice->status, Invoice::overdueStatuses(), true) ? $invoice : null;
        }

        return null;
    }

    // -- Settling

    /** After any write to an invoice: settle every invoice whose carried state it can move. */
    public static function around(Invoice $invoice): void
    {
        if (self::$settling || empty($invoice->id)) {
            return;
        }

        self::settleAll(self::concerned($invoice), $invoice);
    }

    /**
     * The invoices a write to $invoice can move: the ones its own
     * Previous Balance lines carry or that say it carries them, and
     * itself when a line carries it or it still says one does. Read
     * before a delete, while the lines are there.
     *
     * @return list<int>
     */
    public static function concerned(Invoice $invoice): array
    {
        $id = (int) ($invoice->id ?? 0);
        if ($id <= 0) {
            return [];
        }

        $ids = [];
        foreach ((new InvoiceLineItemRepository())->findCarryLinesAround($id) as $line) {
            $ids[(int) ($line->carried_from_id ?? 0)] = true;
        }
        // And by the mark alone, which outlives a line removed below
        // the model (a delete for good cascades to the lines).
        foreach ((new InvoiceRepository())->idsCarriedInto($id) as $earlierId) {
            $ids[$earlierId] = true;
        }
        if (self::isMarked($invoice)) {
            $ids[$id] = true;
        }
        unset($ids[0]);

        return array_keys($ids);
    }

    /**
     * @param list<int>    $earlierIds
     * @param Invoice|null $held the invoice the caller holds, so its object takes the changes
     */
    public static function settleAll(array $earlierIds, ?Invoice $held = null): void
    {
        foreach ($earlierIds as $earlierId) {
            self::settle((int) $earlierId, $held);
        }
    }

    /**
     * Bring one earlier invoice and the lines that carry it into
     * agreement. A caller that holds one of the invoices passes it, so
     * the changes land on the object it goes on to save.
     */
    public static function settle(int $earlierId, ?Invoice $held = null): void
    {
        if (self::$settling || $earlierId <= 0) {
            return;
        }

        self::$settling = true;
        try {
            self::settleNow($earlierId, $held, false);
        } finally {
            self::$settling = false;
        }
    }

    /**
     * Hold the settle across a set of writes that hands a carried
     * balance from one invoice to another (a merge: the new invoice
     * takes the lines before the originals are superseded), so the
     * balance is settled once, from where the writes leave it, and
     * not from each step on the way. Returns what release() needs.
     *
     * @param  Invoice[] $invoices the invoices the writes start from
     * @return array{ids: list<int>, own: bool}
     */
    public static function hold(array $invoices): array
    {
        $ids = [];
        foreach ($invoices as $invoice) {
            foreach (self::concerned($invoice) as $earlierId) {
                $ids[$earlierId] = true;
            }
        }

        $own            = !self::$settling;
        self::$settling = true;

        return ['ids' => array_keys($ids), 'own' => $own];
    }

    /** @param array{ids: list<int>, own: bool} $held what hold() answered */
    public static function release(array $held): void
    {
        if (!$held['own']) {
            return;
        }

        self::$settling = false;
        self::settleAll($held['ids']);
    }

    /**
     * Before an invoice is deleted for good: the unsent invoices that
     * were going to carry its balance drop the line, since the row
     * they name is about to go.
     */
    public static function beforeForceDelete(Invoice $invoice): void
    {
        if (self::$settling || empty($invoice->id)) {
            return;
        }

        self::$settling = true;
        try {
            self::settleNow((int) $invoice->id, $invoice, true);
        } finally {
            self::$settling = false;
        }
    }

    private static function settleNow(int $earlierId, ?Invoice $held, bool $going): void
    {
        $lines   = (new InvoiceLineItemRepository())->findCarrying($earlierId);
        $earlier = self::load($earlierId, $held);

        if ($lines === [] && ($earlier === null || !self::isMarked($earlier))) {
            return;
        }

        // A refunded invoice owes nothing more, so nothing new follows
        // it, and a carry already in effect stays where it is.
        $standing = !$going && $earlier !== null && self::stands($earlier) && $earlier->status !== Invoice::STATUS_UNSENT;
        $owed     = $standing && $earlier->status !== Invoice::STATUS_REFUNDED ? self::owedBeforeCarry($earlier) : 0.0;
        $into     = $earlier === null ? 0 : (int) ($earlier->carried_into_id ?? 0);
        $gone     = $standing ? '' : 'the invoice it carried is gone';

        // The lines by what their invoice is: issued and live, which
        // can hold the carry, or unsent, which only follows.
        $issued  = [];
        $pending = [];
        foreach ($lines as $line) {
            $carrier = self::load((int) $line->invoice_id, $held);
            if ($carrier === null || !self::stands($carrier)) {
                continue;
            }
            if ($carrier->status === Invoice::STATUS_UNSENT) {
                $pending[] = [$line, $carrier];
            } else {
                $issued[] = [$line, $carrier];
            }
        }

        // One invoice holds the carry: the one that holds it already,
        // else the newest. The lines came newest first.
        $chosen = null;
        foreach ($issued as $pair) {
            if ((int) $pair[1]->id === $into) {
                $chosen = $pair;
                break;
            }
        }
        $chosen ??= $issued[0] ?? null;

        $amount = 0.0;
        if ($chosen !== null && $standing) {
            [$line, $carrier] = $chosen;
            $amount           = round((float) ($line->amount ?? 0), 2);

            // The line never asks for more than the earlier invoice
            // owes. While the carrying invoice is open it follows the
            // balance down (money that reached the earlier invoice
            // after all, a line taken off it). A settled one collected
            // what it stated, so its line stands, and what the earlier
            // invoice holds beyond its total is credit on account.
            if ($amount > $owed + 0.004 && !$carrier->isTerminal()) {
                $amount = $owed;
                if ($amount > 0.004) {
                    self::setLine($line, $carrier, $amount, self::ref($earlier) . ' owes less now');
                }
            }
            if ($amount <= 0.004) {
                self::dropLine($line, $carrier, self::ref($earlier) . ' owes nothing now');
                $chosen = null;
                $amount = 0.0;
            }
        } elseif (!$standing) {
            // An issued invoice keeps a line whose invoice is gone or
            // void: its total was sent, and a person decides.
            $chosen = null;
        }

        foreach ($issued as $pair) {
            if ($chosen !== null && $pair[0]->id !== $chosen[0]->id && !$pair[1]->isTerminal()) {
                self::dropLine($pair[0], $pair[1], self::ref($earlier) . ' is carried by ' . self::ref($chosen[1]));
            }
        }

        // An unsent invoice's line follows the earlier invoice: what
        // it owes now, or nothing once another invoice carries it.
        $follow = $chosen !== null || !$standing ? 0.0 : $owed;
        foreach ($pending as [$line, $carrier]) {
            if ($follow <= 0.004) {
                self::dropLine($line, $carrier, $gone !== '' ? $gone : self::ref($earlier) . ' owes nothing now');
            } elseif (abs((float) ($line->amount ?? 0) - $follow) > 0.004) {
                self::setLine($line, $carrier, $follow, '');
            }
        }

        if ($earlier !== null) {
            self::write($earlier, $amount, $chosen === null ? null : $chosen[1]);
        }
    }

    /**
     * Write what the earlier invoice carries and let its balance
     * follow. The status stays as stored: an open invoice that owes
     * nothing once its balance is carried reads Carried by
     * Invoice::settledByCarry(), not by a stored value. The one flip is
     * the deposit sync's reopen: a paid invoice that owes again (money
     * reached it while it was carried, and the carry then ended) goes
     * back to partial, viewed or sent, never to unsent.
     */
    private static function write(Invoice $earlier, float $amount, ?Invoice $carrier): void
    {
        $was     = round((float) ($earlier->carried_forward ?? 0), 2);
        $wasInto = (int) ($earlier->carried_into_id ?? 0);
        $into    = $carrier === null ? 0 : (int) $carrier->id;

        if (abs($was - $amount) < 0.005 && $wasInto === $into) {
            return;
        }

        $former    = $wasInto > 0 && $wasInto !== $into ? self::load($wasInto, null) : null;
        $formerRef = $former === null ? '' : self::ref($former);

        $earlier->carried_forward = $amount;
        $earlier->carried_into_id = $into > 0 ? $into : null;

        if ($earlier->status !== Invoice::STATUS_REFUNDED) {
            $earlier->balance_due = self::owed($earlier);
        }

        $owes     = (float) $earlier->balance_due > 0.004;
        $reopened = false;

        if ($owes && $earlier->status === Invoice::STATUS_PAID) {
            $earlier->status  = (float) ($earlier->amount_paid ?? 0) > 0
                ? Invoice::STATUS_PARTIAL
                : (!empty($earlier->viewed_at) ? Invoice::STATUS_VIEWED : Invoice::STATUS_SENT);
            $earlier->paid_at = null;
            $reopened         = true;
        }

        if (!$earlier->save()) {
            Log::debug('[InvoiceCarryForward] Could not write the carried balance of invoice #' . (int) $earlier->id);

            return;
        }

        $client   = InvoiceService::resolveClient($earlier->client_id);
        $currency = $earlier->effectiveCurrency();
        $meta     = ['links' => InvoiceService::invoiceAndClientLinks($earlier, $client)];

        if ($carrier !== null) {
            $meta['links'][] = ActivityLog::link('invoice', $carrier->id, self::ref($carrier));

            ActivityLog::recordAdmin(
                $earlier,
                InvoiceActivityLog::ACTION_CARRY_FORWARD,
                'Balance of ' . FormatUtils::currency($amount, $currency) . ' carried to ' . self::ref($carrier),
                $meta
            );

            return;
        }

        $released = $formerRef === ''
            ? 'the invoice that carried this balance is gone'
            : $formerRef . ' no longer carries this balance';

        // The balance is due here again: a reopen on the timeline,
        // whether or not the stored status had to move.
        ActivityLog::recordAdmin(
            $earlier,
            $owes ? InvoiceActivityLog::ACTION_REOPENED : InvoiceActivityLog::ACTION_CARRY_FORWARD,
            $owes
                ? 'Reopened: ' . $released . ' (' . FormatUtils::currency((float) $earlier->balance_due, $currency) . ' due)'
                : ucfirst($released),
            $meta
        );
    }

    // -- The lines

    /**
     * Before an unsent invoice goes out: its Previous Balance lines
     * state what the invoices they carry owe at this moment, on the
     * object the caller is about to send. The settle after the save
     * that issues it then puts the carry in effect.
     */
    public static function trueUp(Invoice $invoice): void
    {
        if (self::$settling || empty($invoice->id) || $invoice->status !== Invoice::STATUS_UNSENT) {
            return;
        }

        self::around($invoice);
    }

    /**
     * After a carrying invoice is paid in full: say so on each invoice
     * down the chain it carried. Nothing else moves: they were settled
     * when their balance was carried.
     */
    public static function collected(Invoice $paid): void
    {
        $repo  = new InvoiceLineItemRepository();
        $seen  = [];
        $queue = [(int) $paid->id];
        $ref   = self::ref($paid);

        while ($queue !== [] && count($seen) < self::CHAIN_LIMIT) {
            $carrierId = (int) array_shift($queue);

            foreach ($repo->findCarryLines($carrierId) as $line) {
                $earlierId = (int) ($line->carried_from_id ?? 0);
                if ($earlierId <= 0 || isset($seen[$earlierId])) {
                    continue;
                }
                $seen[$earlierId] = true;

                $earlier = Invoice::find($earlierId);
                if (!$earlier instanceof Invoice || (int) ($earlier->carried_into_id ?? 0) !== $carrierId) {
                    continue;
                }

                $client = InvoiceService::resolveClient($earlier->client_id);
                ActivityLog::recordAdmin(
                    $earlier,
                    InvoiceActivityLog::ACTION_CARRY_FORWARD_PAID,
                    'Carried balance collected with ' . $ref,
                    ['links' => array_merge(
                        InvoiceService::invoiceAndClientLinks($earlier, $client),
                        [ActivityLog::link('invoice', $paid->id, $ref)]
                    )]
                );

                $queue[] = $earlierId;
            }
        }
    }

    /** Take a Previous Balance line off an invoice and say why on its timeline. */
    private static function dropLine(InvoiceLineItem $line, Invoice $carrier, string $why): void
    {
        if (!$line->delete()) {
            return;
        }

        InvoiceService::recomputeTotals($carrier);

        ActivityLog::recordAdmin(
            $carrier,
            InvoiceActivityLog::ACTION_EDITED,
            'Previous Balance line removed: ' . $why,
            ['links' => InvoiceService::invoiceAndClientLinks($carrier, InvoiceService::resolveClient($carrier->client_id))]
        );
    }

    /** Restate a Previous Balance line; said on the timeline only when the invoice already went out. */
    private static function setLine(InvoiceLineItem $line, Invoice $carrier, float $amount, string $why): void
    {
        $line->amount = $amount;
        if (!$line->save()) {
            return;
        }

        InvoiceService::recomputeTotals($carrier);

        if ($why !== '') {
            ActivityLog::recordAdmin(
                $carrier,
                InvoiceActivityLog::ACTION_EDITED,
                'Previous Balance restated at ' . FormatUtils::currency($amount, $carrier->effectiveCurrency()) . ': ' . $why,
                ['links' => InvoiceService::invoiceAndClientLinks($carrier, InvoiceService::resolveClient($carrier->client_id))]
            );
        }
    }

    // -- Questions

    /** Whether a later invoice carries this one's balance now. */
    public static function isCarried(Invoice $invoice): bool
    {
        return (float) ($invoice->carried_forward ?? 0) > 0.004 && (int) ($invoice->carried_into_id ?? 0) > 0;
    }

    /** The invoice carrying this one's balance, or null. */
    public static function carrier(Invoice $invoice): ?Invoice
    {
        if (!self::isCarried($invoice)) {
            return null;
        }

        $carrier = Invoice::find((int) $invoice->carried_into_id);

        return $carrier instanceof Invoice ? $carrier : null;
    }

    /** The invoice a Previous Balance line carries, or null for any other line. */
    public static function earlierOf(InvoiceLineItem $line): ?Invoice
    {
        if (!$line->carriesBalance()) {
            return null;
        }

        $earlier = Invoice::find((int) $line->carried_from_id);

        return $earlier instanceof Invoice ? $earlier : null;
    }

    /**
     * Why an invoice whose balance is carried may not go to the trash,
     * or null: the invoice carrying it bills that balance, so the line
     * comes off first, and a settled one keeps it.
     */
    public static function deleteRefusal(Invoice $invoice): ?string
    {
        $carrier = self::carrier($invoice);
        if ($carrier === null || !self::stands($carrier)) {
            return null;
        }

        return $carrier->isTerminal()
            ? self::ref($invoice) . "'s balance was carried to " . self::ref($carrier) . ', which is settled, so it stays.'
            : self::ref($invoice) . "'s balance is carried on " . self::ref($carrier) . '. Remove the Previous Balance line there first.';
    }

    /**
     * What the invoice would ask for with nothing carried away from
     * it: the amount a later invoice may carry.
     */
    public static function owedBeforeCarry(Invoice $invoice): float
    {
        $probe                  = clone $invoice;
        $probe->carried_forward = 0;

        return self::owed($probe);
    }

    /** The balance as every writer of balance_due computes it. */
    private static function owed(Invoice $invoice): float
    {
        return round(CalculationUtils::computeBalance(
            (float) ($invoice->total ?? 0),
            (float) ($invoice->amount_paid ?? 0),
            (float) ($invoice->deposit_applied ?? 0),
            (float) ($invoice->credits_applied ?? 0),
            Payment::sumReopeningRefunds((int) $invoice->id),
            (float) ($invoice->carried_forward ?? 0)
        ) + CreditOnAccountService::unbacked($invoice), 2);
    }

    /** Whether the row still says anything about a carry, in effect or left over. */
    private static function isMarked(Invoice $invoice): bool
    {
        return (float) ($invoice->carried_forward ?? 0) > 0.004 || (int) ($invoice->carried_into_id ?? 0) > 0;
    }

    /** Live, past its draft and not void: an invoice whose figures count. */
    private static function stands(Invoice $invoice): bool
    {
        return !$invoice->isDeleted() && !$invoice->isDraft()
            && !in_array($invoice->status, [Invoice::STATUS_CANCELLED, Invoice::STATUS_SUPERSEDED], true);
    }

    private static function load(int $id, ?Invoice $held): ?Invoice
    {
        if ($held !== null && (int) $held->id === $id) {
            return $held;
        }

        $invoice = $id > 0 ? Invoice::find($id) : null;

        return $invoice instanceof Invoice ? $invoice : null;
    }

    private static function ref(?Invoice $invoice): string
    {
        return $invoice === null ? 'the earlier invoice' : (string) ($invoice->reference_number ?: ('#' . (int) $invoice->id));
    }
}
