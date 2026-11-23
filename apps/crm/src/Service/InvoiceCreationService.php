<?php
// src/Service/InvoiceCreationService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the deposit and the invoice it is about and is thrown to
// code, caught by the dispatch envelope or logged; none is written into
// HTML.

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Model\InvoiceLineItem;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Model\Preset;
use TSSG\Works\Crm\Model\Quote;
use TSSG\Works\Crm\Model\Estimate;
use TSSG\Works\Crm\Model\CustomProposal;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Crm\Repository\ProposalLineItemRepository;
use TSSG\Works\Utils\CalculationUtils;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\Log;
use TSSG\Works\Service\NotificationService;

/**
 * Invoice creation from proposals and services.
 *
 * Handles auto-creation of invoices on proposal acceptance,
 * deposit invoice generation, deposit-to-parent chain,
 * Apply Deposit, proposal line item import, and change order
 * flow.
 */
class InvoiceCreationService
{
    /**
     * Create a full invoice from an accepted proposal.
     *
     * Imports selected line items (required + client-selected
     * optionals), carries over tax/discount/currency config,
     * and recomputes totals via CalculationUtils.
     *
     * @return Invoice The created invoice
     */
    public static function createFromProposal(AbstractProposal $proposal, string $lineMode = 'agreement'): Invoice
    {
        $invoice = new Invoice();
        $invoice->client_id   = $proposal->client_id;
        $invoice->contact_id  = $proposal->contact_id;
        $invoice->proposal_id = $proposal->id;
        $invoice->status      = Invoice::STATUS_UNSENT;

        $invoice->tax_rate            = $proposal->tax_rate ?? 0;
        $invoice->tax_rate_ref        = $proposal->tax_rate_ref;
        $invoice->currency            = $proposal->currency;

        // A delta invoice bills only the work this change order added.
        // A rate still applies to it, but a flat discount was a fixed
        // sum scoped to the original bill and has no claim on separate
        // work; applying it again would spend money that was never
        // discounted twice.
        $isPercent  = (bool) ($proposal->discount_is_percent ?? false);
        $carryFlat  = $lineMode !== 'delta';

        if ($isPercent || $carryFlat) {
            $invoice->discount_amount     = $proposal->discount_amount ?? 0;
            $invoice->discount_is_percent = $isPercent ? 1 : 0;
        }

        // Carry the proposal title unless it's a default type label
        // ("Quote for John"); in that case setAutoFields generates
        // "Invoice for [Client]" instead.
        $carriedTitle = $proposal->carriedTitle();
        if ($carriedTitle !== null) {
            $invoice->title = $carriedTitle;
        }

        $preset = Settings::string(SettingKeys::DEFAULT_DUE_DATE_PRESET, '30');
        $invoice->issue_date      = current_time('Y-m-d');
        $invoice->due_date_preset = $preset;
        $invoice->due_date        = self::computeDueDate($invoice->issue_date, $preset);

        $invoice->public_token = $invoice->generatePublicToken();

        if (!$invoice->save()) {
            Log::debug('[InvoiceCreationService] Failed to create invoice from proposal ' . $proposal->id);
            return $invoice;
        }

        // The current agreement (carried-not-removed + added) for an
        // acceptance or fresh-agreement invoice, or the bare delta
        // (added positive, removed negative) for the separate
        // paid-net-positive invoice.
        if ($lineMode === 'delta') {
            self::importDeltaLineItems($invoice, $proposal);
        } else {
            self::importProposalLineItems($invoice, $proposal);
        }

        InvoiceService::recomputeTotals($invoice);
        $invoice = Invoice::find($invoice->id);

        $client  = InvoiceService::resolveClient($proposal->client_id);
        $propRef = $proposal->reference_number ?? $proposal->id;
        $invRef  = $invoice->reference_number ?? $invoice->id;

        ActivityLog::recordClient(
            $invoice,
            InvoiceActivityLog::ACTION_CREATED_FROM,
            'Invoice ' . $invRef . ' created from ' . $propRef . ' on acceptance',
            $client->id ?? null,
            ['links' => InvoiceService::invoiceAndClientLinks($invoice, $client)]
        );

        // Downstream propagation: gap-fill the new invoice from the
        // proposal preset's Common and Invoice sections. Fires AFTER
        // line item import and recomputeTotals so the gap-fill rule
        // has conversion data to test against.
        if ($proposal->preset_id && class_exists(PresetService::class)) {
            $preset = Preset::find($proposal->preset_id);
            if ($preset && !$preset->deleted_at) {
                PresetService::applyToDownstream(
                    $invoice,
                    $preset,
                    carryCadence: !$proposal instanceof ServicePlan
                );
                $invoice = Invoice::find($invoice->id) ?: $invoice;
            }
        }

        return $invoice;
    }

