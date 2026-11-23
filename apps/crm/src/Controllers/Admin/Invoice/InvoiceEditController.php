<?php
// src/Controllers/Admin/Invoice/InvoiceEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Invoice;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Crm\Controllers\Admin\Sidebar\InvoiceSidebarController;
use TSSG\Works\Crm\Traits\HasEditPickerData;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Service\CreditNoteService;
use TSSG\Works\Crm\Service\CreditOnAccountService;
use TSSG\Works\Crm\Service\InvoiceCreationService;
use TSSG\Works\Crm\Service\InvoiceRefundService;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Crm\Service\InvoiceCarryForward;
use TSSG\Works\Crm\Service\InvoiceChaseService;
use TSSG\Works\Crm\Service\ServicePlanService;
use TSSG\Works\Crm\Service\StripeSettlement;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Crm\Components\DueDatePreset;

/**
 * Invoice edit page.
 *
 * Single controller for all invoices. Creates a draft on
 * new, renders the full edit page with details, line items,
 * totals, terms, recurring config, and sidebar.
 */
class InvoiceEditController extends AbstractEditController
{
    use HasEditPickerData;

    protected function modelClass(): string
    {
        return Invoice::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.invoice.invoice-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit Invoice';
    }

    protected function menuTitle(): string
    {
        return 'New Invoice';
    }

    protected function menuSlug(): string
    {
        return 'tssg-invoice-edit';
    }

    protected function listMenuSlug(): ?string
    {
        return 'tssg-invoices-list';
    }

    protected function linkableFields(): array
    {
        return ['client_id', 'proposal_id'];
    }

    /**
     * An operator who paid on the client's behalf returns here from
     * Stripe Checkout with the session id; settle it before the page
     * draws so the totals are already right. Memoized per session id
     * inside StripeSettlement, so preLoad and render ask Stripe once.
     */
    protected function loadModel(int $id): ?AbstractModel
    {
        $model = parent::loadModel($id);

        if ($model instanceof Invoice
            && StripeSettlement::returnRequested()
            && StripeSettlement::reconcileReturn($model, StripeSettlement::returnSessionId())) {
            $model = parent::loadModel($id) ?? $model;
        }

        return $model;
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var Invoice $model */

        if ($model->id) {
            InvoiceService::cleanEmptyLineItems($model->id);
        }

        // Pickers
        $clientOptions   = $this->buildClientOptions();
        $contactOptions  = $this->buildContactOptions($model->client_id);
        $proposalOptions = $this->buildProposalOptions($model->client_id);
        $selfUrl         = $this->selfEditUrl($model);

        // Due date preset (apply default for new drafts)
        if ($model->isDraft() && !$model->due_date && !$model->due_date_preset) {
            $defaultPreset = DueDatePreset::defaultPreset();
            if ($defaultPreset && $model->issue_date) {
                $model->due_date_preset = $defaultPreset;
                $model->due_date = InvoiceCreationService::computeDueDate(
                    $model->issue_date,
                    $defaultPreset
                );
                $model->save();
            }
        }

        $linkedProposal = $this->resolveProposal($model->proposal_id);
        $isCommercial   = $this->isClientCommercial($model->client_id);

        // Terms prefill
        $resolvedTerms = $model->resolvedTerms();
        if (empty(trim($model->terms_override ?? ''))) {
            $model->terms_override = $resolvedTerms;
        }

        return array_merge(
            [
                'statusLabelLower' => strtolower($model->statusLabel()),
                'carriedInto'      => self::carriedIntoData($model),
                'clientOptions'    => $clientOptions,
                'clientAddNew'     => $this->clientAddNewOptions($selfUrl),
                'contactOptions'   => $contactOptions,
                'proposalOptions'  => $proposalOptions,
                'proposalAddNew'   => $this->proposalAddNewOptions(
                    $selfUrl,
                    $model->client_id
                ),
                'proposalEmptyText' => $this->proposalPickerEmptyText(
                    $model->client_id,
                    $proposalOptions
                ),
                'linkedProposal'   => $linkedProposal,
                'resolvedTerms'    => $resolvedTerms,
                'isCommercial'     => $isCommercial,
                'isLocked'         => $model->isTerminal(),
                // The Recurring Billing section's own lock: a paid
                // source's schedule stays open while it bills.
                'billingScheduleLocked' => $model->recurringConfigLocked(),
                'dueDatePreset'    => DueDatePreset::resolvePreset($model),
                'currencySymbol'   => FormatUtils::currencySymbol($model->effectiveCurrency()),
            ],
            $this->buildServiceLinkData($model),
            $this->regionData($model)
        );
    }

