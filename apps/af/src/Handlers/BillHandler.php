<?php
// src/Handlers/BillHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Expenses\BillService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * The bill editor's own actions (modules/expenses.md 6): Discard on an
 * unfinished draft, a Works User's, and Void with a reason, a Works
 * Manager's, raised to the features tier by the dispatched action as
 * PeriodHandler raises its admin actions. The fields autosave through
 * core's ModelSaveHandler and the lines through BillLineHandler; the
 * payments and credits have handlers of their own.
 */
final class BillHandler extends AbstractAjaxHandler
{
    private const FEATURES_ACTIONS = ['tssg_af_bill_void'];

    protected static function nonceAction(): string
    {
        return 'tssg_af_bill';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_bill_discard' => 'discard',
            'tssg_af_bill_void'    => 'void',
        ];
    }

    protected static function capability(): string
    {
        return in_array(self::dispatchedAction(), self::FEATURES_ACTIONS, true)
            ? Access::CAP_FEATURES
            : Access::capabilityForHandler(static::class);
    }

    /** POST: bill_id. */
    public static function discard(): array
    {
        $bill = self::requireModel(Bill::class, 'bill_id');

        try {
            (new BillService())->discard($bill, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Bill discarded.', 'url' => admin_url('admin.php?page=tssg-expenses-list&tab=bills')];
    }

    /** POST: bill_id, reason. Refused with payments and behind the lock date, in the service's sentences. */
    public static function void(): array
    {
        $bill   = self::requireModel(Bill::class, 'bill_id');
        $reason = trim(self::requireString('reason'));

        try {
            (new BillService())->void($bill, $reason, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'message'      => 'Voided ' . $bill->referenceLabel() . '.',
            'status'       => (string) $bill->status,
            'status_label' => $bill->statusLabel(),
        ];
    }
}
