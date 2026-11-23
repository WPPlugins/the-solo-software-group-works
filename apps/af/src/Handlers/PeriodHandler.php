<?php
// src/Handlers/PeriodHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Handlers\Traits\RequiresLiveBooks;
use TSSG\Works\Af\Ledger\JournalService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\MonthEnd\MonthEnd;
use TSSG\Works\Af\Ledger\OpeningRows;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * The Periods tab's actions (modules/ledger.md 4 and 6), each one
 * call into PeriodService: the lock date moves or is removed and a
 * year reopens at the admin tier, a year closes and opening balances
 * post at the features tier, which is why capability() reads the
 * dispatched action over the handler's own floor (the ImportHandler
 * precedent). The ledger's refusals are LedgerException's literal
 * sentences and are answered as they are. Every action waits for
 * the setup wizard's Finish (RequiresLiveBooks): nothing is locked,
 * closed or opened before Books is live, and the wizard keeps the
 * balances typed on its own step until then.
 */
final class PeriodHandler extends AbstractAjaxHandler
{
    use RequiresLiveBooks;

    private const ADMIN_ACTIONS = ['tssg_af_lock_date_move', 'tssg_af_lock_date_remove', 'tssg_af_month_lock', 'tssg_af_year_reopen'];

    protected static function nonceAction(): string
    {
        return 'tssg_af_period';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_lock_date_move'   => 'moveLockDate',
            'tssg_af_lock_date_remove' => 'removeLockDate',
            'tssg_af_month_lock'       => 'lockMonth',
            'tssg_af_year_close'       => 'closeYear',
            'tssg_af_year_reopen'      => 'reopenYear',
            'tssg_af_opening_balances' => 'postOpeningBalances',
        ];
    }

    protected static function capability(): string
    {
        return in_array(self::dispatchedAction(), self::ADMIN_ACTIONS, true)
            ? Access::CAP_ADMIN
            : Access::capabilityForHandler(static::class);
    }

    // -- The lock date

    /** POST: lock_date (Y-m-d), reason. */
    public static function moveLockDate(): array
    {
        self::requireLiveBooks();

        $date   = self::requireString('lock_date');
        $reason = trim(self::optionalTextarea('reason'));

        if (!JournalService::isDate($date)) {
            throw new AjaxException('Enter the lock date as a calendar date.');
        }

        try {
            (new PeriodService())->moveLockDate($date, get_current_user_id(), $reason === '' ? null : $reason);
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Lock date moved to ' . $date . '.', 'lock_date' => $date];
    }

    /**
     * POST: reason. Its own action, so a cleared date field and Move
     * can never take the lock away by accident.
     */
    public static function removeLockDate(): array
    {
        self::requireLiveBooks();

        $reason = trim(self::optionalTextarea('reason'));

        (new PeriodService())->removeLockDate(get_current_user_id(), $reason === '' ? null : $reason);

        return ['message' => 'Lock date removed. Every month is open.', 'lock_date' => ''];
    }

    /**
     * POST: month (Y-m). Lock October, at the end of the month-end
     * checklist (modules/month-end.md 6): the lock date moves to the
     * month's last day with the reason the service writes from the
     * checklist, so nothing the browser sends reaches the log.
     */
    public static function lockMonth(): array
    {
        self::requireLiveBooks();

        $month = MonthEnd::ofMonth(self::requireString('month'));
        if (!$month instanceof MonthEnd) {
            throw new AjaxException('That month has not ended, or the books do not hold it.');
        }

        try {
            (new PeriodService())->lockMonth($month, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => $month->label . ' is locked.', 'lock_date' => $month->to];
    }

    // -- The year-end close

    /** POST: fiscal_year. */
    public static function closeYear(): array
    {
        self::requireLiveBooks();

        $year = self::requireInt('fiscal_year');

        try {
            $entry = (new PeriodService())->closeYear($year, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'message'   => 'Closed fiscal year ' . $year . ' with ' . $entry->reference . '.',
            'reference' => (string) $entry->reference,
        ];
    }

    /** POST: fiscal_year. */
    public static function reopenYear(): array
    {
        self::requireLiveBooks();

        $year = self::requireInt('fiscal_year');

        try {
            $entry = (new PeriodService())->reopenYear($year, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'message'   => 'Reopened fiscal year ' . $year . ' with ' . $entry->reference . '.',
            'reference' => (string) $entry->reference,
        ];
    }

    // -- Opening balances

    /**
     * POST: opening, a list of {account_id, side, amount}: a positive
     * amount on the side the grid entered it, the row's normal side
     * (Components\OpeningGrid::side()) or the other one for a
     * figure typed negative. The side travels with the amount, so a
     * change to an account's contra flag between page load and post
     * never turns a balance over. A blank or a zero is skipped;
     * Opening Balance Equity takes the other side in the service,
     * which reads a positive Money as a debit. A bank, cash or card
     * account's row may carry uncleared, the checks and deposits that
     * had not cleared (OpeningRows). A page from before the sides,
     * which posts the signed balances key, is asked to reload.
     */
    public static function postOpeningBalances(): array
    {
        self::requireLiveBooks();

        if (self::hasPosted('balances') && !self::hasPosted('opening')) {
            throw new AjaxException('Reload the page; the opening balances form changed.');
        }

        try {
            [$balances, $uncleared] = OpeningRows::read(self::optionalJson('opening'), Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD'));
            $entry                  = (new PeriodService())->postOpeningBalances($balances, get_current_user_id(), $uncleared);
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'message'   => 'Opening balances posted as ' . $entry->reference . '.',
            'reference' => (string) $entry->reference,
        ];
    }
}
