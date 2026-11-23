<?php
// src/Controllers/Admin/Ledger/AccountEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Reports\GeneralLedgerReport;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\JournalLineRepository;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Reports\ReportLinks;

/**
 * The account page (modules/ledger.md 4). A Works Admin edits it: the
 * fields autosave through core's ModelSaveHandler against Account's
 * declarations, the type only while no line has posted, Archive and
 * Restore are AccountHandler's actions in the sidebar, and the parent
 * picker creates an account in place through the quick-add modal. A
 * Works Manager, who opens Accounting and its chart, opens the page
 * read-only (the layout's locked state over the fields; balance,
 * recent lines and activity in the sidebar), since the chart's rows
 * link here for everyone; every write stays behind the admin tier
 * (modelCaps(), AccountHandler). A no-id visit through the signed Add
 * New link creates a draft with the type the chart's group foot
 * passed (and whatever the quick-add modal's More options typed); the
 * account joins the chart when it has a name, which is when its
 * creation is recorded, and an unnamed draft is purged after a day.
 * Nothing on the chart is trashed, so the header carries no trash
 * action.
 */
class AccountEditController extends AbstractEditController
{
    protected function modelClass(): string
    {
        return Account::class;
    }

    /** The page opens at the features tier, read-only below the admin tier (modules/ledger.md 11). */
    protected function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.ledger.account-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit account';
    }

    protected function menuTitle(): string
    {
        return 'New account';
    }

    protected function menuSlug(): string
    {
        return 'tssg-account-edit';
    }

    protected function listMenuSlug(): ?string
    {
        return 'tssg-accounting';
    }

    protected function resolveBackUrl(AbstractModel $model): ?string
    {
        return admin_url('admin.php?page=tssg-accounting&tab=accounts');
    }

    /** The type from the chart's group foot, and what the quick-add modal's More options carries. */
    protected function prefillParams(): array
    {
        return ['type', 'subtype', 'name', 'code'];
    }

    // -- The new account

    /** Only a Works Admin creates an account; a Manager who follows a minted link is refused before the draft is written. */
    protected function newModel(array $prefill): AbstractModel
    {
        if (!Access::can(Access::CAP_ADMIN)) {
            wp_die('Only a Works Admin adds accounts to the chart.', 'Access denied', ['response' => 403]);
        }

        return parent::newModel($prefill);
    }

    /**
     * A type the chart knows, else an expense, with a subtype of the
     * type (the one passed when it fits, else the type's first). The
     * name stays empty: the page shows a hint, and the first save that
     * names the account promotes the draft.
     */
    protected function afterPrefill(AbstractModel $model): void
    {
        $type = (string) ($model->type ?? '');
        if (!isset(Account::SUBTYPES[$type])) {
            $type = Account::TYPE_EXPENSE;
        }

        $subtype = (string) ($model->subtype ?? '');
        if (!in_array($subtype, Account::SUBTYPES[$type], true)) {
            $subtype = Account::SUBTYPES[$type][0];
        }

        // A code the quick-add modal carried here is dropped when
        // another account holds it, so the draft never starts with a
        // duplicate the autosave would have refused.
        $code = trim((string) ($model->code ?? ''));
        if ($code !== '' && (new AccountRepository())->findByCode($code) instanceof Account) {
            $code = '';
        }

        $model->type    = $type;
        $model->subtype = $subtype;
        $model->name    = trim((string) ($model->name ?? ''));
        $model->code    = $code !== '' ? $code : null;
    }

    // -- The page

    /** Done only: an account is archived from its sidebar, never trashed. */
    protected function getHeaderActions(AbstractModel $model, bool $isDeleted): array
    {
        return $this->doneAction($model);
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var Account $model */
        $query    = new LedgerQuery();
        $accounts = new AccountRepository();
        $hasLines = $model->hasLines();
        $type     = (string) $model->type;
        $canEdit  = Access::can(Access::CAP_ADMIN);

        return [
            'canEdit'        => $canEdit,
            'isDraft'        => $model->isDraft(),
            'hasDetails'     => $model->isDraft() && $this->hasDetails($model),
            'parentAddNew'   => $canEdit ? [['label' => 'New ' . Account::typeNounFor($type) . ' account', 'event' => 'account']] : [],
            'subtypesJson'   => wp_json_encode(Account::subtypeLabels()),
            'typeLabelsJson' => wp_json_encode(Account::TYPE_LABELS),
            'typeNounsJson'  => wp_json_encode(Account::TYPE_NOUNS),
            'hasLines'       => $hasLines,
            'lineCount'      => (new JournalLineRepository())->countForAccount((int) $model->id),
            'typeOptions'    => Account::TYPE_LABELS,
            'subtypeOptions' => Account::subtypeLabels()[$type] ?? [],
            'subtypesJson'   => wp_json_encode(Account::subtypeLabels()),
            'parentOptions'  => $this->parentOptions($accounts, $model)[$type] ?? [],
            'parentsJson'    => wp_json_encode($this->parentOptions($accounts, $model)),
            'balance'        => $query->format($query->balanceOf($model)),
            'familyBalance'  => $query->hasSubAccounts($model) ? $query->format($query->familyBalanceOf($model)) : '',
            'recentLines'    => $query->recentLines((int) $model->id, 10),
            'activity'       => LedgerActivityLog::forModel(Account::class, (int) $model->id),
            'canArchive'     => $canEdit && !$model->isSystem() && !$model->isArchived(),
            'canRestore'     => $canEdit && $model->isArchived(),
            'isLocked'       => $model->isArchived() || !$canEdit,
            'typeHint'       => $model->isSystem() ? 'Fixed: the books post to this system account by its place in the chart.' : ($hasLines ? 'Fixed: lines have posted to this account.' : 'Where the account reports. It is fixed once a line posts.'),
            // The Customer Deposits account lists the deposits no live
            // invoice uses (Unapplied deposits); null on any other.
            'unappliedDeposits' => (string) $model->system_key === SystemAccounts::CUSTOMER_DEPOSITS
                ? $query->unappliedDeposits()
                : null,
            // The account's General Ledger for the fiscal year, once it has a line to show.
            'ledgerReportUrl'   => $hasLines ? ReportLinks::url(GeneralLedgerReport::class, ['account' => (int) $model->id, 'range' => 'this_fiscal_year']) : '',
        ];
    }

    /** True when a draft carries anything beyond the prefilled type and subtype, which is when leaving it unnamed loses work. */
    private function hasDetails(Account $model): bool
    {
        return trim((string) ($model->code ?? '')) !== ''
            || trim((string) ($model->description ?? '')) !== ''
            || trim((string) ($model->tax_line ?? '')) !== ''
            || !empty($model->parent_id)
            || !empty($model->is_contra);
    }

    /**
     * The accounts that may be a parent, by type: live, at the top
     * level, and not this account. Keyed by type so the page can
     * swap the list when the type changes.
     *
     * @return array<string, array<int, string>>
     */
    private function parentOptions(AccountRepository $accounts, Account $model): array
    {
        static $options = null;

        if ($options !== null) {
            return $options;
        }

        $options = [];
        foreach ($accounts->findLive() as $account) {
            if (!empty($account->parent_id) || (int) $account->id === (int) $model->id) {
                continue;
            }
            $options[(string) $account->type][(int) $account->id] = (string) $account->name;
        }

        return $options;
    }
}
