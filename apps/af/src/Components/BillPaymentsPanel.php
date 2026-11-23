<?php
// src/Components/BillPaymentsPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Handlers\DocumentPanelHandler;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\BillPayment;
use TSSG\Works\Af\Model\VendorCredit;
use TSSG\Works\Af\Repository\BillPaymentAllocationRepository;
use TSSG\Works\Af\Repository\BillPaymentRepository;
use TSSG\Works\Af\Repository\VendorCreditRepository;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The Payments and credits panel on the bill editor (modules/expenses.md
 * 4): each payment put on the bill with its date, amount, method and
 * reference, each credit with its amount, Void on each for a Works
 * Manager, and, while the bill is open, Apply for the vendor's
 * unapplied payments and available credits. The panel carries core's
 * app panel refresh attributes; DocumentPanelHandler renders it again
 * for that answer.
 */
class BillPaymentsPanel extends Component
{
    public int $billId;
    public bool $outstanding;
    public bool $canVoid;
    public string $balanceRaw;

    /** @var list<array{id: int, reference: string, date: string, amount: string, method: string, note: string}> */
    public array $payments = [];

    /** @var list<array{id: int, reference: string, date: string, amount: string, reason: string}> */
    public array $credits = [];

    /** @var list<array{id: int, reference: string, label: string, amount: string}> the vendor's unapplied payments */
    public array $unapplied = [];

    /** @var list<array{id: int, reference: string, label: string, note: string}> the vendor's available credits; note says how one larger than the balance is split */
    public array $available = [];

    public function __construct(Bill $bill)
    {
        $code     = $bill->currency();
        $balance  = $bill->balanceDue();
        $vendorId = (int) ($bill->vendor_id ?? 0);

        $this->billId      = (int) $bill->id;
        $this->outstanding = $bill->isOutstanding();
        $this->canVoid     = Access::can(Access::CAP_FEATURES);
        $this->balanceRaw  = $balance->toDecimal();

        foreach ((new BillPaymentAllocationRepository())->findByBill((int) $bill->id) as $allocation) {
            $payment = BillPayment::find((int) $allocation->payment_id);
            if (!$payment instanceof BillPayment || $payment->isVoided()) {
                continue;
            }
            $this->payments[] = [
                'id'        => (int) $payment->id,
                'reference' => $payment->referenceLabel(),
                'date'      => FormatUtils::date((string) $payment->paid_on),
                'amount'    => FormatUtils::currency(Money::fromDecimal((string) ($allocation->amount ?? '0'), $code)->toDecimal(), $code),
                'method'    => $payment->methodLabel(),
                'note'      => trim((string) ($payment->reference_note ?? '')),
            ];
        }

        foreach ((new VendorCreditRepository())->findAppliedToBill((int) $bill->id) as $credit) {
            if ($credit->isVoided()) {
                continue;
            }
            $this->credits[] = [
                'id'        => (int) $credit->id,
                'reference' => $credit->referenceLabel(),
                'date'      => FormatUtils::date((string) $credit->credit_date),
                'amount'    => FormatUtils::currency($credit->amount()->toDecimal(), $code),
                'reason'    => trim((string) ($credit->reason ?? '')),
            ];
        }

        if ($this->outstanding && $vendorId > 0) {
            foreach ((new BillPaymentRepository())->findUnappliedByVendor($vendorId) as $payment) {
                $apply = $payment->unapplied()->compare($balance) > 0 ? $balance : $payment->unapplied();
                $this->unapplied[] = [
                    'id'        => (int) $payment->id,
                    'reference' => $payment->referenceLabel(),
                    'label'     => $payment->referenceLabel() . ', ' . FormatUtils::currency($payment->unapplied()->toDecimal(), $code) . ' unapplied',
                    'amount'    => $apply->toDecimal(),
                ];
            }
            foreach ((new VendorCreditRepository())->findAvailableByVendor($vendorId) as $credit) {
                // A credit that is more than the bill owes is split
                // when it is applied (BillService::applyCredit()).
                $over = $credit->amount()->compare($balance) > 0;

                $this->available[] = [
                    'id'        => (int) $credit->id,
                    'reference' => $credit->referenceLabel(),
                    'label'     => $credit->referenceLabel() . ', ' . FormatUtils::currency($credit->amount()->toDecimal(), $code),
                    'note'      => $over
                        ? 'This bill takes ' . FormatUtils::currency($balance->toDecimal(), $code) . '. '
                            . FormatUtils::currency($credit->amount()->minus($balance)->toDecimal(), $code) . ' stays with the vendor.'
                        : '',
                ];
            }
        }
    }

    public function shouldRender(): bool
    {
        return $this->billId > 0 && Access::hasApp('af');
    }

    public function refreshAction(): string
    {
        return DocumentPanelHandler::BILL_PAYMENTS;
    }

    public function render(): string
    {
        return 'admin.components.bill-payments-panel';
    }
}
