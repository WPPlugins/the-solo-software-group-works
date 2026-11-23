<?php
// src/Controllers/Admin/Expenses/BillEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Expenses;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Billing\BooksBillables;
use TSSG\Works\Af\Expenses\AccountOptions;
use TSSG\Works\Af\Expenses\RowData;
use TSSG\Works\Af\Handlers\DocumentPanelHandler;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\BillLine;
use TSSG\Works\Af\Model\ExpenseActivityLog;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\FormatUtils;

/**
 * The bill editor (modules/expenses.md 4), a Works User's: the fields
 * autosave through core's ModelSaveHandler against
 * Bill::editableFields(), the lines through BillLineHandler on
 * x-tssg.document-lines with Qty x rate and Add job per card, and
 * every save posts through the model's own hook. A no-id visit through
 * the signed Add New link creates a draft dated today whose due date
 * follows the vendor's terms once a vendor is chosen; the bill is
 * counted once it has a vendor, a category and an amount. The totals,
 * the actions and the status are regions BillViewRefreshHandler swaps
 * after a payment, a credit or a void (regionData()), and the Posting
 * and Payments and credits panels redraw through DocumentPanelHandler.
 * A bill with payments refuses changes to its lines, dates and tax
 * with the sentence the model holds; a bill behind the lock date is
 * locked whole.
 */
class BillEditController extends AbstractEditController
{
    protected function modelClass(): string
    {
        return Bill::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.expenses.bill-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit bill';
    }

    protected function menuTitle(): string
    {
        return 'New bill';
    }

    protected function menuSlug(): string
    {
        return 'tssg-bill-edit';
    }

    protected function listMenuSlug(): ?string
    {
        return 'tssg-expenses-list';
    }

    protected function resolveBackUrl(AbstractModel $model): ?string
    {
        return admin_url('admin.php?page=tssg-expenses-list&tab=bills');
    }

    /** What a vendor's page may carry into a new bill. */
    protected function prefillParams(): array
    {
        return ['vendor_id'];
    }

    // -- The new bill

    /** Today, or the first open day when today is locked; the due date follows the vendor's terms in the model's own save. */
    protected function afterPrefill(AbstractModel $model): void
    {
        $periods = new PeriodService();
        $today   = current_time('Y-m-d');
        $first   = $periods->firstOpenDay();
        $start   = $periods->booksStartDate();
        if ($start !== null && $start > $first) {
            $first = $start;
        }

        $model->bill_date  = max($today, $first);
        $model->created_by = get_current_user_id();
    }

    // -- The page

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var Bill $model */
        $periods = new PeriodService();
        $lock    = $periods->lockDate();
        $start   = $periods->booksStartDate();
        $latest  = $periods->latestEntryDate();
        $first   = $periods->firstOpenDay();
        if ($start !== null && $start > $first) {
            $first = $start;
        }

        $lines = BillLine::findByBill((int) $model->id);