    /**
     * Reconcile an accepted change order into billing, routed by the
     * state of the chain's main agreement invoice. Money never leaves
     * the business here: a reduction against paid money becomes a
     * credit, never a refund, and every resulting one-time invoice is
     * held unsent for the admin to review and send.
     *
     * @return array{invoice: Invoice, admin_notice: string, review_invoice?: Invoice, credit_amount?: float}
     */
    public static function handleChangeOrder(AbstractProposal $addendum): array
    {
        $target = self::findMainInvoice($addendum);
        $client = InvoiceService::resolveClient($addendum->client_id);

        // No invoice to bill against: a fresh invoice from the
        // addendum's own lines (re-engage / first-invoice case).
        if (!$target) {
            return self::reviewOutcome(self::createFromProposal($addendum));
        }

        if ($target->isRecurring()) {
            return self::retemplateRecurringSource($target, $addendum, $client);
        }

        if ($target->status !== Invoice::STATUS_PAID) {
            return self::rebuildOpenInvoice($target, $addendum, $client);
        }

        return self::settlePaidInvoice($target, $addendum, $client);
    }

    /**
     * The chain's main agreement invoice: the most recent
     * non-deposit, non-child, non-dead invoice of the earliest member
     * of the chain that has one, so a delta invoice is never taken for
     * it (InvoiceRepository::findMainForProposals()). Paid is included.
     * Accepts any member of the chain (original or addendum). Returns
     * null when none qualifies.
     */
    public static function findMainInvoice(AbstractProposal $proposal): ?Invoice
    {
        return (new InvoiceRepository())->findMainForProposals(
            self::chainProposalIds($proposal)
        );
    }

    /**
     * Create a deposit invoice linked to a parent invoice.
     *
     * Single line item with the deposit amount computed from
     * the proposal's deposit config (flat or percentage of the
     * parent's total). Sent with its own email when $notify is
     * true; on acceptance it is marked sent quietly instead, since
     * the acceptance confirmation carries its pay link
     * (CHANGE_ORDERS.md, Design Decisions).
     *
     * @return Invoice The deposit invoice
     */
    public static function createDepositInvoice(
        Invoice $parentInvoice,
        AbstractProposal $proposal,
        bool $notify = true
    ): Invoice {
        $depositAmount = self::computeDepositAmount($proposal, $parentInvoice);

        $deposit = new Invoice();
        $deposit->client_id         = $parentInvoice->client_id;
        $deposit->contact_id        = $parentInvoice->contact_id;
        $deposit->proposal_id       = $proposal->id;
        $deposit->is_deposit        = 1;
        $deposit->parent_invoice_id = $parentInvoice->id;
        $deposit->status            = Invoice::STATUS_UNSENT;
        $deposit->currency          = $parentInvoice->currency;
        $deposit->issue_date        = current_time('Y-m-d');

        $deposit->due_date = self::computeDepositDueDate(
            $deposit->issue_date,
            $proposal->deposit_due
        );
        $deposit->due_date_preset = self::depositDueDatePreset($proposal->deposit_due);

        $deposit->public_token = $deposit->generatePublicToken();

        if (!$deposit->save()) {
            Log::debug('[InvoiceCreationService] Failed to create deposit invoice for parent ' . $parentInvoice->id);
            return $deposit;
        }

        $lineItem = new InvoiceLineItem();
        $lineItem->invoice_id         = $deposit->id;
        $lineItem->title              = 'Deposit for ' . ($proposal->reference_number ?? $proposal->displayTitle());
        $lineItem->amount             = $depositAmount;
        $lineItem->sort_order         = 0;
        $lineItem->source_proposal_id = $proposal->id;
        $lineItem->save();

        $deposit->subtotal    = $depositAmount;
        $deposit->total       = $depositAmount;
        $deposit->balance_due = $depositAmount;
        $deposit->save();

        self::syncParentDepositAllocation($parentInvoice);

        $client = InvoiceService::resolveClient($parentInvoice->client_id);
        $depRef = $deposit->reference_number ?? $deposit->id;
        $parRef = $parentInvoice->reference_number ?? $parentInvoice->id;

        ActivityLog::recordClient(
            $deposit,
            InvoiceActivityLog::ACTION_DEPOSIT_CREATED,
            'Deposit invoice ' . $depRef . ' created for ' . $parRef,
            $client->id ?? null,
            ['links' => InvoiceService::invoiceAndClientLinks($deposit, $client)]
        );

        ActivityLog::recordClient(
            $parentInvoice,
            InvoiceActivityLog::ACTION_DEPOSIT_CREATED,
            'Deposit invoice ' . $depRef . ' created; '
                . FormatUtils::currency($depositAmount, $parentInvoice->effectiveCurrency())
                . ' allocated against this balance',
            $client->id ?? null,
            ['links' => InvoiceService::invoiceAndClientLinks($parentInvoice, $client)]
        );

        if ($notify) {
            InvoiceService::send($deposit);
        } else {
            // The caller sends its own combined message.
            InvoiceService::markSentQuietly($deposit);
        }

        return $deposit;
    }

