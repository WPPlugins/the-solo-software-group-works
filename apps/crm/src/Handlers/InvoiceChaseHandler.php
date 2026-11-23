<?php
// src/Handlers/InvoiceChaseHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\ImportExport\Move\QuickBooksInvoices;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Service\InvoiceChaseService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Turning reminders and late fees on for an invoice the move from
 * another product brought in and held (INVOICES.md, Reminders held).
 *
 * release     One invoice, from the notice on its page. The tier
 *             that sends an invoice may do it.
 * releaseRun  Every invoice of a run that is still held and whose
 *             client holds no unused credit, from the Unpaid
 *             invoices card's result. The move is a Works Admin's,
 *             so this asks for that tier beyond the handler's own.
 *
 * There is no action that holds: only the move sets a hold.
 */
final class InvoiceChaseHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_invoice_chase';
    }

    protected static function actions(): array
    {
        return [
            'tssg_invoice_chase_release' => 'release',
            'tssg_move_invoices_release' => 'releaseRun',
        ];
    }

    public static function release(): array
    {
        /** @var Invoice $invoice */
        $invoice = self::requireModel(Invoice::class, 'invoice_id');

        if (!$invoice->isChaseHeld()) {
            return ['message' => 'Reminders and late fees are already on for ' . $invoice->reference_number . '.'];
        }

        if (!InvoiceChaseService::release($invoice)) {
            throw new AjaxException('The invoice could not be saved. Try again.');
        }

        return ['message' => 'Reminders and late fees are on for ' . $invoice->reference_number . '.'];
    }

    public static function releaseRun(): array
    {
        if (!current_user_can(Access::CAP_ADMIN)) {
            throw new AjaxException('Only a Works Admin can turn reminders on for a whole run.', 403);
        }

        $token    = self::requireString('token');
        $result   = InvoiceChaseService::releaseRun($token);
        $released = $result['released'];
        $kept     = count($result['kept']);

        $message = 'Reminders and late fees are on for ' . $released . ($released === 1 ? ' invoice.' : ' invoices.');
        if ($kept > 0) {
            $message .= ' ' . $kept . ($kept === 1 ? ' stays held: its client holds' : ' stay held: their clients hold')
                . ' a credit that has not been used.';
        }

        return [
            'message'  => $message,
            'released' => $released,
            'kept'     => $kept,
            // The card's own account of the run, drawn again: how many
            // are still held, and the clients who hold a credit.
            'html'     => (string) tssg_works_render_view(QuickBooksInvoices::resultView(), QuickBooksInvoices::holdData($token)),
        ];
    }
}