    /**
     * Data for the page regions money operations refresh in place
     * (info, actions, payment history, activity, refund banner,
     * balance payment rows, available credits). Shared by the full
     * page render and InvoiceViewRefreshHandler so both stay in
     * sync. Side-effect free: no draft prefill, no save.
     *
     * @return array<string, mixed>
     */
    public function regionData(Invoice $model): array
    {
        $sidebar = new InvoiceSidebarController($model);

        $data = array_merge(
            ['lineItems' => $model->id ? $model->lineItems() : []],
            $this->buildRelatedInvoices($model),
            $this->buildRecurringData($model),
            $this->buildRefundData($model),
            $this->buildCreditData($model),
            $sidebar->getData()
        );

        // Each credit the client already asked for is dropped from the
        // banner rows, so the owner never sees "go refund this" beside
        // "the client already asked you to refund this."
        $data['showOverpaymentBanner'] = !empty($data['overpaymentRows']);

        // An invoice the move brought in: reminders and late fees are
        // held until a person turns them on (INVOICES.md, Reminders
        // held). The notice names the credit its client still holds.
        $data['chaseHeld']       = InvoiceChaseService::holds($model);
        $data['chaseCreditLine'] = $data['chaseHeld'] ? InvoiceChaseService::creditLine($model) : '';

        // Both ride the region so the AJAX refresh of the actions
        // partial draws the same credit-note state as first paint:
        // the buttons when the build carries the module and the
        // license covers it, the lock note when only the build does.
        $data['creditNotesAvailable'] = Access::available(Access::FEATURE_CREDIT_NOTES);
        $data['creditNotesLocked']    = Access::carries(Access::FEATURE_CREDIT_NOTES)
            && !Access::allows(Access::FEATURE_CREDIT_NOTES);

        // Apply Deposit's button and options ride the region too, so a
        // money action that changes what can be applied redraws them.
        $data['applicableDeposits'] = $this->buildApplicableDeposits($model);

        // Cancel Invoice rides the region as well: a payment recorded
        // on the page takes it away. It is final, so it is drawn for
        // the tier that may delete an invoice.
        $data['canCancelInvoice'] = $model->canCancel()
            && current_user_can(Access::deleteCapabilityForModel(Invoice::class));

        return $data;
    }

    /**
     * The deposits Apply Deposit offers here, as display rows: the
     * client's deposits in this invoice's currency, each with its
     * total, its status and the live invoice it is applied to now
     * ('' when none). Empty when the invoice cannot take a deposit.
     *
     * @return list<array{id: int, reference: string, amount: string, status: string, linked_to: string}>
     */
    private function buildApplicableDeposits(Invoice $model): array
    {
        if (!$model->canTakeDeposit()) {
            return [];
        }

        $currency = $model->effectiveCurrency();
        $rows     = [];

        foreach (Invoice::findApplicableDeposits((int) $model->client_id, (int) $model->id) as $row) {
            $deposit = $row['invoice'];
            if ($deposit->effectiveCurrency() !== $currency) {
                continue;
            }

            $rows[] = [
                'id'        => (int) $deposit->id,
                'reference' => (string) $deposit->reference_number,
                'amount'    => FormatUtils::currency((float) $deposit->total, $currency),
                'status'    => $deposit->statusLabel(),
                'linked_to' => $row['linked_to'],
            ];
        }

        return $rows;
    }

    /**
     * Parent invoice, deposit chain, unpaid deposit warning.
     */
    private function buildRelatedInvoices(Invoice $model): array
    {
        $parentInvoice   = $model->parent_invoice_id
            ? Invoice::find($model->parent_invoice_id)
            : null;

        $depositInvoices = $model->id
            ? Invoice::findDepositsForParent($model->id)
            : [];

        $unpaidDeposit = null;
        foreach ($depositInvoices as $dep) {
            if ($dep->isUnpaidDeposit()) {
                $unpaidDeposit = $dep;
                break;
            }
        }

        return [
            'parentInvoice'   => $parentInvoice,
            'depositInvoices' => $depositInvoices,
            'unpaidDeposit'   => $unpaidDeposit,
        ];
    }

    /**
     * Recurring source/children chain.
     */
    private function buildRecurringData(Invoice $model): array
    {
        $recurringSource   = null;
        $recurringChildren = [];

        if (!$model->id) {
            return compact('recurringSource', 'recurringChildren');
        }

        if ($model->isRecurringChild()) {
            $recurringSource   = Invoice::find($model->recurring_source_id);
            $recurringChildren = Invoice::findGeneratedFromSource($model->recurring_source_id);
        } elseif ($model->isRecurring()) {
            $recurringChildren = Invoice::findGeneratedFromSource($model->id);
        }

        return compact('recurringSource', 'recurringChildren');
    }