        return array_merge([
            'isDraft'         => $model->isDraft(),
            'hasDetails'      => $model->isDraft() && $this->hasDetails($model, $lines),
            'isReviewCopy'    => $model->isReviewCopy(),
            'isHeld'          => $model->isHeldForReview(),
            'lines'           => $lines,
            'today'           => current_time('Y-m-d'),
            'firstOpenDay'    => $first,
            'latestDate'      => $latest,
            'booksStart'      => $start ?? '',
            'booksStartLabel' => $start === null ? '' : FormatUtils::date($start),
            // A bill may be dated before the Books start date
            // (modules/setup.md 5): the note says what it then is, or
            // why not while the day before the start date is locked.
            'openingDayLabel' => $start === null ? '' : FormatUtils::date((string) $periods->dayBeforeStart()),
            'openingRefusal'  => $start === null ? '' : (string) $periods->documentDateRefusal((string) $periods->dayBeforeStart(), true),
            'latestLabel'     => FormatUtils::date($latest),
            'lockDateLabel'   => $lock === null ? '' : FormatUtils::date($lock),
            'postingAction'   => DocumentPanelHandler::BILL_POSTING,
            'firstAccountId'  => (int) ($lines[0]->account_id ?? 0),
            'categoryOptions' => AccountOptions::categoryGroups(),
            'currencySymbol'  => FormatUtils::currencySymbol(AfSettings::currency()),
            'activity'        => ExpenseActivityLog::forModel(Bill::class, (int) $model->id),
        ], $this->regionData($model));
    }

    /**
     * What the refreshed regions read, for the page and for
     * BillViewRefreshHandler: the totals as labels, the status with
     * the Bills tab's mark for a bill from before the Books start
     * date, what the actions may do, each with the sentence that says
     * why not, and the Related panel (modules/expenses.md 4).
     *
     * @return array<string, mixed>
     */
    public function regionData(Bill $bill): array
    {
        $code        = $bill->currency();
        $isDraft     = $bill->isDraft();
        $isVoid      = $bill->isVoid();
        $paymentsNote = $bill->paymentsRefusal(true);
        $lockNote    = $bill->lockRefusal();
        $balance     = $bill->balanceDue();

        $payHint = '';
        if ($isDraft) {
            $payHint = 'Finish the bill first.';
        } elseif ($isVoid) {
            $payHint = 'A void bill takes no payment.';
        } elseif ($balance->isZero() || $balance->isNegative()) {
            $payHint = 'Nothing is owed on this bill.';
        }

        $voidHint = '';
        if (!Access::can(Access::CAP_FEATURES)) {
            $voidHint = 'A Works Manager voids a bill.';
        } elseif ($isDraft) {
            $voidHint = 'Finish the bill first.';
        } elseif ($isVoid) {
            $voidHint = 'Already void.';
        } else {
            $voidHint = $bill->paymentsRefusal() ?? $lockNote ?? '';
        }

        return [
            'totals' => [
                'subtotal' => FormatUtils::currency($bill->subtotal()->toDecimal(), $code),
                'tax'      => FormatUtils::currency($bill->taxAmount()->toDecimal(), $code),
                'total'    => FormatUtils::currency($bill->total()->toDecimal(), $code),
                'paid'     => FormatUtils::currency($bill->amountPaid()->toDecimal(), $code),
                'credits'  => FormatUtils::currency($bill->creditsApplied()->toDecimal(), $code),
                'balance'  => FormatUtils::currency($balance->toDecimal(), $code),
            ],
            'status'        => (string) ($bill->status ?? ''),
            'statusLabel'   => $bill->statusLabel(),
            'fromBefore'    => RowData::fromBeforeStart($bill),
            'isVoid'        => $isVoid,
            'isLocked'      => $lockNote !== null || $isVoid,
            'lockNote'      => $lockNote ?? '',
            'paymentsNote'  => $paymentsNote ?? '',
            'linesLocked'   => $lockNote !== null || $isVoid || $paymentsNote !== null,
            'canPay'        => $payHint === '',
            'payHint'       => $payHint,
            'canCredit'     => $bill->isOutstanding() && $lockNote === null,
            'creditHint'    => $isDraft ? 'Finish the bill first.' : ($bill->isOutstanding() ? '' : 'A credit goes against an open bill.'),
            'canVoid'       => $voidHint === '',
            'voidHint'      => $voidHint,
            'canVoidMoney'  => Access::can(Access::CAP_FEATURES),
            'balanceRaw'    => $balance->toDecimal(),
            'title'         => $bill->displayTitle(),
            'dueDate'       => (string) ($bill->due_date ?? ''),
            'isDraftNow'    => $isDraft,
            'related'       => $this->related($bill, BillLine::findByBill((int) $bill->id)),
        ];
    }

    /**
     * The Related panel: the vendor, linking to its page, and the jobs
     * the lines are for as the CRM names them.
     *
     * @param BillLine[] $lines
     * @return array{vendor: string, vendorUrl: string, jobs: list<string>}
     */
    private function related(Bill $model, array $lines): array
    {
        $vendorId = (int) ($model->vendor_id ?? 0);
        $jobs     = [];
        foreach ($lines as $line) {
            $label = RowData::jobLabel((int) ($line->client_ref ?? 0), (int) ($line->job_ref ?? 0));
            if ($label !== '' && !in_array($label, $jobs, true)) {
                $jobs[] = $label;
            }
        }

        $invoices = [];
        foreach ($lines as $line) {
            $ref = (int) ($line->billed_line_ref ?? 0);
            if ($ref > 0 && !isset($invoices[$ref])) {
                $invoices[$ref] = [
                    'label' => BooksBillables::reference($ref) ?: 'An invoice',
                    'url'   => BooksBillables::invoiceUrl($ref),
                ];
            }
        }

        return [
            'vendor'    => $vendorId > 0 ? RowData::vendorName($vendorId) : '',
            'vendorUrl' => $vendorId > 0 ? admin_url('admin.php?page=tssg-vendor-edit&id=' . $vendorId) : '',
            'jobs'      => $jobs,
            'invoices'  => array_values($invoices),
        ];
    }

    /** True when a draft carries anything beyond its defaults, which is when leaving it unfinished loses work. */
    private function hasDetails(Bill $model, array $lines): bool
    {
        if (!empty($model->vendor_id) || trim((string) ($model->vendor_invoice_no ?? '')) !== '' || trim((string) ($model->memo ?? '')) !== '') {
            return true;
        }
        if (!$model->taxAmount()->isZero()) {
            return true;
        }
        foreach ($lines as $line) {
            if ((int) ($line->account_id ?? 0) > 0 || !$line->amount($model->currency())->isZero() || trim((string) ($line->description ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }
}
