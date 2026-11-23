<?php
// src/Controllers/Admin/Expenses/ExpenseEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Expenses;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Billing\BooksBillables;
use TSSG\Works\Af\Expenses\AccountOptions;
use TSSG\Works\Af\Expenses\PartyJobs;
use TSSG\Works\Af\Expenses\RowData;
use TSSG\Works\Af\Handlers\DocumentPanelHandler;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\ExpenseActivityLog;
use TSSG\Works\Af\Model\ExpenseLine;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\Party;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;

/**
 * The expense editor (modules/expenses.md 4), a Works User's: the
 * fields autosave through core's ModelSaveHandler against
 * Expense::editableFields(), the lines through ExpenseLineHandler on
 * x-tssg.document-lines, and every save posts through the model's own
 * hook. A no-id visit through the signed Add New link creates a draft
 * dated today with one empty card, Paid by Business account and the
 * person's last Paid from account, or the one paying account the chart
 * has (the first card is asked for by the page, since a blank line is
 * pruned on every read); the expense is
 * counted once it has an amount and a category, and a draft with
 * details and neither shows the warning and holds Done. Paid by offers
 * the three choices, A team member opening the Team member select
 * whose person is paid back through their staff vendor (round C). The
 * date carries the ledger's rules for books-dates.js; the Posting
 * panel reads the entry behind the expense and redraws after each
 * save.
 */
class ExpenseEditController extends AbstractEditController
{
    protected function modelClass(): string
    {
        return Expense::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.expenses.expense-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit expense';
    }

    protected function menuTitle(): string
    {
        return 'New expense';
    }

    protected function menuSlug(): string
    {
        return 'tssg-expense-edit';
    }

    protected function listMenuSlug(): ?string
    {
        return 'tssg-expenses-list';
    }

    /** What a job's or a vendor's page may carry into a new expense. */
    protected function prefillParams(): array
    {
        return ['vendor_id', 'client_ref', 'job_ref'];
    }

    // -- The new expense

    /**
     * Today (or the first open day when today is locked), Business
     * account, the person's last Paid from account while it is still
     * one that pays or else the one paying account the chart has
     * (AccountOptions::defaultPayingAccount()), the default markup and
     * the source.
     */
    protected function afterPrefill(AbstractModel $model): void
    {
        $periods = new PeriodService();
        $today   = current_time('Y-m-d');
        $first   = $periods->firstOpenDay();
        $start   = $periods->booksStartDate();
        if ($start !== null && $start > $first) {
            $first = $start;
        }

        $markup = trim(Settings::string(AfSettings::BILLABLE_MARKUP_PERCENT, ''));

        $model->expense_date         = max($today, $first);
        $model->paid_by              = Expense::PAID_BY_ACCOUNT;
        $model->paid_from_account_id = AccountOptions::defaultPayingAccount(get_current_user_id());
        $model->markup_percent       = $markup === '' ? null : $markup;
        $model->source               = Expense::SOURCE_MANUAL;
        $model->created_by           = get_current_user_id();
    }

    // -- The page

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var Expense $model */
        $periods = new PeriodService();
        $lock    = $periods->lockDate();
        $start   = $periods->booksStartDate();
        $latest  = $periods->latestEntryDate();
        $first   = $periods->firstOpenDay();
        if ($start !== null && $start > $first) {
            $first = $start;
        }

        $lines    = ExpenseLine::findByExpense((int) $model->id);
        $client   = (int) ($model->client_ref ?? 0);
        $job      = (int) ($model->job_ref ?? 0);
        $vendorId = (int) ($model->vendor_id ?? 0);
        $payee    = trim((string) ($model->payee ?? ''));

        RowData::primeExpenses([$model]);

