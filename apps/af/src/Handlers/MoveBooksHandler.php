<?php
// src/Handlers/MoveBooksHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Move\AccountMappings;
use TSSG\Works\Af\Move\OpeningTieOut;
use TSSG\Works\Af\Move\QuickBooksBalances;
use TSSG\Works\Af\Move\TrialBalanceCompare;
use TSSG\Works\Controllers\Admin\MoveController;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\ImportExport\ImportContext;
use TSSG\Works\ImportExport\Move\Move;

/**
 * What Books' cards of the move ask of the server beside core's own
 * run (modules/setup.md 6), a Works Admin's. Core's MoveHandler
 * stages a file and walks it; this handler holds the three things
 * that are Books' alone.
 *
 * saveMapping: one row of the Chart of accounts card's table, saved
 * as it is changed. A row set against an account or skipped is
 * written at once, since a row brought in before is read from the
 * mappings and not from the screen. A row set back to New account
 * has its decision taken away, so the card proposes for it again and
 * Import makes the account; "new" is a choice on the screen and
 * never a stored state.
 *
 * useBalances: the Opening balances card's own action. The staged
 * trial balance is read again on the server, never trusted from the
 * screen, and put to use (QuickBooksBalances::take()): kept for
 * Finish while Books is being set up, posted afterwards. Where an
 * opening entry stands, the first press answers the sentence that
 * asks and the second, with confirm, replaces it.
 *
 * compare: the Compare a trial balance card's own action. The staged
 * file is set beside the ledger on the basis asked for and the table
 * is answered; the day, the basis and the count of what differs are
 * kept, which is all a comparison writes.
 *
 * ownBalances: These are Works' own, under the Opening balances
 * card's tie-out. The tie-out is read again on the server and the
 * OK kept for the sides whose gap is Works' own documents alone
 * (QuickBooksBalances::acknowledge()), only where each gap is still
 * the figure the page showed.
 */
final class MoveBooksHandler extends AbstractAjaxHandler
{
    private const ACTION_MAP  = 'map';
    private const ACTION_SKIP = 'skip';
    private const ACTION_NEW  = 'new';

    protected static function nonceAction(): string
    {
        return 'tssg_af_move';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_move_mapping_save' => 'saveMapping',
            'tssg_af_move_balances_use' => 'useBalances',
            'tssg_af_move_balances_own' => 'ownBalances',
            'tssg_af_move_compare'      => 'compare',
        ];
    }

    /**
     * POST: source, name, decision (map, skip or new), then
     * account_id for map, reason for skip, type and subtype for new;
     * qb_type and qb_detail are what the file said of the account,
     * kept beside the decision. The field is not named action, which
     * is the request's own.
     */
    public static function saveMapping(): array
    {
        $source = self::optionalKey('source');
        $name   = trim(self::requireString('name'));
        $action = self::optionalKey('decision');

        if (!Move::has($source)) {
            throw new AjaxException('That is not a product Works imports a chart from.', 400);
        }
        if (!(new ChartService())->isReady()) {
            throw new AjaxException('Create the chart of accounts first.', 400);
        }

        $about    = ['type' => self::optionalString('qb_type'), 'detail' => self::optionalString('qb_detail')];
        $mappings = new AccountMappings();

        try {
            if ($action === self::ACTION_MAP) {
                $account = Account::find(self::requireInt('account_id'));
                if (!$account instanceof Account || $account->isDraft()) {
                    throw new AjaxException('Choose an account on the chart.', 400);
                }

                $mappings->map($source, $name, $account, $about);

                return ['message' => 'Saved.', 'account' => $account->displayTitle()];
            }

            if ($action === self::ACTION_SKIP) {
                $mappings->skip($source, $name, self::optionalString('reason'), $about);

                return ['message' => 'Saved.'];
            }

            if ($action === self::ACTION_NEW) {
                $type    = self::optionalKey('type');
                $subtype = self::optionalKey('subtype');

                if ($type !== '' && !in_array($subtype, Account::SUBTYPES[$type] ?? [], true)) {
                    throw new AjaxException('Choose a kind of account.', 400);
                }

                $mappings->forget($source, $name);

                return ['message' => 'Saved. The account is made when you import the chart.'];
            }
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        throw new AjaxException('Choose what this account is in Books.', 400);
    }

    /** POST: token (the staged trial balance's run), confirm (1 to replace an opening entry that stands). */
    public static function useBalances(): array
    {
        $token = self::requireString('token');
        $state = ImportContext::readState($token);

        if ($state === null || (string) ($state['list'] ?? '') !== QuickBooksBalances::LIST || !Move::has((string) ($state['move'] ?? ''))) {
            throw new AjaxException('This file has expired. Choose it again.', 410);
        }

        $blocked = QuickBooksBalances::blocked();
        if ($blocked !== null) {
            throw new AjaxException($blocked, 400);
        }

        try {
            $used = QuickBooksBalances::take($state, get_current_user_id(), self::optionalBool('confirm'));
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        if (!$used['done']) {
            return ['confirm' => true, 'message' => $used['message']];
        }

        // The file has done its work: the page stops putting it back
        // on the card, whose standing line now says what was kept.
        Move::used($token);

        return [
            'message'  => $used['message'],
            'posted'   => $used['posted'],
            'standing' => QuickBooksBalances::standing(),
            'checks'   => MoveController::checklist((string) $state['move']),
            'tie'      => $used['posted']
                ? (string) tssg_works_render_view(QuickBooksBalances::TIE, ['tie' => QuickBooksBalances::tieOut(), 'own' => true])
                : '',
        ];
    }

    /** POST: receivable and payable, the gap of each side as the page drew it. */
    public static function ownBalances(): array
    {
        $blocked = QuickBooksBalances::blocked();
        if ($blocked !== null) {
            throw new AjaxException($blocked, 400);
        }

        $seen = [
            OpeningTieOut::RECEIVABLE => self::optionalString('receivable'),
            OpeningTieOut::PAYABLE    => self::optionalString('payable'),
        ];

        try {
            $message = QuickBooksBalances::acknowledge(get_current_user_id(), $seen);
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 409);
        }

        return [
            'message'  => $message,
            'standing' => QuickBooksBalances::standing(),
            'checks'   => MoveController::checklist(QuickBooksBalances::source()),
            'tie'      => (string) tssg_works_render_view(QuickBooksBalances::TIE, ['tie' => QuickBooksBalances::tieOut(), 'own' => true]),
        ];
    }

    /** POST: token (the staged trial balance's run), basis (accrual or cash). */
    public static function compare(): array
    {
        $token = self::requireString('token');
        $state = ImportContext::readState($token);

        if ($state === null || (string) ($state['list'] ?? '') !== TrialBalanceCompare::LIST || !Move::has((string) ($state['move'] ?? ''))) {
            throw new AjaxException('This file has expired. Choose it again.', 410);
        }

        $blocked = TrialBalanceCompare::blocked();
        if ($blocked !== null) {
            throw new AjaxException($blocked, 400);
        }

        try {
            $found = TrialBalanceCompare::run($state, self::optionalKey('basis'));
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'table'    => (string) tssg_works_render_view(TrialBalanceCompare::TABLE, $found),
            'standing' => TrialBalanceCompare::standing(),
            'checks'   => MoveController::checklist((string) $state['move']),
        ];
    }
}
