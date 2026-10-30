<?php
// src/Handlers/DepositCheckHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Handlers\AbstractAjaxHandler;

/**
 * Check if a proposal has an unpaid deposit invoice.
 * Called by job.js when the proposal picker changes.
 */
final class DepositCheckHandler extends AbstractAjaxHandler
{

    protected static function nonceAction(): string
    {
        return 'tssg_check_deposit';
    }

    protected static function actions(): array
    {
        return ['tssg_check_deposit' => 'handle'];
    }

    public static function handle(): array
    {
        $proposalId = self::optionalInt('proposal_id');

        if (!$proposalId) {
            return ['has_deposit' => false];
        }

        $invoices = Invoice::findByProposal($proposalId);

        foreach ($invoices as $inv) {
            if ($inv->isDeposit() && $inv->status !== Invoice::STATUS_PAID) {
                return [
                    'has_deposit' => true,
                    'amount'      => $inv->formattedTotal(),
                    'invoice_id'  => $inv->id,
                    'edit_url'    => admin_url('admin.php?page=tssg-invoice-edit&id=' . $inv->id),
                ];
            }
        }

        return ['has_deposit' => false];
    }
}
