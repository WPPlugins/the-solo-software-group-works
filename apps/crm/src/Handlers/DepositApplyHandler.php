<?php
// src/Handlers/DepositApplyHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Service\InvoiceCreationService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Apply Deposit on the invoice edit page (INVOICES.md, Deposit Chain):
 * a client's deposit applied to an invoice made outside the proposal
 * flow. POST invoice_id, deposit_id, and move_ok and excess_ok once the
 * person has answered the question a move or an excess raises. A
 * refusal and a question both come back as a 409; a question carries
 * confirm ('move' or 'excess'), which deposit-apply.js answers by
 * asking. Deposits ship in the free build, so there is no license gate.
 */
final class DepositApplyHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_invoice_apply_deposit';
    }

    protected static function actions(): array
    {
        return ['tssg_invoice_apply_deposit' => 'apply'];
    }

    public static function apply(): array
    {
        $target   = self::requireModel(Invoice::class, 'invoice_id');
        $deposit  = self::requireModel(Invoice::class, 'deposit_id');
        $moveOk   = self::optionalBool('move_ok');
        $excessOk = self::optionalBool('excess_ok');

        try {
            $result = InvoiceCreationService::applyDepositTo($deposit, $target, $moveOk, $excessOk);
        } catch (\InvalidArgumentException $e) {
            throw new AjaxException($e->getMessage(), 409);
        }

        if (isset($result['confirm'])) {
            throw new AjaxException($result['question'], 409, ['confirm' => $result['confirm']]);
        }

        $ref = (string) ($deposit->reference_number ?? $deposit->id);

        return [
            'message' => $result['moved_from'] !== ''
                ? 'Deposit ' . $ref . ' moved from ' . $result['moved_from'] . '.'
                : 'Deposit ' . $ref . ' applied.',
        ];
    }
}