    /**
     * Handle the deposit chain after a deposit invoice is paid.
     */
    public static function applyDepositToParent(Invoice $depositInvoice): void
    {
        if (!$depositInvoice->isDeposit() || !$depositInvoice->parent_invoice_id) {
            return;
        }

        $parent = Invoice::find($depositInvoice->parent_invoice_id);
        if (!$parent) {
            Log::debug('[InvoiceCreationService] Parent invoice not found: ' . $depositInvoice->parent_invoice_id);
            return;
        }

        // The allocation happened at creation (syncParentDepositAllocation),
        // so a paid deposit is recorded and announced here, and the sync
        // runs once more: the last deposit paid can settle the parent.
        self::syncParentDepositAllocation($parent);

        $client    = InvoiceService::resolveClient($parent->client_id);
        $depRef    = $depositInvoice->reference_number ?? $depositInvoice->id;
        $fmtAmount = FormatUtils::currency((float) ($depositInvoice->amount_paid ?? 0), $parent->effectiveCurrency());

        ActivityLog::recordClient(
            $parent,
            InvoiceActivityLog::ACTION_DEPOSIT_APPLIED,
            'Deposit of ' . $fmtAmount . ' paid on ' . $depRef,
            $client->id ?? null,
            ['links' => InvoiceService::invoiceAndClientLinks($parent, $client)]
        );

        $admin = NotificationService::adminRecipient();

        if ($client && $admin) {
            NotificationService::dispatch(
                slug:      'deposit-paid',
                recipient: $admin,
                objects:   [
                    'invoice' => $parent,
                    'client'  => $client,
                ],
                extraCtx:  ['deposit_amount' => $fmtAmount]
            );
        }
    }

    /**
     * Recompute the parent's deposit allocation from its live
     * deposit invoices, each at its total less its write-off refunds:
     * the one writer of deposit_applied. Allocating
     * at creation keeps the parent's presented totals and payable
     * balance right before the deposit is paid; dead deposits
     * (Invoice::DEAD_STATUSES) fall back out. A REFUNDED parent keeps
     * its zero balance. The status follows (settleByDeposits()).
     * Idempotent, so callers fire it on any deposit money event.
     */
    public static function syncParentDepositAllocation(Invoice $parent): void
    {
        $allocated = 0.0;
        $allPaid   = true;

        foreach (Invoice::findDepositsForParent((int) $parent->id) as $deposit) {
            if (in_array($deposit->status, Invoice::DEAD_STATUSES, true)) {
                continue;
            }

            // A write-off refund returned part of the deposit and closed
            // that much of it: the invoice it pays loses that much.
            $allocated += (float) ($deposit->total ?? 0) - $deposit->writtenOff();
            $allPaid    = $allPaid && $deposit->status === Invoice::STATUS_PAID;
        }

        $parent->deposit_applied = round($allocated, 2);
        $parent->balance_due     = $parent->status === Invoice::STATUS_REFUNDED ? 0 : round(CalculationUtils::computeBalance(
            (float) ($parent->total ?? 0),
            (float) ($parent->amount_paid ?? 0),
            (float) $parent->deposit_applied,
            (float) ($parent->credits_applied ?? 0),
            Payment::sumReopeningRefunds((int) $parent->id),
            (float) ($parent->carried_forward ?? 0)
        ) + CreditOnAccountService::unbacked($parent), 2);

        $flip = self::settleByDeposits($parent, $allocated, $allPaid);
        $parent->save();

        if ($flip !== null) {
            ActivityLog::recordAdmin($parent, $flip[0], $flip[1]);
        }
    }

