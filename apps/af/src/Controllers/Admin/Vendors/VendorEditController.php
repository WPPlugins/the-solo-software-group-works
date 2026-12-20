<?php
// src/Controllers/Admin/Vendors/VendorEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Vendors;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Expenses\AccountOptions;
use TSSG\Works\Af\Expenses\RowData;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\BillPayment;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Model\VendorActivityLog;
use TSSG\Works\Af\Model\VendorAlias;
use TSSG\Works\Af\Model\VendorCredit;
use TSSG\Works\Af\Repository\BillPaymentRepository;
use TSSG\Works\Af\Repository\BillRepository;
use TSSG\Works\Af\Repository\ExpenseRepository;
use TSSG\Works\Af\Repository\VendorCreditRepository;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Components\MailCompose;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Data\Countries;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;

/**
 * The vendor page (modules/vendors.md 4), a Works User's: every field
 * of Vendor::editableFields() autosaves through core's
 * ModelSaveHandler; the tax id has its own actions and is never among
 * them. A no-id visit through the signed Add New link creates a draft
 * (the quick-add modal's More options carries the typed name); the
 * vendor joins the list when it has a name, and an unnamed draft is
 * purged after a day, so the page shows the account page's warning
 * once details are saved without one. The sidebar reads the balance,
 * the five open bills nearest their due date, the five latest
 * payments and credits and the five latest expenses paid to the
 * vendor, so the vendor's whole history is a glance down the sidebar;
 * Archive and
 * Restore are VendorHandler's actions, and an
 * archived vendor's page is locked with its sidebar live, as an
 * archived account's is. A staff vendor hides its address and terms
 * behind the one sentence that says what it is. A named vendor's
 * Actions offer Send Email to a person who may send (core's
 * MailCompose::offered(), MAIL.md Part 11, Send Email), beside core's
 * Conversation panel in the sidebar. A staff vendor's page draws
 * neither: a team member's mail is the team's.
 */
class VendorEditController extends AbstractEditController
{
    private const OPEN_BILLS      = 5;
    private const RECENT_PAYMENTS = 5;
    private const RECENT_CREDITS  = 5;
    private const RECENT_EXPENSES = 5;

    protected function modelClass(): string
    {
        return Vendor::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.vendors.vendor-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit vendor';
    }

    protected function menuTitle(): string
    {
        return 'New vendor';
    }

    protected function menuSlug(): string
    {
        return 'tssg-vendor-edit';
    }

    protected function listMenuSlug(): ?string
    {
        return 'tssg-vendors-list';
    }

    /** What the quick-add modal's More options carries. */
    protected function prefillParams(): array
    {
        return ['name'];
    }

    // -- The new vendor

    /** The column defaults, written so the page shows them before the first save; the name stays as typed, or empty. */
    protected function afterPrefill(AbstractModel $model): void
    {
        $model->name       = trim((string) ($model->name ?? ''));
        $model->country    = 'US';
        $model->terms_days = 30;
    }

    // -- The page

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var Vendor $model */
        $bills    = new BillRepository();
        $payments = new BillPaymentRepository();
        $id       = (int) $model->id;
        $isStaff  = $model->isStaff();
        $open     = $bills->countOpenByVendor($id);
        $expenses = $isStaff ? [] : (new ExpenseRepository())->findByVendor($id);
        $fronted  = $isStaff ? count((new ExpenseRepository())->findFrontedByUser((int) $model->user_id)) : 0;

