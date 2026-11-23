<?php
// src/Handlers/BillViewRefreshHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Controllers\Admin\Expenses\BillEditController;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Handlers\AbstractAjaxHandler;

/**
 * The bill editor's region refresh (modules/expenses.md 6; REFRESH.md,
 * the region pattern): after a payment, a credit, an Apply or a void
 * the page asks once and swaps the totals, the actions, the status and
 * the Related panel in place, each rendered from
 * BillEditController::regionData(); the
 * answer also carries the due date and the title, which the page
 * writes into the field and the header. The panels marked
 * data-panel-refresh redraw on the tssg:view-refreshed that follows.
 */
final class BillViewRefreshHandler extends AbstractAjaxHandler
{
    public const ACTION = 'tssg_af_bill_view_refresh';

    protected static function nonceAction(): string
    {
        return self::ACTION;
    }

    protected static function actions(): array
    {
        return [self::ACTION => 'refresh'];
    }

    /** POST: bill_id. */
    public static function refresh(): array
    {
        $bill = self::requireModel(Bill::class, 'bill_id');
        $data = array_merge(['model' => $bill], (new BillEditController())->regionData($bill));

        return [
            'regions' => [
                '#tssg-region-bill-totals'  => tssg_works_render_view('admin.modules.expenses.partials.bill-totals', $data),
                '#tssg-region-bill-actions' => tssg_works_render_view('admin.modules.expenses.partials.bill-actions', $data),
                '#tssg-region-bill-status'  => tssg_works_render_view('admin.modules.expenses.partials.bill-status', $data),
                '#tssg-region-bill-related' => tssg_works_render_view('admin.modules.expenses.partials.bill-related', $data),
            ],
            'fields'  => [
                'due_date' => $data['dueDate'],
                'title'    => $data['title'],
                'is_draft' => $data['isDraftNow'],
                'status'   => $data['status'],
            ],
        ];
    }
}