    /**
     * The status a deposit sync leaves the parent in (INVOICES.md,
     * Deposit Chain, Paid by deposits). An open parent that owes
     * nothing, with every live deposit paid, reads PAID, quietly: no
     * payment happened on it, so no message or receipt goes. A PAID
     * parent that owes again reopens to PARTIAL, VIEWED or SENT, never
     * UNSENT. A parent at zero whose deposit is unpaid stays as it is:
     * the deposit invoice is what the client owes. Returns the activity
     * action and line for a flip, or null.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function settleByDeposits(Invoice $parent, float $allocated, bool $allPaid): ?array
    {
        $owes = (float) $parent->balance_due > 0.004;

        if (!$owes && $allocated > 0 && $allPaid && in_array($parent->status, Invoice::overdueStatuses(), true)) {
            $parent->status  = Invoice::STATUS_PAID;
            $parent->paid_at = current_time('mysql');

            return [InvoiceActivityLog::ACTION_PAID_IN_FULL, 'Paid in full: deposits cover the balance'];
        }

        if ($owes && $parent->status === Invoice::STATUS_PAID) {
            $parent->status = (float) ($parent->amount_paid ?? 0) > 0
                ? Invoice::STATUS_PARTIAL
                : (!empty($parent->viewed_at) ? Invoice::STATUS_VIEWED : Invoice::STATUS_SENT);
            $parent->paid_at = null;

            return [
                InvoiceActivityLog::ACTION_REOPENED,
                'Reopened: deposits no longer cover the balance ('
                    . FormatUtils::currency((float) $parent->balance_due, $parent->effectiveCurrency()) . ' due)',
            ];
        }

        return null;
    }

    // -- Apply Deposit

    /**
     * Apply a client's deposit to an invoice made outside the proposal
     * flow (INVOICES.md, Deposit Chain): point the deposit at the
     * invoice, sync the invoice it leaves if that one is live, then
     * the target, so deposit_applied keeps its one writer and an
     * issued target's InvoiceEdited relieves the ledger's Customer
     * Deposits. A refusal throws \InvalidArgumentException with the
     * sentence the person reads. Moving a deposit off a live invoice,
     * and applying more than the target still owes, each come back
     * first as a question ($moveOk and $excessOk answer it). No
     * Transaction::run(): Books' listeners open their own transaction
     * inside this request, and the link is written first, so a sync
     * that did not happen is repaired by the next one.
     *
     * @return array{confirm: string, question: string}|array{moved_from: string}
     */
    public static function applyDepositTo(Invoice $deposit, Invoice $target, bool $moveOk, bool $excessOk): array
    {
        $ref      = (string) ($deposit->reference_number ?? $deposit->id);
        $currency = $target->effectiveCurrency();

        self::refuseTarget($target);

        if (!$deposit->isDeposit()) {
            throw new \InvalidArgumentException($ref . ' is not a deposit invoice.');
        }
        if (!empty($deposit->draft)) {
            throw new \InvalidArgumentException($ref . ' is a draft.');
        }
        if ($deposit->isDeleted()) {
            throw new \InvalidArgumentException($ref . ' is in the trash. Restore it first.');
        }
        if (in_array($deposit->status, Invoice::DEAD_STATUSES, true)) {
            throw new \InvalidArgumentException($ref . ' is ' . strtolower($deposit->statusLabel()) . " and can't be applied.");
        }
        if ((int) $deposit->client_id !== (int) $target->client_id) {
            throw new \InvalidArgumentException($ref . ' belongs to another client.');
        }
        if ($deposit->effectiveCurrency() !== $currency) {
            throw new \InvalidArgumentException($ref . ' is in ' . $deposit->effectiveCurrency() . ' and this invoice is in ' . $currency . '.');
        }
        if ((int) $deposit->parent_invoice_id === (int) $target->id) {
            throw new \InvalidArgumentException($ref . ' is already applied to this invoice.');
        }

        $amount    = round((float) ($deposit->total ?? 0), 2);
        $oldParent = self::liveParent($deposit);

        if ($oldParent && !$moveOk) {
            $old = (string) $oldParent->reference_number;

            return [
                'confirm'  => 'move',
                'question' => $ref . ' is applied to ' . $old . '. Moving it here puts '
                    . FormatUtils::currency($amount, $currency) . ' back on ' . $old . "'s balance.",
            ];
        }

        // The deposit's money may back credit on account drawn from the
        // invoice it leaves (INVOICES.md, Credit on Account).
        if ($oldParent) {
            $refusal = CreditOnAccountService::refusal($oldParent, CreditOnAccountService::depositMoney($deposit));
            if ($refusal !== null) {
                throw new \InvalidArgumentException($refusal);
            }
        }

        $owed = round((float) ($target->balance_due ?? 0), 2);
        if ($amount > $owed + 0.004 && !$excessOk) {
            return [
                'confirm'  => 'excess',
                'question' => $ref . ' is ' . FormatUtils::currency($amount, $currency) . ', more than the '
                    . FormatUtils::currency($owed, $currency) . ' this invoice still owes. The extra '
                    . FormatUtils::currency($amount - $owed, $currency) . " stays on it as credit on account, for the client's other invoices or a refund.",
            ];
        }

        if ($oldParent) {
            CreditOnAccountService::release($oldParent, CreditOnAccountService::depositMoney($deposit));
        }

        $deposit->parent_invoice_id = (int) $target->id;
        $deposit->save();

        $targetRef = (string) ($target->reference_number ?? $target->id);
        $formatted = FormatUtils::currency($amount, $currency);

        if ($oldParent) {
            self::syncParentDepositAllocation($oldParent);
            ActivityLog::recordAdmin(
                $oldParent,
                InvoiceActivityLog::ACTION_DEPOSIT_MOVED,
                'Deposit ' . $ref . ' moved to ' . $targetRef . '; ' . $formatted . ' back on this balance'
            );
        }

        self::syncParentDepositAllocation($target);

        ActivityLog::recordAdmin(
            $target,
            InvoiceActivityLog::ACTION_DEPOSIT_ALLOCATED,
            'Deposit ' . $ref . ' applied: ' . $formatted . ' allocated against this balance'
        );
        ActivityLog::recordAdmin(
            $deposit,
            $oldParent ? InvoiceActivityLog::ACTION_DEPOSIT_MOVED : InvoiceActivityLog::ACTION_DEPOSIT_ALLOCATED,
            $oldParent
                ? 'Moved from ' . $oldParent->reference_number . ' to ' . $targetRef
                : 'Applied to ' . $targetRef
        );

        return ['moved_from' => $oldParent ? (string) $oldParent->reference_number : ''];
    }

