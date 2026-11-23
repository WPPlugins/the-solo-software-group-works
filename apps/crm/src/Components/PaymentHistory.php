<?php
// src/Components/PaymentHistory.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Crm\Repository\ReceiptRepository;
use TSSG\Works\Utils\FormatUtils;

/**
 * Payment history panel for the invoice edit sidebar.
 *
 * Shows a chronological list of completed payments and
 * refunds with receipt links. Pending and failed records
 * are excluded.
 *
 * The component pre-builds $paymentRows with every value
 * already typed and formatted so the blade renders pure
 * markup, no inline PHP, no model method calls.
 *
 * Usage:
 *   <x-tssg.payment-history :invoice="$model" />
 */
class PaymentHistory extends Component
{
    public Invoice $invoice;

    /**
     * Pre-resolved view rows the blade iterates.
     *
     * @var array<int, array{
     *     id: int,
     *     isRefund: bool,
     *     amountDisplay: string,
     *     methodKey: string,
     *     methodLabel: string,
     *     paidAtFormatted: string,
     *     receipt: array{
     *         id: int,
     *         reference: string,
     *         publicUrl: string,
     *     }|null,
     * }>
     */
    public array $paymentRows;

    public function __construct(Invoice $invoice)
    {
        $this->invoice     = $invoice;
        $this->paymentRows = $this->buildRows($invoice);
    }

    public function shouldRender(): bool
    {
        return !empty($this->paymentRows);
    }

    public function render(): string
    {
        return 'admin.modules.invoice.sections.sidebar.invoice-payment-history';
    }

    private function buildRows(Invoice $invoice): array
    {
        if (!$invoice->id) {
            return [];
        }

        $paymentRepo = new PaymentRepository();
        $receiptRepo = new ReceiptRepository();

        // Receipts by payment, not by invoice: a payment consolidation
        // moved here keeps the receipt its first invoice issued.
        $payments    = $paymentRepo->findCompletedByInvoice($invoice->id);
        $allReceipts = $receiptRepo->findByPaymentIds(array_map(static fn($p): int => (int) $p->id, $payments));

        $receiptsByPaymentId = [];
        foreach ($allReceipts as $r) {
            $receiptsByPaymentId[$r->payment_id] = $r;
        }

        $rows = [];
        foreach ($payments as $p) {
            $receipt = $receiptsByPaymentId[$p->id] ?? null;

            $rows[] = [
                'id'              => (int) $p->id,
                'isRefund'        => $p->isRefund(),
                'amountDisplay'   => ($p->isRefund() ? '-' : '') . $p->formattedAmount(),
                'methodKey'       => (string) $p->method,
                'methodLabel'     => $p->methodLabel(),
                'paidAtFormatted' => FormatUtils::date(
                    $p->paid_at ?? $p->created_at,
                    'M j, Y g:i A'
                ),
                'receipt'         => $receipt
                    ? [
                        'id'        => (int) $receipt->id,
                        'reference' => (string) $receipt->reference_number,
                        'publicUrl' => $receipt->publicUrl(),
                    ]
                    : null,
            ];
        }

        return $rows;
    }
}