    /**
     * Refund amounts, stripe payment info, pending requests.
     */
    private function buildRefundData(Invoice $model): array
    {
        $refundableAmount    = 0.0;
        $hasStripePayments   = false;
        $stripeCardDetail    = null;
        $pendingRefundRows   = [];
        $amountRefunded      = 0.0;
        $reopeningRefunds    = 0.0;
        $creditOnAccount     = [];
        $refundAppliedCredit = null;

        if (!$model->id) {
            return compact(
                'refundableAmount', 'hasStripePayments',
                'stripeCardDetail', 'amountRefunded',
                'reopeningRefunds', 'pendingRefundRows',
                'refundAppliedCredit', 'creditOnAccount'
            );
        }

        if ($model->canRefund()) {
            // The same ceiling RefundHandler validates against. Offering
            // the raw cash figure instead put a value in the modal that
            // the handler was certain to reject.
            $refundableAmount  = InvoiceRefundService::refundableCeiling($model);
            $hasStripePayments = !empty(Payment::findStripePayments($model->id));
            $stripeCardDetail  = InvoiceService::resolveStripeCardDetail($model->id);
        }

        // Display shows every refund; the balance math only counts
        // the ones that restored what the client owes.
        $amountRefunded   = Payment::sumRefunds($model->id);
        $reopeningRefunds = Payment::sumReopeningRefunds($model->id);
        $creditOnAccount  = self::creditOnAccountData($model);

        // Credit refunds and general refunds are independent, so more
        // than one request can be open at once and the banner renders
        // each rather than assuming a single row.
        foreach (Payment::findPendingRefunds($model->id) as $pending) {
            $pendingRefundRows[] = [
                'payment' => $pending,
                'credit'  => !empty($pending->refund_credit_note_id)
                    ? CreditNote::find((int) $pending->refund_credit_note_id)
                    : null,
            ];
        }

        // Not gated on canRefund(). The modal renders once with the
        // page, and an invoice is not refundable until a payment lands,
        // which happens over AJAX afterwards. Gating here meant the
        // question was decided before the answer could be yes.
        $refundAppliedCredit = $this->describeAppliedCredit($model);

        return compact(
            'refundableAmount', 'hasStripePayments',
            'stripeCardDetail', 'amountRefunded',
            'reopeningRefunds', 'pendingRefundRows',
            'refundAppliedCredit', 'creditOnAccount'
        );
    }

    /**
     * The totals' Credit on Account row, as the document draws it
     * (InvoiceService::creditRowData()), and what the live balance
     * needs when credit was drawn from the invoice: credit drawn is
     * owed back once the money behind it is gone (INVOICES.md, Credit
     * on Account, Left short).
     *
     * @return array{show: bool, formatted: string, disposition: string, drawn: float, received: float}
     */
    /**
     * The invoice carrying this one's balance, for the banner that
     * says where it went (BILLING_WORKFLOW.md, Carry-forward); null
     * when none does.
     *
     * @return array{reference: string, url: string, amount: string}|null
     */
    private static function carriedIntoData(Invoice $model): ?array
    {
        $carrier = InvoiceCarryForward::carrier($model);
        if ($carrier === null) {
            return null;
        }

        return [
            'reference' => (string) $carrier->reference_number,
            'url'       => admin_url('admin.php?page=tssg-invoice-edit&id=' . (int) $carrier->id),
            'amount'    => FormatUtils::currency((float) $model->carried_forward, $model->effectiveCurrency()),
        ];
    }

    private static function creditOnAccountData(Invoice $model): array
    {
        $rows  = InvoiceService::creditRowData($model, $model->effectiveCurrency());
        $drawn = CreditOnAccountService::drawn($model);

        return [
            'show'        => (bool) $rows['showCreditOnAccount'],
            'formatted'   => (string) $rows['creditOnAccountFormatted'],
            'disposition' => (string) $rows['drawnDisposition'],
            'drawn'       => $drawn,
            'received'    => $drawn > 0 ? CreditOnAccountService::received($model) : 0.0,
        ];
    }