    /** The target's own refusals, the same words a forged request gets. */
    private static function refuseTarget(Invoice $target): void
    {
        if ($target->isDeleted()) {
            throw new \InvalidArgumentException('This invoice is in the trash. Restore it first.');
        }
        if ($target->isDeposit()) {
            throw new \InvalidArgumentException('Apply a deposit to the invoice it pays, not to another deposit.');
        }
        if ($target->isRecurring()) {
            throw new \InvalidArgumentException('A recurring invoice takes no deposit. Apply it to an invoice it generates instead.');
        }
        if ($target->isTerminal()) {
            throw new \InvalidArgumentException('This invoice is ' . strtolower($target->statusLabel()) . ' and takes no deposit.');
        }
        if (!$target->canTakeDeposit()) {
            throw new \InvalidArgumentException('Add a client and a line item before applying a deposit.');
        }
    }

    /**
     * The invoice a deposit is applied to now, when that one is live:
     * there, not in the trash, not cancelled or superseded. A dead or
     * trashed one keeps its own figures and is not synced.
     */
    private static function liveParent(Invoice $deposit): ?Invoice
    {
        $parentId = (int) ($deposit->parent_invoice_id ?? 0);
        $parent   = $parentId > 0 ? Invoice::find($parentId) : null;

        if (!$parent instanceof Invoice || $parent->isDeleted()) {
            return null;
        }

        return in_array($parent->status, [Invoice::STATUS_CANCELLED, Invoice::STATUS_SUPERSEDED], true) ? null : $parent;
    }

    /**
     * Import selected proposal line items into an invoice.
     */
    public static function importProposalLineItems(
        Invoice $invoice,
        AbstractProposal $proposal
    ): void {
        $items = (new ProposalLineItemRepository())->findByProposal($proposal->id);

        $sort = 0;
        foreach ($items as $pItem) {
            if (!$pItem->isSelected()) {
                continue;
            }

            // A removed line is struck on the redline and is never
            // billed; carried and added lines are the new agreement.
            if ($pItem->isRemoved()) {
                continue;
            }

            if ($pItem->isBlank()) {
                continue;
            }

            $item = new InvoiceLineItem();
            $item->invoice_id         = $invoice->id;
            $item->title              = $pItem->title;
            $item->description        = $pItem->description;
            $item->quantity           = $pItem->quantity;
            $item->rate               = $pItem->rate;
            $item->use_quantity_rate  = $pItem->use_quantity_rate ? 1 : 0;
            $item->amount             = $pItem->computeAmount();
            $item->rate_basis         = $pItem->rate_basis ?: 'flat';
            $item->sort_order         = $sort++;
            $item->source_proposal_id = $proposal->id;
            $item->copyTaxFrom($pItem);
            $item->save();
        }
    }

    /**
     * Compute the deposit amount from proposal config.
     */
    public static function computeDepositAmount(
        AbstractProposal $proposal,
        Invoice $parentInvoice
    ): float {
        $amount = (float) ($proposal->deposit_amount ?? 0);

        if ($amount <= 0) {
            return 0.0;
        }

        if ($proposal->deposit_is_percent) {
            return round((float) ($parentInvoice->total ?? 0) * ($amount / 100), 2);
        }

        return round($amount, 2);
    }

    /**
     * Compute due date from issue date and preset string.
     */
    public static function computeDueDate(string $issueDate, ?string $preset): ?string
    {
        if (!$preset || $preset === 'custom') {
            return null;
        }

        if ($preset === 'receipt') {
            return $issueDate;
        }

        $days = (int) $preset;
        if ($days <= 0) {
            return null;
        }

        return gmdate('Y-m-d', strtotime($issueDate . ' +' . $days . ' days'));
    }

    /**
     * Compute deposit due date from proposal deposit_due setting.
     */
    public static function computeDepositDueDate(string $issueDate, ?string $depositDue): ?string
    {
        return match ($depositDue) {
            'immediately' => $issueDate,
            'net3'        => gmdate('Y-m-d', strtotime($issueDate . ' +3 days')),
            'net7'        => gmdate('Y-m-d', strtotime($issueDate . ' +7 days')),
            'net14'       => gmdate('Y-m-d', strtotime($issueDate . ' +14 days')),
            default       => $issueDate,
        };
    }

    /**
     * Due date preset key matching a proposal deposit_due choice, so
     * the deposit invoice edit page reflects the proposal's intent.
     * net3 has no matching preset and stores as custom.
     */
    public static function depositDueDatePreset(?string $depositDue): string
    {
        return match ($depositDue) {
            'net3'  => 'custom',
            'net7'  => '7',
            'net14' => '14',
            default => 'receipt',
        };
    }

    // -- Helpers

    /**
     * Recurring source: rebuild the template to the new agreement so
     * children inherit the change and a removal drops the real line
     * instead of repeating a negative. A paid source keeps its
     * balance; the change applies from the next child.
     */
    private static function retemplateRecurringSource(Invoice $target, AbstractProposal $addendum, ?object $client): array
    {
        self::replaceAgreementLineItems($target, $addendum);

        if ($target->status !== Invoice::STATUS_PAID) {
            InvoiceService::recomputeTotals($target);
        }
        $target = Invoice::find($target->id) ?: $target;

        self::recordChangeOrder($target, $client, 'Recurring template updated from change order '
            . self::ref($addendum) . '. Future invoices reflect the change.');

        // Children generate on their own schedule; nothing to send.
        return ['invoice' => $target, 'admin_notice' => 'fyi'];
    }

