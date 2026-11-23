<?php
// src/Handlers/AccountHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Controllers\Admin\Ledger\AccountingController;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * The chart's actions (modules/ledger.md 6), a Works Admin's: Archive
 * and Restore through ChartService, which refuses a system account
 * and records both; Discard, which removes a draft that never got a
 * name through the repository's one permitted delete; and the
 * quick-add modal's Create, which answers with the row the group's
 * table takes. The ledger's refusal is a literal sentence
 * (LedgerException), so it is answered as it is.
 */
final class AccountHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_account';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_account_archive' => 'archive',
            'tssg_af_account_restore' => 'restore',
            'tssg_af_account_discard' => 'discard',
            'tssg_af_account_create'  => 'create',
        ];
    }

    /**
     * POST: name, type, subtype, code. The quick-add modal's account:
     * nothing is created without a name, and the subtype falls back
     * to the type's first when it is not one of the type's. The
     * answer carries the chart row, rendered through the chart's row
     * template so it matches the table it joins, what a picker needs
     * to select the new account, and the chart's counts (the type's,
     * the live chart's and the activity log's), so the page around
     * the row agrees with it without a reload.
     */
    public static function create(): array
    {
        $name    = trim(self::optionalString('name'));
        $type    = self::optionalKey('type');
        $subtype = self::optionalKey('subtype');
        $code    = trim(self::optionalString('code'));

        if ($name === '') {
            throw new AjaxException('Give the account a name.', 400);
        }
        if (mb_strlen($name) > 255) {
            throw new AjaxException('A name is at most 255 characters.', 400);
        }
        if (!isset(Account::SUBTYPES[$type])) {
            throw new AjaxException("Choose the account's type.", 400);
        }
        if (!in_array($subtype, Account::SUBTYPES[$type], true)) {
            $subtype = Account::SUBTYPES[$type][0];
        }
        if (mb_strlen($code) > 20) {
            throw new AjaxException('A code is at most 20 characters.', 400);
        }

        try {
            $account = (new ChartService())->createAccount($name, $type, $subtype, $code === '' ? null : $code, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        $accounts = new AccountRepository();

        return [
            'message'       => 'Account added.',
            'id'            => (int) $account->id,
            'name'          => (string) $account->name,
            'type'          => $type,
            'typeLabel'     => Account::typeLabelFor($type),
            'count'         => $accounts->countByType(false)[$type] ?? 0,
            'liveCount'     => $accounts->countAll(false),
            'activityCount' => LedgerActivityLog::countAll(),
            'html'          => tssg_works_render_view(AccountingController::ACCOUNT_ROWS, [
                'items'   => [$account],
                'columns' => AccountingController::groupColumns($type),
                'isNew'   => true,
            ]),
        ];
    }

    public static function archive(): array
    {
        $account = self::requireModel(Account::class, 'account_id');

        try {
            (new ChartService())->archive($account, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Account archived.', 'archived' => true];
    }

    public static function restore(): array
    {
        $account = self::requireModel(Account::class, 'account_id');

        try {
            (new ChartService())->restore($account, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Account restored.', 'archived' => false];
    }

    /** POST: account_id, a draft. The chart never had it, so nothing is archived or logged; the answer carries the chart's URL. */
    public static function discard(): array
    {
        $account = self::requireModel(Account::class, 'account_id');

        if (!$account->isDraft()) {
            throw new AjaxException('This account is on the chart. Archive it instead.', 400);
        }

        try {
            $deleted = $account->forceDelete();
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        if (!$deleted) {
            throw new AjaxException('The account could not be discarded.', 400);
        }

        return ['message' => 'Account discarded.', 'url' => admin_url('admin.php?page=tssg-accounting&tab=accounts')];
    }
}
