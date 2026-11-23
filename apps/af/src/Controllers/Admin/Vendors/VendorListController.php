<?php
// src/Controllers/Admin/Vendors/VendorListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Vendors;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Controllers\Admin\Taxes\TaxesController;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Model\VendorActivityLog;
use TSSG\Works\Af\Repository\BillRepository;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Af\Vendors\VendorService;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Pagination\PaginatedResult;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * The Vendors list (modules/vendors.md 4): the Clients shape without
 * types, on the full list stack over Vendor. A draft is hidden rather
 * than a view, since an unnamed vendor is nothing, so the view tabs
 * are All and Trash; the Live / Archived toggle, the chart's, switches
 * the archived filter by reload in place of an archived view. The
 * rows are the module's own template (x-tssg.vendor-row), so the name
 * carries its Staff and 1099 badges and the balance reads as the
 * vendor page reads it. The balances and last bill dates of a page
 * are read once each, grouped by vendor, and seeded onto the models
 * before the rows draw (the Journal tab's seed mould).
 *
 * The 1099 pill counts the live vendors marked 1099 contractor and
 * opens the Taxes page's 1099s tab (modules/taxes.md 4), for a Works
 * Manager, whose page that is, and only while any vendor is marked.
 */
class VendorListController extends AbstractListController
{
    protected bool $hasDrafts = false;
    protected bool $hasTrash  = true;

    /** The row template ListHandler renders for paging and search (AfApp::rowTemplates()). */
    public const VENDOR_ROWS = 'admin.modules.vendors.vendor-rows';

    protected function modelClass(): string
    {
        return Vendor::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.vendors.vendor-list';
    }

    protected function pageTitle(): string
    {
        return 'Vendors';
    }

    protected function menuTitle(): string
    {
        return 'All Vendors';
    }

    protected function menuSlug(): string
    {
        return 'tssg-vendors-list';
    }

    protected function defaultSort(): ?SortCriteria
    {
        return new SortCriteria('name', 'ASC');
    }

    /**
     * The 1099 flag and the balance (owed, a subquery on the open
     * bills), and the archived view the toggle carries as
     * ?archived=1, which the repository reads as the Live / Archived
     * switch (modules/vendors.md 4).
     */
    protected function getSupportedFilters(): array
    {
        return [
            'search'          => 'search',
            'is_1099'         => 'is_1099',
            'owed'            => 'owed',
            'has_archived_at' => 'archived',
        ];
    }

    /** The columns as the row template draws them; the balance is a figure read per page, so it never sorts. */
    protected function getColumns(): array
    {
        return [
            ['key' => 'name',       'label' => 'Name'],
            ['key' => 'balance',    'label' => 'Balance',   'align' => 'right', 'sortable' => false],
            ['key' => 'last_bill',  'label' => 'Last bill', 'sortable' => false],
            ['key' => 'terms_days', 'label' => 'Terms'],
        ];
    }

    protected function getEditSlugPrefix(): string
    {
        return 'tssg-vendor-edit';
    }

    protected function getAddNewOptions(): array
    {
        return [
            ['label' => 'Vendor', 'slug' => 'tssg-vendor-edit'],
        ];
    }

    protected function activityPill(): ?array
    {
        return ['label' => 'Activity', 'slug' => 'tssg-vendor-activity'];
    }

    protected function activityLogClass(): ?string
    {
        return VendorActivityLog::class;
    }

    /**
     * 1099, the live vendors marked 1099 contractor, opening the Taxes
     * page's 1099s tab, which lists what each was paid and what a form
     * still needs; then the Activity pill. Drawn above zero and at the
     * tier the Taxes page opens at.
     */
    protected function getLogPills(array $viewCounts): array
    {
        $pills = [];

        if (Access::can(Access::CAP_FEATURES)) {
            $contractors = new FilterCollection();
            $contractors->addRaw('is_1099', '1', '=');
            $count = (new VendorRepository())->countFiltered($contractors);

            if ($count > 0) {
                $pills[] = [
                    'label'      => '1099',
                    'slug'       => TaxesController::SLUG,
                    'count'      => $count,
                    'extraQuery' => 'tab=' . TaxesController::TAB_1099S,
                ];
            }
        }

        return array_merge($pills, parent::getLogPills($viewCounts));
    }

    /**
     * The page's balances and last bill dates in one grouped read
     * each, seeded onto the models so x-tssg.vendor-row makes no query
     * per row, and the toggle's two counts.
     *
     * @return array<string, mixed>
     */
    protected function afterDataLoaded(PaginatedResult $result, array $viewData): array
    {
        $ids   = [];
        $staff = [];
        foreach ($result->items as $vendor) {
            if ($vendor instanceof Vendor && $vendor->id) {
                $ids[] = (int) $vendor->id;
                if ($vendor->isStaff()) {
                    $staff[(int) $vendor->id] = (int) $vendor->user_id;
                }
            }
        }

        if ($ids !== []) {
            Vendor::seedBalances((new VendorService())->balancesFor($ids, $staff));
            Vendor::seedLastBills((new BillRepository())->lastBillDatesByVendors($ids), $ids);
        }

        $repo     = new VendorRepository();
        $archived = $result->filters->has('has_archived_at');

        return [
            'showArchived'  => $archived,
            'liveCount'     => $repo->countLive(),
            'archivedCount' => $repo->countArchived(),
            'rowTemplate'   => self::VENDOR_ROWS,
        ];
    }
}