    /**
     * One-time, not fully paid: rebuild to the new agreement and
     * recompute. A reduction overshooting what was already paid floors
     * the balance at zero and credits the excess; with nothing left to
     * collect there is nothing to review, so that lands as fyi.
     */
    private static function rebuildOpenInvoice(Invoice $target, AbstractProposal $addendum, ?object $client): array
    {
        self::replaceAgreementLineItems($target, $addendum);
        InvoiceService::recomputeTotals($target);
        $target = Invoice::find($target->id) ?: $target;

        // A goodwill credit the lower total no longer needs goes back
        // on the account, as goodwill; what is left beyond the total
        // is the client's money alone.
        if (class_exists(CreditNoteService::class)) {
            $target = CreditNoteService::releaseGoodwill($target);
        }

        $overshoot = self::overpaymentAgainst($target, (float) ($target->total ?? 0));

        if ($overshoot > 0) {
            // Without the credit-note module (the free build) the
            // reduction is recorded as a failed credit, which leaves
            // the admin notice explaining what is owed.
            $credit = class_exists(CreditNoteService::class) ? CreditNoteService::issue(
                (int) $addendum->client_id,
                $overshoot,
                (int) $target->id,
                'Change order ' . self::ref($addendum) . ': reduction beyond amount paid',
                notifyClient: false,
                sourceKind: CreditNote::SOURCE_OVERPAYMENT
            ) : null;

            if (!$credit) {
                return self::creditFailed($target, $addendum, $client, $overshoot);
            }

            self::recordChangeOrder($target, $client, 'Change order ' . self::ref($addendum)
                . ' applied to ' . self::ref($target) . '; overpayment credited.');

            return ['invoice' => $target, 'admin_notice' => 'credit', 'credit_amount' => $overshoot];
        }

        self::recordChangeOrder($target, $client, 'Change order ' . self::ref($addendum)
            . ' applied to ' . self::ref($target) . '.');

        return self::reviewOutcome($target);
    }

    /**
     * One-time, fully paid: the projected agreement total decides.
     * Up bills the bare delta on a separate held invoice, down credits
     * the reduction, level records the swap with no money movement.
     * The invoice itself is never rewritten; it stays the record of
     * what was billed and collected. The client confirmation is the
     * client's only touch (notifyClient false), and the credit
     * announces itself to the owner.
     */
    private static function settlePaidInvoice(Invoice $target, AbstractProposal $addendum, ?object $client): array
    {
        [$priorTotal, $revisedTotal] = self::agreementTotals($target, $addendum);
        $reduction = round($priorTotal - $revisedTotal, 2);

        if ($reduction < 0) {
            return self::reviewOutcome(self::createFromProposal($addendum, 'delta'));
        }

        if ($reduction > 0) {
            // The reduction is what the bill drops by; the credit is what
            // the client is actually owed, which is whatever they funded
            // beyond the revised obligation. They match on a normally paid
            // invoice and diverge when a refund already went out or the
            // invoice was settled by something other than full payment.
            // A goodwill credit funded nothing: it was never the client's
            // money, so what it covered beyond the revised total goes
            // back on the account as a goodwill credit, never out as the
            // reduction's (CREDIT_NOTES.md, Two kinds of credit).
            $revised      = round((float) ($target->total ?? 0) - $reduction, 2);
            $creditAmount = min($reduction, self::overpaymentAgainst($target, $revised));
            $goodwill     = min(CreditOnAccountService::goodwillBeyond($target, $revised), round($reduction - $creditAmount, 2));

            if ($creditAmount <= 0 && $goodwill <= 0) {
                self::recordChangeOrder($target, $client, 'Change order ' . self::ref($addendum)
                    . ' reduced paid invoice ' . self::ref($target)
                    . '; nothing owed back, so no credit was issued.');

                return ['invoice' => $target, 'admin_notice' => 'fyi'];
            }

            if (!class_exists(CreditNoteService::class)) {
                return self::creditFailed($target, $addendum, $client, $creditAmount);
            }

            // A revised total is only readable off the credit when the
            // credit is the whole reduction. Capped, it is just the
            // excess the client is owed, which is what an overpayment
            // credit means, so the document annotates instead of
            // restating a total it cannot derive. Capped by a goodwill
            // credit alone it is still the reduction's: the two notes
            // together are the whole of it, and nothing was drawn from
            // credit on account.
            if ($creditAmount > 0) {
                $credit = CreditNoteService::issue(
                    (int) $addendum->client_id,
                    $creditAmount,
                    (int) $target->id,
                    'Change order ' . self::ref($addendum) . ': scope reduction on paid invoice',
                    notifyClient: false,
                    sourceKind: abs($creditAmount + $goodwill - $reduction) < 0.01
                        ? CreditNote::SOURCE_REDUCTION
                        : CreditNote::SOURCE_OVERPAYMENT
                );

                if (!$credit) {
                    return self::creditFailed($target, $addendum, $client, $creditAmount);
                }
            }

            if ($goodwill > 0) {
                $back = CreditNoteService::issue(
                    (int) $addendum->client_id,
                    $goodwill,
                    (int) $target->id,
                    'Change order ' . self::ref($addendum) . ': goodwill credit no longer needed on ' . self::ref($target),
                    notifyClient: false,
                    sourceKind: CreditNote::SOURCE_GOODWILL
                );

                if (!$back) {
                    return self::creditFailed($target, $addendum, $client, $goodwill);
                }
            }

            self::recordChangeOrder($target, $client, 'Change order ' . self::ref($addendum)
                . ' reduced paid invoice ' . self::ref($target) . '; '
                . ($creditAmount > 0 ? 'credit issued' : 'no money owed back')
                . ($goodwill > 0
                    ? ', and ' . FormatUtils::currency($goodwill, $target->effectiveCurrency())
                      . ' of goodwill credit went back on the account.'
                    : '.'));

            // The owner's notice speaks of money owed back; a reduction
            // a goodwill credit covered whole owes none.
            return $creditAmount > 0
                ? ['invoice' => $target, 'admin_notice' => 'credit', 'credit_amount' => $creditAmount]
                : ['invoice' => $target, 'admin_notice' => 'fyi'];
        }

        self::recordChangeOrder($target, $client, 'Change order ' . self::ref($addendum)
            . ' recorded against paid invoice ' . self::ref($target) . '; no balance change.');

        return ['invoice' => $target, 'admin_notice' => 'fyi'];
    }

