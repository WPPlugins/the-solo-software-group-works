<?php
// src/Handlers/ItemAccountHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Components\ItemAccountsPanel;
use TSSG\Works\Af\Items\ItemAccounts;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * The Income account panel's one save, on the CRM's item page
 * (modules/reports.md 6), a Works Admin's: which income account a
 * line picked from the item credits. ItemAccounts does the work and
 * the refusing, each refusal a literal sentence answered as it is.
 * The answer carries the panel's line as it now reads.
 */
final class ItemAccountHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_item_account';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_item_account_save' => 'save',
        ];
    }

    /** POST: item_id, income_account_id (empty for the default). */
    public static function save(): array
    {
        $itemId    = self::requireInt('item_id');
        $accountId = self::optionalInt('income_account_id');

        try {
            (new ItemAccounts())->set($itemId, $accountId > 0 ? $accountId : null, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        $panel = new ItemAccountsPanel($itemId);

        return [
            'message' => 'Income account saved.',
            'line'    => $panel->line,
            'note'    => $panel->note,
        ];
    }
}
