<?php
// src/Handlers/DocumentPanelHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Components\BillPaymentsPanel;
use TSSG\Works\Af\Components\PostingPanel;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Handlers\AbstractAjaxHandler;

/**
 * The editors' sidebar panels drawn again for core's app panel
 * refresh (modules/expenses.md 6; REFRESH.md, App panel pattern): the
 * Posting panel of an expense, a bill and a trip, and the bill's
 * Payments and credits panel, each answered as the whole panel's
 * html, or '' for a person who may not see it. The
 * floor is the field tier, since a Servicer reads their own trip's
 * panel; the expense's and the bill's are raised to the core tier by
 * the dispatched action, and a trip's answers only for a person who
 * may act on the row.
 */
final class DocumentPanelHandler extends AbstractAjaxHandler
{
    public const EXPENSE_POSTING = 'tssg_af_expense_posting_panel';
    public const BILL_POSTING    = 'tssg_af_bill_posting_panel';
    public const TRIP_POSTING    = 'tssg_af_trip_posting_panel';
    public const BILL_PAYMENTS   = 'tssg_af_bill_payments_panel';

    private const CORE_ACTIONS = [self::EXPENSE_POSTING, self::BILL_POSTING, self::BILL_PAYMENTS];

    protected static function nonceAction(): string
    {
        return 'tssg_af_document_panel';
    }

    protected static function actions(): array
    {
        return [
            self::EXPENSE_POSTING => 'expensePosting',
            self::BILL_POSTING    => 'billPosting',
            self::TRIP_POSTING    => 'tripPosting',
            self::BILL_PAYMENTS   => 'billPayments',
        ];
    }

    protected static function capability(): string
    {
        return in_array(self::dispatchedAction(), self::CORE_ACTIONS, true)
            ? Access::CAP_CORE
            : Access::capabilityForHandler(static::class);
    }

    /** POST: model_id, the expense. */
    public static function expensePosting(): array
    {
        $expense = self::requireModel(Expense::class, 'model_id');

        return self::panel(new PostingPanel($expense, self::EXPENSE_POSTING));
    }

    /** POST: model_id, the bill. */
    public static function billPosting(): array
    {
        $bill = self::requireModel(Bill::class, 'model_id');

        return self::panel(new PostingPanel($bill, self::BILL_POSTING));
    }

    /** POST: model_id, the trip; nothing for a person who may not act on the row. */
    public static function tripPosting(): array
    {
        $trip = self::requireModel(MileageTrip::class, 'model_id');

        if (!Access::canActOn($trip, 'view')) {
            return ['html' => ''];
        }

        return self::panel(new PostingPanel($trip, self::TRIP_POSTING));
    }

    /** POST: model_id, the bill. */
    public static function billPayments(): array
    {
        $bill  = self::requireModel(Bill::class, 'model_id');
        $panel = new BillPaymentsPanel($bill);

        return ['html' => $panel->shouldRender() ? tssg_works_render_view($panel->render(), $panel->data()) : ''];
    }

    /** The whole panel through the component's render() and data(), or '' when it stands down. */
    private static function panel(PostingPanel $panel): array
    {
        return ['html' => $panel->shouldRender() ? tssg_works_render_view($panel->render(), $panel->data()) : ''];
    }
}