    /**
     * What the refund modal needs to ask about credits this refund
     * touches, or null when there are none.
     *
     * Two kinds qualify, because a refund changes what both are worth:
     * credits applied to this invoice, and credits this invoice issued
     * that are still sitting available on the account. Both used to be
     * settled without asking, which is the behaviour this replaces.
     *
     * The answer is the owner's alone. Where the credit came from is
     * reported as a fact and each option states its own effect;
     * nothing here calls one of them right, because nothing here can
     * know. Keeping the credit is the only non-terminal option, so it
     * is what a blind submit lands on.
     *
     * A goodwill credit is never paid out, so Refund is offered only
     * where one of the credits is the client's money, and the modal
     * names the goodwill ones that Refund will keep.
     *
     * @return array{total: string, refs: string, origin: string, refundable: bool, goodwill: string}|null
     */
    private function describeAppliedCredit(Invoice $model): ?array
    {
        $invoiceId = (int) $model->id;

        $credits = array_merge(
            CreditNote::findByAppliedInvoice($invoiceId),
            CreditNote::findBySourceInvoice($invoiceId, CreditNote::STATUS_AVAILABLE)
        );

        if (empty($credits)) {
            return null;
        }

        $total      = 0.0;
        $refs       = [];
        $goodwill   = [];
        $allSourced = true;

        foreach ($credits as $credit) {
            $total  = round($total + (float) $credit->amount, 2);
            $refs[] = (string) $credit->reference_number;

            if ($credit->isGoodwill()) {
                $goodwill[] = (string) $credit->reference_number;
            }

            if ((int) ($credit->source_invoice_id ?? 0) !== $invoiceId) {
                $allSourced = false;
            }
        }

        return [
            'total'      => FormatUtils::currency($total, $model->effectiveCurrency()),
            'refs'       => implode(', ', $refs),
            'origin'     => $allSourced
                ? 'This invoice issued it.'
                : 'It came from elsewhere on the client\'s account.',
            'refundable' => count($goodwill) < count($credits),
            'goodwill'   => implode(', ', $goodwill),
        ];
    }

    /**
     * Recurring-config gating and the top banner. The recurring
     * config drops its One-time option for a service-linked source.
     * The banner sits at the top of the page: a service-linked
     * source points at the service (skip and stop live there); a
     * recurring child points at its source (manage frequency there).
     * Standalone sources get no banner.
     *
     * @return array<string, mixed>
     */
    private function buildServiceLinkData(Invoice $model): array
    {
        $isServiceLinkedSource = $model->isRecurring() && !empty($model->recurring_service_id);

        $bannerVariant = null;
        $sourceUrl     = '';
        $sourceLabel   = '';
        $serviceUrl    = '';
        $serviceLabel  = '';

        if ($model->isRecurringChild() && $model->recurring_source_id) {
            $bannerVariant = 'child';

            $source      = Invoice::find((int) $model->recurring_source_id);
            $sourceUrl   = admin_url('admin.php?page=tssg-invoice-edit&id=' . (int) $model->recurring_source_id);
            $sourceLabel = $source
                ? ($source->reference_number ?: ('INV-' . $source->id))
                : '';

            [$serviceUrl, $serviceLabel] = self::serviceLink((int) $model->service_id);
        } elseif ($isServiceLinkedSource) {
            [$serviceUrl, $serviceLabel] = self::serviceLink((int) $model->recurring_service_id);
            if ($serviceUrl !== '') {
                $bannerVariant = 'source';
            }
        } elseif (!empty($model->service_id) && !$model->isRecurring()) {
            [$serviceUrl, $serviceLabel] = self::serviceLink((int) $model->service_id);
            if ($serviceUrl !== '') {
                $bannerVariant = 'one-off';
            }
        }

        return [
            'isServiceLinkedSource' => $isServiceLinkedSource,
            'meteredPlanSource'     => $isServiceLinkedSource
                && class_exists(ServicePlanService::class)
                && ServicePlanService::meteredPlanForSource($model) !== null,
            'bannerVariant'         => $bannerVariant,
            'sourceUrl'             => $sourceUrl,
            'sourceLabel'           => $sourceLabel,
            'serviceUrl'            => $serviceUrl,
            'serviceLabel'          => $serviceLabel,
            'showRecurringConfig'   => !$model->isDeposit()
                && !$model->isRecurringChild()
                && $bannerVariant !== 'one-off',
            'recurringAvailable'    => Access::available(Access::FEATURE_RECURRING),
            'recurringLocked'       => Access::carries(Access::FEATURE_RECURRING)
                && !Access::allows(Access::FEATURE_RECURRING),
        ];
    }

    /**
     * Admin link and label for a service, or empty strings when the
     * id is missing or the service is gone.
     *
     * @return array{0: string, 1: string}
     */
    private static function serviceLink(int $serviceId): array
    {
        if ($serviceId <= 0) {
            return ['', ''];
        }

        $service = Service::find($serviceId);
        if (!$service) {
            return ['', ''];
        }

        return [
            admin_url('admin.php?page=tssg-job-service&id=' . $service->id),
            $service->title ?: ($service->reference_number ?: ('Service #' . $service->id)),
        ];
    }