    /**
     * Outcome shape for a held one-time invoice the admin reviews and
     * sends.
     *
     * @return array{invoice: Invoice, admin_notice: string, review_invoice: Invoice}
     */
    private static function reviewOutcome(Invoice $invoice): array
    {
        return [
            'invoice'        => $invoice,
            'admin_notice'   => 'review',
            'review_invoice' => $invoice,
        ];
    }

    /**
     * The agreement total before and after a change order, both run
     * through the invoice's own discount and tax config.
     *
     * A bare line-item delta is a subtotal figure, so on a discounted
     * or taxed invoice it does not equal the amount the bill actually
     * moves by. Projecting both sides through the same pipeline the
     * invoice was billed with keeps the reduction on the billed basis.
     * Removed lines belong to the prior agreement, added lines to the
     * revised one, and everything else carries into both.
     *
     * Nothing is persisted: the paid invoice stays exactly as billed.
     *
     * @return array{0: float, 1: float} [prior, revised]
     */
    private static function agreementTotals(Invoice $invoice, AbstractProposal $addendum): array
    {
        $prior   = [];
        $revised = [];

        foreach ((new ProposalLineItemRepository())->findByProposal($addendum->id) as $pItem) {
            if (!$pItem->isSelected() || $pItem->isBlank()) {
                continue;
            }

            $row = ['amount' => (float) $pItem->computeAmount(), 'taxable' => $pItem->isTaxable()];

            if ($pItem->isRemoved()) {
                $prior[] = $row;
            } elseif ($pItem->isAdded()) {
                $revised[] = $row;
            } else {
                $prior[]   = $row;
                $revised[] = $row;
            }
        }

        return [
            self::projectedTotal($invoice, $prior),
            self::projectedTotal($invoice, $revised),
        ];
    }

    /**
     * One side of the projection, through the shared totals pipeline
     * so discount clamping and tax ordering match a real recompute.
     *
     * @param array<int, array{amount: float, taxable: bool}> $rows
     */
    private static function projectedTotal(Invoice $invoice, array $rows): float
    {
        $totals = CalculationUtils::computeDocumentTotals(
            lineItems:         $rows,
            discountAmount:    (float) ($invoice->discount_amount ?? 0),
            discountIsPercent: (bool) ($invoice->discount_is_percent ?? false),
            taxRate:           DocumentTax::rateOf($invoice)
        );

        return (float) $totals['total'];
    }

    /**
     * What the client has put toward this invoice beyond a given
     * obligation: the money it has received, read as credit on account
     * reads it (cash less its own refunds, the money received on
     * deposits, applied credits), so a credit can never hand back money
     * the business is not holding. An unpaid deposit funds nothing, and
     * a refund row that cashed out a credit belongs to the credit. A
     * goodwill credit applied to the invoice is left out: it was the
     * business's to give, and a reduction never turns it into the
     * client's money.
     */
    private static function overpaymentAgainst(Invoice $invoice, float $obligation): float
    {
        return round(max(CreditOnAccountService::beyond($invoice, $obligation), 0), 2);
    }

