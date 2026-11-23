<?php
// src/Controllers/Admin/Ledger/JournalEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractController;
use TSSG\Works\Utils\FormatUtils;

/**
 * The manual journal entry (modules/ledger.md 4), the one Books screen
 * whose primary action is a button: the draft is held in the browser
 * and posted whole through JournalEntryHandler, so nothing is written
 * until Post. It stands on AbstractController rather than the edit
 * base, whose first visit would write a draft row, and draws its page
 * as the credit note view does, by hand on the admin layout. A Works
 * Manager opens it (CAP_FEATURES); the Add New menu reaches it through
 * the signed link every Add New carries, which this page never reads.
 */
class JournalEditController extends AbstractController
{
    protected function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    protected function modelClass(): string
    {
        return JournalEntry::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.ledger.journal-edit';
    }

    protected function pageTitle(): string
    {
        return 'New Journal Entry';
    }

    protected function menuTitle(): string
    {
        return 'New Journal Entry';
    }

    protected function menuSlug(): string
    {
        return 'tssg-journal-edit';
    }

    public function render(): void
    {
        // The page is registered under this capability and core
        // refuses the request before this runs; the check is restated
        // here, where the page is drawn.
        if (!current_user_can($this->capability())) {
            wp_die('You do not have permission to access this page.', 'Access denied', ['response' => 403]);
        }

        $periods  = new PeriodService();
        $query    = new LedgerQuery();
        $lock     = $periods->lockDate();
        $start    = $periods->booksStartDate();
        $today    = current_time('Y-m-d');
        $latest   = $periods->latestEntryDate();

        // The earliest date the editor offers: the first open day, or
        // the Books start date when that is later (JournalService
        // refuses a manual entry before it).
        $firstDay = $periods->firstOpenDay();
        if ($start !== null && $start > $firstDay) {
            $firstDay = $start;
        }

        tssg_works_display_view($this->viewPath(), [
            'pageTitle'       => $this->pageTitle(),
            'listUrl'         => admin_url('admin.php?page=tssg-accounting&tab=journal'),
            'defaultDate'     => max($today, $firstDay),
            'firstOpenDay'    => $firstDay,
            'latestDate'      => $latest,
            'today'           => $today,
            'booksStart'      => $start ?? '',
            'booksStartLabel' => $start === null ? '' : FormatUtils::date($start),
            'latestLabel'     => FormatUtils::date($latest),
            'lockDateLabel'   => $lock === null ? '' : FormatUtils::date($lock),
            'currency'        => $query->currency(),
            'currencySymbol'  => FormatUtils::currencySymbol($query->currency()),
            'accountGroups'   => $this->accountGroups(),
            'canAddAccount'   => Access::can(Access::CAP_ADMIN),
            'subtypesJson'    => wp_json_encode(Account::subtypeLabels()),
            'typeLabelsJson'  => wp_json_encode(Account::TYPE_LABELS),
            'typeNounsJson'   => wp_json_encode(Account::TYPE_NOUNS),
            'flashNotice'     => $this->resolveFlashNotice(),
        ]);
    }

    /**
     * The live chart as the line's select offers it: one group per
     * type in LEDGER.md 1.1 order, accounts by name, a sub-account
     * named under its parent.
     *
     * @return array<string, array<int, string>>
     */
    private function accountGroups(): array
    {
        $byId = [];
        foreach ((new AccountRepository())->findLive() as $account) {
            $byId[(int) $account->id] = $account;
        }

        $groups = [];
        foreach (Account::TYPE_LABELS as $type => $label) {
            foreach ($byId as $id => $account) {
                if ((string) $account->type !== $type) {
                    continue;
                }
                $parent = (int) ($account->parent_id ?? 0);
                $name   = (string) $account->name;
                if ($parent > 0 && isset($byId[$parent])) {
                    $name = $byId[$parent]->name . ' / ' . $name;
                }
                $groups[$label][$id] = $name;
            }
            if (isset($groups[$label])) {
                asort($groups[$label], SORT_NATURAL | SORT_FLAG_CASE);
            }
        }

        return $groups;
    }
}