        return [
            'isDraft'         => $model->isDraft(),
            'hasDetails'      => $model->isDraft() && $this->hasDetails($model, $lines),
            'isLocked'        => $model->lockRefusal() !== null,
            'lockNote'        => $model->lockRefusal() ?? '',
            'reconciledNote'  => $this->reconciledNote($model),
            'lines'           => $lines,
            'today'           => current_time('Y-m-d'),
            'firstOpenDay'    => $first,
            'latestDate'      => $latest,
            'booksStart'      => $start ?? '',
            'booksStartLabel' => $start === null ? '' : FormatUtils::date($start),
            'latestLabel'     => FormatUtils::date($latest),
            'lockDateLabel'   => $lock === null ? '' : FormatUtils::date($lock),
            'showPayee'       => $vendorId <= 0 && $payee !== '',
            'paidByOptions'   => Expense::PAID_BY_LABELS,
            'paysFromAccount' => (string) ($model->paid_by ?? Expense::PAID_BY_ACCOUNT) === Expense::PAID_BY_ACCOUNT,
            'paysByStaff'     => (string) ($model->paid_by ?? '') === Expense::PAID_BY_STAFF,
            'staffOptions'    => UserSettings::fieldUserOptions((int) ($model->paid_by_user_id ?? 0)),
            'payingAccounts'  => AccountOptions::payingAccountGroups(),
            'paidFromUnset'   => (int) ($model->paid_from_account_id ?? 0) <= 0,
            'methodOptions'   => Expense::METHOD_LABELS,
            'clientOptions'   => $this->clientOptions($client),
            'jobOptions'      => $this->jobOptions($client),
            'hasParty'        => $client > 0 || $job > 0,
            'isBilled'        => $model->isBilled(),
            'billedNote'      => $model->isBilled() ? BooksBillables::lockNote((int) $model->billed_line_ref) : '',
            'isReviewCopy'    => $model->isReviewCopy(),
            'isHeld'          => $model->isHeldForReview(),
            'postingAction'   => DocumentPanelHandler::EXPENSE_POSTING,
            'related'         => $this->related($client, $job, (int) ($model->billed_line_ref ?? 0)),
            'activity'        => ExpenseActivityLog::forModel(Expense::class, (int) $model->id),
        ];
    }

    /**
     * The note over an expense whose entry a reconciled statement line
     * names: what stays and who reopens, '' while none does
     * (PostableDocument::reconciledRefusal() is the refusal a save
     * answers).
     */
    private function reconciledNote(Expense $model): string
    {
        $through = $model->reconciledThrough();

        return $through === null
            ? ''
            : $model->referenceLabel() . ' is on a statement reconciled through ' . $through
                . '. Its date, lines, account, vendor, client and job stay as they are until a Works Manager reopens the reconciliation.';
    }

    /** True when a draft carries anything beyond its defaults, which is when leaving it unfinished loses work. */
    private function hasDetails(Expense $model, array $lines): bool
    {
        foreach (['payee', 'memo'] as $field) {
            if (trim((string) ($model->{$field} ?? '')) !== '') {
                return true;
            }
        }
        if (!empty($model->vendor_id) || !empty($model->client_ref) || !empty($model->job_ref) || !empty($model->billable)) {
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

    /** @return array<int, string> the chosen client as the select's one option */
    private function clientOptions(int $clientRef): array
    {
        if ($clientRef <= 0) {
            return [];
        }

        $party    = Apps::provider(Party::class);
        $snapshot = $party instanceof Party ? $party->find($clientRef) : null;

        return $snapshot !== null ? [$clientRef => $snapshot->displayName] : [];
    }

    /** @return array<int, string> the client's live jobs */
    private function jobOptions(int $clientRef): array
    {
        $options = [];
        foreach ((new PartyJobs())->optionsFor($clientRef) as $option) {
            $options[(int) $option['value']] = (string) $option['label'];
        }

        return $options;
    }

    /**
     * The Related panel: the client, linking to its CRM page, and the
     * job as the CRM names it (the invoice line joins in round E).
     *
     * @return array{client: string, clientUrl: string, job: string}
     */
    private function related(int $clientRef, int $jobRef, int $billedLineRef = 0): array
    {
        $party    = Apps::provider(Party::class);
        $snapshot = $party instanceof Party && $clientRef > 0 ? $party->find($clientRef) : null;

        return [
            'client'     => $snapshot !== null ? $snapshot->displayName : '',
            'clientUrl'  => $snapshot !== null && $party instanceof Party ? $party->adminUrl($clientRef) : '',
            'job'        => RowData::jobLabel($clientRef, $jobRef),
            'invoice'    => $billedLineRef > 0 ? (BooksBillables::reference($billedLineRef) ?: 'An invoice') : '',
            'invoiceUrl' => $billedLineRef > 0 ? BooksBillables::invoiceUrl($billedLineRef) : '',
        ];
    }
}
