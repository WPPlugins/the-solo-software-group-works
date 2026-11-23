<?php
// src/Handlers/InvoiceViewRefreshHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Controllers\Admin\Invoice\InvoiceEditController;
use TSSG\Works\Crm\Components\PaymentHistory;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Crm\Handlers\CreditNoteHandler;
use TSSG\Works\Handlers\AbstractAjaxHandler;

/**
 * Rebuilds the invoice edit page regions that money operations
 * (record payment, refund, credit note) change, so those flows
 * update the page in place instead of triggering a full reload.
 *
 * Returns a { regions: { selector: html } } map consumed by
 * TSSGViewRefresh. Region data comes from
 * InvoiceEditController::regionData() so the in-place refresh
 * and the full-page render share a single builder.
 *
 * Only the money-state-sensitive subset of the actions panel is
 * refreshed (#tssg-region-actions-dynamic). Stable widgets in the
 * panel (Preview, Save as Preset, Send Notifier, Schedule Meeting)
 * keep their bindings. The related records panel is refreshed because
 * refunding a credit changes its status there.
 *
 * The modal sub-regions (#tssg-apply-credit-select,
 * #tssg-apply-deposit-select and #tssg-region-refund-credit) are
 * here for the same reason: their
 * modals are rendered once with the page and must keep their
 * bindings, while what they show depends on money state that only
 * exists after an AJAX operation.
 */
final class InvoiceViewRefreshHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_invoice_view_refresh';
    }

    protected static function actions(): array
    {
        return ['tssg_invoice_view_refresh' => 'handle'];
    }

    public static function handle(): array
    {
        /** @var Invoice $invoice */
        $invoice = self::requireModel(Invoice::class, 'invoice_id');

        $data = (new InvoiceEditController())->regionData($invoice);

        return ['regions' => self::buildRegions($invoice, $data)];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private static function buildRegions(Invoice $invoice, array $data): array
    {
        $actionsData = array_merge(['model' => $invoice], $data);
        $history     = new PaymentHistory($invoice);

        return [
            '#tssg-region-info' => tssg_works_render_view(
                'admin.modules.invoice.sections.sidebar.invoice-info',
                [
                    'model'         => $invoice,
                    'unpaidDeposit' => $data['unpaidDeposit'] ?? null,
                ]
            ),

            '#tssg-region-actions-dynamic' => tssg_works_render_view(
                'admin.modules.invoice.sections.sidebar.invoice-actions-dynamic',
                $actionsData
            ),

            '#tssg-region-payment-history' => $history->shouldRender()
                ? tssg_works_render_view(
                    'admin.modules.invoice.sections.sidebar.invoice-payment-history',
                    ['paymentRows' => $history->paymentRows]
                )
                : '',

            '#tssg-region-activity' => tssg_works_render_view(
                'admin.components.activity-panel',
                [
                    'activity'        => $data['activity'] ?? [],
                    'emptyText'       => 'No activity yet',
                    'modelClass'      => get_class($invoice),
                    'modelId'         => (int) $invoice->id,
                    'formatEventDate' => fn(string $d): string => FormatUtils::date($d, 'M j, g:i A'),
                ]
            ),

            '#tssg-region-refund-pending' => tssg_works_render_view(
                'admin.modules.invoice.sections.invoice-refund-pending',
                [
                    'model'             => $invoice,
                    'pendingRefundRows' => $data['pendingRefundRows'] ?? [],
                    'hasStripePayments' => $data['hasStripePayments'] ?? false,
                ]
            ),

            '#tssg-region-overpayment' => tssg_works_render_view(
                'admin.modules.invoice.sections.invoice-overpayment',
                [
                    'model'                     => $invoice,
                    'showOverpaymentBanner'     => $data['showOverpaymentBanner'] ?? false,
                    'overpaymentTotalFormatted' => $data['overpaymentTotalFormatted'] ?? '',
                    'overpaymentRows'           => $data['overpaymentRows'] ?? [],
                ]
            ),

            '#tssg-balance-payment-rows' => tssg_works_render_view(
                'admin.components.balance-payment-rows',
                [
                    'model'             => $invoice,
                    'appliedCredits'    => $data['appliedCredits'] ?? [],
                    'amountRefunded'    => $data['amountRefunded'] ?? 0.0,
                    'reopeningRefunds'  => $data['reopeningRefunds'] ?? 0.0,
                    'creditOnAccount'   => $data['creditOnAccount'] ?? [],
                    'fmt'            => fn($v): string => FormatUtils::currency($v ?? 0),
                    'isEdit'         => fn(): bool => true,
                ]
            ),

            '#tssg-region-chase' => tssg_works_render_view(
                'admin.modules.invoice.partials.invoice-chase-held',
                [
                    'model'           => $invoice,
                    'chaseHeld'       => $data['chaseHeld'] ?? false,
                    'chaseCreditLine' => $data['chaseCreditLine'] ?? '',
                ]
            ),

            '#tssg-region-related' => tssg_works_render_view(
                'admin.modules.invoice.sections.sidebar.invoice-related',
                array_merge(['model' => $invoice], $data)
            ),

            // The apply-credit modal ships with the credit-note module;
            // without it there is no select to refresh, and rendering
            // a missing view would fail every payment event.
            '#tssg-apply-credit-select' => class_exists(CreditNoteHandler::class)
                ? tssg_works_render_view(
                    'admin.modules.invoice.sections.modals.apply-credit-options',
                    [
                        'availableCredits' => $data['availableCredits'] ?? [],
                        'creditNotices'    => $data['creditNotices'] ?? [],
                        'onAccountSources' => $data['onAccountSources'] ?? [],
                    ]
                )
                : '',

            // Apply Deposit ships in every build, so its options always
            // render (empty when the invoice cannot take a deposit).
            '#tssg-apply-deposit-select' => tssg_works_render_view(
                'admin.modules.invoice.sections.modals.apply-deposit-options',
                ['applicableDeposits' => $data['applicableDeposits'] ?? []]
            ),

            '#tssg-region-refund-credit' => tssg_works_render_view(
                'admin.partials.refund-credit-disposition',
                ['refundAppliedCredit' => $data['refundAppliedCredit'] ?? null]
            ),
        ];
    }
}