        return [
            'isDraft'         => $model->isDraft(),
            'hasDetails'      => $model->isDraft() && $this->hasDetails($model),
            'isStaff'         => $isStaff,
            'staffNote'       => $isStaff ? 'Team member: ' . UserSettings::displayName((int) $model->user_id) . '. Reimbursed through payments, like any vendor.' : '',
            'isLocked'        => $model->isArchived(),
            'categoryOptions' => AccountOptions::categoryGroups(),
            'countryOptions'  => Countries::all(),
            'taxIdKinds'      => Vendor::TAX_ID_KINDS,
            'aliases'         => $this->aliasRows($id),
            'aliasKinds'      => VendorAlias::MATCH_LABELS,
            'openBills'       => $this->billRows($bills->findNearestDueByVendor($id, self::OPEN_BILLS)),
            'openBillCount'   => $open,
            'billsUrl'        => admin_url('admin.php?page=tssg-expenses-list&tab=bills&vendor_id=' . $id),
            'recentPayments'  => $this->paymentRows(array_slice($payments->findByVendor($id), 0, self::RECENT_PAYMENTS)),
            'recentCredits'   => $this->creditRows(array_slice((new VendorCreditRepository())->findByVendor($id), 0, self::RECENT_CREDITS)),
            'recentExpenses'  => $this->expenseRows(array_slice($expenses, 0, self::RECENT_EXPENSES)),
            'expenseCount'    => count($expenses),
            'expensesUrl'     => admin_url('admin.php?page=tssg-expenses-list&tab=expenses&vendor_id=' . $id),
            'canVoid'         => Access::can(Access::CAP_FEATURES),
            'canPay'          => !$model->isDraft() && !$model->isArchived() && ($open > 0 || $fronted > 0),
            'payHint'         => 'Nothing is owed to ' . $model->displayTitle() . '.',
            'payHelp'         => $isStaff
                ? 'Pay back the expenses they fronted, oldest first, or keep a payment for later.'
                : 'Pay open bills, oldest first, or keep a payment for a later bill.',
            'canArchive'      => !$model->isDraft() && !$model->isArchived(),
            'canRestore'      => $model->isArchived(),
            'activity'        => VendorActivityLog::forModel(Vendor::class, $id),
            'mailOffered'     => !$model->isDraft() && !$isStaff && MailCompose::offered(),
        ];
    }

    /** True when a draft carries anything beyond its name and the column defaults, which is when leaving it unnamed loses work. */
    private function hasDetails(Vendor $model): bool
    {
        foreach (['contact_name', 'email', 'phone', 'website', 'street', 'street_2', 'city', 'state', 'zip', 'account_number', 'notes'] as $field) {
            if (trim((string) ($model->{$field} ?? '')) !== '') {
                return true;
            }
        }

        return !empty($model->default_account_id)
            || !empty($model->is_1099)
            || (int) ($model->terms_days ?? 30) !== 30
            || (string) ($model->country ?? 'US') !== 'US'
            || $model->hasTaxId();
    }

    /**
     * The Also known as rows, formatted for the partial.
     *
     * @return list<array{id: int, pattern: string, match: string, source: string, hits: int, last_hit: string}>
     */
    private function aliasRows(int $vendorId): array
    {
        $rows = [];
        foreach (VendorAlias::findByVendor($vendorId) as $alias) {
            $rows[] = [
                'id'       => (int) $alias->id,
                'pattern'  => (string) $alias->pattern,
                'match'    => $alias->matchKindLabel(),
                'source'   => $alias->sourceLabel(),
                'hits'     => (int) ($alias->hit_count ?? 0),
                'last_hit' => empty($alias->last_hit_at) ? '' : FormatUtils::date((string) $alias->last_hit_at),
            ];
        }

        return $rows;
    }

    /**
     * The Open bills rows: each links to its bill; a due date past
     * today reads in the overdue tone.
     *
     * @param Bill[] $bills
     * @return list<array{url: string, reference: string, due: string, overdue: bool, balance: string}>
     */
    private function billRows(array $bills): array
    {
        $today = current_time('Y-m-d');
        $rows  = [];

        foreach ($bills as $bill) {
            $due    = (string) ($bill->due_date ?? '');
            $rows[] = [
                'url'       => admin_url('admin.php?page=tssg-bill-edit&id=' . (int) $bill->id),
                'reference' => $bill->referenceLabel(),
                'due'       => $due === '' ? '' : 'Due ' . FormatUtils::date($due),
                'overdue'   => $due !== '' && $due < $today,
                'balance'   => FormatUtils::currency($bill->balanceDue()->toDecimal(), $bill->currency()),
            ];
        }

        return $rows;
    }

    /**
     * The credits rows of the Payments and credits panel: each with its
     * date, its amount and where it stands, available for a bill or
     * applied to one; a voided credit stays, marked, since it is
     * history.
     *
     * @param VendorCredit[] $credits
     * @return list<array{id: int, reference: string, date: string, amount: string, state: string, voided: bool}>
     */
    private function creditRows(array $credits): array
    {
        $rows = [];
        foreach ($credits as $credit) {
            $bill   = $credit->applied_bill_id ? Bill::find((int) $credit->applied_bill_id) : null;
            $rows[] = [
                'id'        => (int) $credit->id,
                'reference' => $credit->referenceLabel(),
                'date'      => FormatUtils::date((string) $credit->credit_date),
                'amount'    => FormatUtils::currency($credit->amount()->toDecimal(), $credit->currency()),
                'state'     => $credit->isVoided() ? '' : ($bill instanceof Bill ? 'Applied to ' . $bill->referenceLabel() : 'Available for a bill'),
                'voided'    => $credit->isVoided(),
            ];
        }

        return $rows;
    }

    /**
     * The Expenses rows: each links to its expense, with its date, the
     * one line's category or Split with the count, and the amount.
     *
     * @param Expense[] $expenses
     * @return list<array{url: string, reference: string, date: string, category: string, amount: string}>
     */
    private function expenseRows(array $expenses): array
    {
        $rows = [];
        foreach ($expenses as $expense) {
            $lines  = $expense->lines();
            $rows[] = [
                'url'       => $expense->adminEditUrl(),
                'reference' => $expense->referenceLabel(),
                'date'      => FormatUtils::date((string) $expense->expense_date),
                'category'  => count($lines) > 1 ? 'Split (' . count($lines) . ')' : RowData::accountName((int) ($lines[0]->account_id ?? 0)),
                'amount'    => FormatUtils::currency($expense->total()->toDecimal(), $expense->currency()),
            ];
        }

        return $rows;
    }

    /**
     * The Recent payments rows; a voided payment stays in the list,
     * marked, since it is history.
     *
     * @param BillPayment[] $payments
     * @return list<array{id: int, reference: string, date: string, amount: string, method: string, note: string, voided: bool}>
     */
    private function paymentRows(array $payments): array
    {
        $rows = [];
        foreach ($payments as $payment) {
            $rows[] = [
                'id'        => (int) $payment->id,
                'reference' => $payment->referenceLabel(),
                'date'      => FormatUtils::date((string) $payment->paid_on),
                'amount'    => FormatUtils::currency($payment->amount()->toDecimal(), $payment->currency()),
                'method'    => $payment->methodLabel(),
                'note'      => trim((string) ($payment->reference_note ?? '')),
                'voided'    => $payment->isVoided(),
            ];
        }

        return $rows;
    }
}