    /**
     * Available and applied credit notes.
     */
    private function buildCreditData(Invoice $model): array
    {
        $availableCredits     = [];
        $appliedCredits       = [];
        $availableCreditTotal = 0.0;
        $overpaymentTotal     = 0.0;
        $overpaymentRows      = [];

        $onAccountSources     = [];

        if ($model->id && $model->client_id) {
            $availableCredits     = CreditNote::findAvailable($model->client_id);
            $appliedCredits       = CreditNote::findByAppliedInvoice($model->id);
            $availableCreditTotal = CreditNote::sumAvailable($model->client_id);

            // Credit on account held on the client's other invoices, for
            // Apply Credit (INVOICES.md, Credit on Account); drawing it
            // issues a credit note, so only where credit notes ship.
            if (Access::carries(Access::FEATURE_CREDIT_NOTES) && (float) ($model->balance_due ?? 0) > 0.004) {
                $onAccountSources = CreditOnAccountService::sourcesFor(
                    (int) $model->client_id,
                    (int) $model->id,
                    $model->effectiveCurrency()
                );
            }
        }

        if ($model->id) {
            $overpaymentTotal = CreditNote::sumSourcedFrom(
                $model->id,
                CreditNote::STATUS_AVAILABLE
            );

            $spokenFor = [];
            foreach (InvoiceRefundService::pendingRefunds($model, true) as $pending) {
                $spokenFor[(int) $pending->refund_credit_note_id] = true;
            }

            // The banner offers Refund on each row, so it lists the
            // credits that are the client's money; a goodwill credit
            // this invoice raised is in the Related Records panel.
            $credits = CreditNote::findRefundableFrom((int) $model->id);

            foreach ($credits as $credit) {
                if (isset($spokenFor[(int) $credit->id])) {
                    continue;
                }

                $overpaymentRows[] = [
                    'id'              => (int) $credit->id,
                    'reference'       => $credit->reference_number,
                    'amountFormatted' => $credit->formattedAmount(),
                    'viewUrl'         => $credit->adminViewUrl(),
                ];
            }
        }

        // What applying a goodwill credit will do where it is more
        // than this invoice owes, said in the Apply Credit window
        // before it is done (CREDIT_NOTES.md, Two kinds of credit).
        $creditNotices = [];
        if (class_exists(CreditNoteService::class)) {
            foreach ($availableCredits as $credit) {
                $notice = CreditNoteService::splitNotice($credit, $model);
                if ($notice !== null) {
                    $creditNotices[(int) $credit->id] = $notice;
                }
            }
        }

        return [
            'availableCredits'          => $availableCredits,
            'creditNotices'             => $creditNotices,
            'onAccountSources'          => $onAccountSources,
            // Credit notes and credit on account together: everything
            // Apply Credit can put on this invoice.
            'applyCreditAvailableFormatted' => FormatUtils::currency(
                $availableCreditTotal + array_sum(array_column($onAccountSources, 'amount')),
                $model->effectiveCurrency()
            ),
            'appliedCredits'            => $appliedCredits,
            'availableCreditTotal'      => $availableCreditTotal,
            'availableCreditFormatted'  => FormatUtils::currency($availableCreditTotal),
            'overpaymentTotal'          => $overpaymentTotal,
            'overpaymentTotalFormatted' => FormatUtils::currency($overpaymentTotal),
            'overpaymentRows'           => $overpaymentRows,
            'sourcedCredits'            => $this->buildSourcedCredits($model),
        ];
    }

    /**
     * Every credit this invoice ever raised, in whatever state, for the
     * always-on sidebar record. The banner only covers the actionable
     * available ones and disappears once they clear, so without this
     * there is no trace on the invoice of where the money went.
     *
     * @return array<int, array<string, string>>
     */
    private function buildSourcedCredits(Invoice $model): array
    {
        if (!$model->id) {
            return [];
        }

        $rows = [];
        foreach (CreditNote::findBySourceInvoice((int) $model->id) as $credit) {
            $rows[] = [
                'reference'       => (string) $credit->reference_number,
                'status'          => (string) $credit->status,
                'statusLabel'     => $credit->statusLabel(),
                'goodwill'        => $credit->isGoodwill(),
                'amountFormatted' => $credit->formattedAmount(),
                'viewUrl'         => $credit->adminViewUrl(),
            ];
        }

        return $rows;
    }
}