    /**
     * A reduction that could not be credited. The acceptance notice
     * mapping stays silent on 'credit' because the credit announces
     * itself, so this falls back to the generic notice and leaves the
     * amount on the invoice's activity for the owner to act on.
     */
    private static function creditFailed(
        Invoice $target,
        AbstractProposal $addendum,
        ?object $client,
        float $amount
    ): array {
        Log::debug('[InvoiceCreationService] Credit note failed for invoice ' . $target->id
            . ' on change order ' . self::ref($addendum));

        self::recordChangeOrder($target, $client, 'Change order ' . self::ref($addendum)
            . ' reduced ' . self::ref($target) . ' by '
            . FormatUtils::currency($amount, $target->effectiveCurrency())
            . ', but the credit could not be issued. Issue it by hand.');

        return ['invoice' => $target, 'admin_notice' => 'fyi'];
    }

    /**
     * Selected, non-blank change order items with an added or removed
     * role, as [$item, $role] pairs. Carried lines are excluded.
     *
     * @return array<int, array{0: object, 1: string}>
     */
    private static function selectedDeltaItems(AbstractProposal $addendum): array
    {
        $items = (new ProposalLineItemRepository())->findByProposal($addendum->id);

        $out = [];
        foreach ($items as $pItem) {
            if (!$pItem->isSelected()) {
                continue;
            }

            $role = $pItem->changeRole();
            if ($role !== 'added' && $role !== 'removed') {
                continue;
            }

            if ($pItem->isBlank()) {
                continue;
            }

            $out[] = [$pItem, $role];
        }

        return $out;
    }

    /**
     * Record a change order entry on an affected invoice.
     */
    private static function recordChangeOrder(
        Invoice $invoice,
        ?object $client,
        string $message
    ): void {
        ActivityLog::recordClient(
            $invoice,
            InvoiceActivityLog::ACTION_CHANGE_ORDER,
            $message,
            $client->id ?? null,
            ['links' => InvoiceService::invoiceAndClientLinks($invoice, $client)]
        );
    }

    /**
     * Reference number for a record, falling back to its id.
     */
    private static function ref(object $record): string
    {
        return (string) ($record->reference_number ?? $record->id);
    }

    /**
     * Collect the proposal ids in a chain: the root original plus
     * every addendum under it.
     *
     * @return int[]
     */
    private static function chainProposalIds(AbstractProposal $proposal): array
    {
        $originalId = (int) ($proposal->parent_id ?? $proposal->id);
        $ids        = [$originalId];

        $original = self::findProposal($originalId);
        if ($original) {
            foreach ($original->addendums() as $addendum) {
                $ids[] = (int) $addendum->id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Find a proposal by ID across all types.
     */
    private static function findProposal(int $id): ?AbstractProposal
    {
        return AbstractProposal::resolveById($id);
    }

    /**
     * Re-template a recurring source from a service plan's line
     * items. Structurally the addendum re-template, but a plan
     * carries plain lines rather than carried/added/removed roles,
     * so it rebuilds directly without the change order routing.
     * Used when an accepted plan attaches to an existing service
     * whose source is still editable.
     */
    public static function retemplateFromPlan(Invoice $source, AbstractProposal $plan): Invoice
    {
        self::replaceAgreementLineItems($source, $plan);
        InvoiceService::recomputeTotals($source);

        return Invoice::find($source->id) ?: $source;
    }

    /**
     * Rebuild an existing invoice's line items to the change order's
     * current agreement (carried-not-removed + added). The main
     * agreement invoice holds only agreement-derived lines, so a
     * wholesale rebuild is safe; a removal becomes an absent line
     * rather than a repeating negative. Links the invoice to the
     * addendum so it lists under it.
     */
    private static function replaceAgreementLineItems(Invoice $invoice, AbstractProposal $proposal): void
    {
        (new InvoiceLineItemRepository())->deleteByInvoice($invoice->id);

        self::importProposalLineItems($invoice, $proposal);

        $invoice->proposal_id = $proposal->id;
        $invoice->save();
    }

    /**
     * Import a change order's bare delta into a fresh invoice:
     * added lines as authored, removed lines as flat negative
     * credit lines. Used for the separate paid-net-positive
     * invoice, whose lines net to the positive delta.
     */
    private static function importDeltaLineItems(Invoice $invoice, AbstractProposal $proposal): void
    {
        $sort = 0;
        foreach (self::selectedDeltaItems($proposal) as [$pItem, $role]) {
            $item = new InvoiceLineItem();
            $item->invoice_id         = $invoice->id;
            $item->title              = $pItem->title;
            $item->description        = $pItem->description;
            $item->sort_order         = $sort++;
            $item->source_proposal_id = $proposal->id;

            if ($role === 'removed') {
                $item->use_quantity_rate = 0;
                $item->quantity          = null;
                $item->rate              = null;
                $item->amount            = -abs((float) $pItem->computeAmount());
            } else {
                $item->use_quantity_rate = $pItem->use_quantity_rate ? 1 : 0;
                $item->quantity          = $pItem->quantity;
                $item->rate              = $pItem->rate;
                $item->amount            = $pItem->computeAmount();
            }

            $item->copyTaxFrom($pItem);
            $item->save();
        }
    }
}
