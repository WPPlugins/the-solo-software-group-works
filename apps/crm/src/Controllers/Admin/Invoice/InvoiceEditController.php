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
use TSSG\Works\Crm\Service\InvoiceCreationService;
use TSSG\Works\Crm\Service\InvoiceRefundService;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Crm\Service\ServicePlanService;
use TSSG\Works\Crm\Service\StripeSettlement;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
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

        // Tax rate default (new drafts, tax enabled)
        if ($model->isDraft()
            && Settings::bool(SettingKeys::TAX_ENABLED, true)
            && (float) ($model->tax_rate ?? 0) == 0.0
        ) {
            $rate = Settings::float(SettingKeys::TAX_RATE);
            if ($rate > 0) {
                $model->tax_rate = $rate;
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

        // Both ride the region so the AJAX refresh of the actions
        // partial draws the same credit-note state as first paint:
        // the buttons when the build carries the module and the
        // license covers it, the lock note when only the build does.
        $data['creditNotesAvailable'] = Access::available(Access::FEATURE_CREDIT_NOTES);
        $data['creditNotesLocked']    = Access::carries(Access::FEATURE_CREDIT_NOTES)
            && !Access::allows(Access::FEATURE_CREDIT_NOTES);

        return $data;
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
            if ($dep->status !== Invoice::STATUS_PAID) {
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
        $refundAppliedCredit = null;

        if (!$model->id) {
            return compact(
                'refundableAmount', 'hasStripePayments',
                'stripeCardDetail', 'amountRefunded',
                'reopeningRefunds', 'pendingRefundRows',
                'refundAppliedCredit'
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
            'refundAppliedCredit'
        );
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
     * @return array{total: string, refs: string, origin: string}|null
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
        $allSourced = true;


        foreach ($credits as $credit) {
            $total  = round($total + (float) $credit->amount, 2);
            $refs[] = (string) $credit->reference_number;

            if ((int) ($credit->source_invoice_id ?? 0) !== $invoiceId) {
                $allSourced = false;
            }
        }

        return [
            'total'  => FormatUtils::currency($total, $model->effectiveCurrency()),
            'refs'   => implode(', ', $refs),
            'origin' => $allSourced
                ? 'This invoice issued it.'
                : 'It came from elsewhere on the client\'s account.',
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

        if ($model->id && $model->client_id) {
            $availableCredits     = CreditNote::findAvailable($model->client_id);
            $appliedCredits       = CreditNote::findByAppliedInvoice($model->id);
            $availableCreditTotal = CreditNote::sumAvailable($model->client_id);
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

            $credits = CreditNote::findBySourceInvoice(
                $model->id,
                CreditNote::STATUS_AVAILABLE
            );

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

        return [
            'availableCredits'          => $availableCredits,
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
                'amountFormatted' => $credit->formattedAmount(),
                'viewUrl'         => $credit->adminViewUrl(),
            ];
        }

        return $rows;
    }
}
