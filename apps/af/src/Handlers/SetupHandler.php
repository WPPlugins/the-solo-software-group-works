<?php
// src/Handlers/SetupHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Controllers\Admin\Setup\BooksSetupController;
use TSSG\Works\Af\Ledger\JournalService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Af\Setup\SetupService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Utils\FormatUtils;

/**
 * The setup wizard's own actions (modules/setup.md 6), a Works
 * Admin's, each one call into Setup\SetupService: the step
 * completed and the QuickBooks switch, the sentence under the start
 * dates, the Business step's one post, Create chart, the paying
 * accounts and one taken back, the balances kept until Finish,
 * Finish, and the first read's figures for the last panel's
 * progress line. The wizard's
 * other steps save through the handlers their modules already have:
 * the quick-add account, Set up sales tax, an item's income account
 * and core's settings save.
 *
 * Every refusal is a sentence a person reads (LedgerException),
 * answered as it is. Finish's refusal carries the step that sets
 * what is missing, so the page can open it. A step saved here is
 * recorded as completed with its save, since the page then opens
 * the next step by address and core's wizard.js records nothing.
 */
final class SetupHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_setup';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_setup_progress'       => 'progress',
            'tssg_af_setup_preview'        => 'preview',
            'tssg_af_setup_business'       => 'business',
            'tssg_af_setup_chart'          => 'chart',
            'tssg_af_setup_accounts'       => 'accounts',
            'tssg_af_setup_account_remove' => 'removeAccount',
            'tssg_af_setup_opening'        => 'opening',
            'tssg_af_setup_finish'         => 'finish',
            'tssg_af_setup_status'         => 'status',
        ];
    }

    // -- The wizard's state

    /**
     * POST: step, the step core's wizard.js records on Next and on
     * Skip; quickbooks, the Welcome step's switch, sent only when it
     * was touched.
     */
    public static function progress(): array
    {
        $step       = self::optionalKey('step');
        $quickbooks = self::hasPosted('quickbooks') ? self::optionalBool('quickbooks') : null;
        $progress   = (new SetupService())->saveProgress($step, $quickbooks);

        return [
            'step'       => (string) ($progress['step'] ?? ''),
            'quickbooks' => !empty($progress['quickbooks']),
        ];
    }

    // -- Business

    /**
     * POST: start (Y-m-d); fiscal_month, when the month the fiscal
     * year starts in was changed. What a ledger starting that day
     * would read from the CRM, drawn from partials.setup-start-preview,
     * and with a fiscal month the dates the step offers for it.
     * Writes nothing.
     */
    public static function preview(): array
    {
        $start = trim(self::requireString('start'));
        if (!JournalService::isDate($start)) {
            throw new AjaxException('Enter the date as a calendar date.');
        }

        $service = new SetupService();
        $preview = $service->preview($start);
        $answer  = [
            'start' => $start,
            'html'  => tssg_works_render_view('admin.modules.setup.partials.setup-start-preview', ['previewSentences' => $preview->sentences()]),
        ];

        if (self::hasPosted('fiscal_month')) {
            $answer['choices'] = $service->startChoices(self::optionalInt('fiscal_month', 1));
        }

        return $answer;
    }

    /** POST: filing, start (Y-m-d), fiscal_month (1 to 12), basis. The step's one post, on Next. */
    public static function business(): array
    {
        $filing = self::optionalKey('filing');
        $start  = trim(self::requireString('start'));
        $month  = self::optionalInt('fiscal_month', 1);
        $basis  = self::optionalKey('basis');

        $service = new SetupService();

        try {
            $service->saveBusiness($filing, $start, $month, $basis, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        $service->saveProgress('business', null);

        return [
            'message'         => 'Saved.',
            'start'           => $start,
            'startLabel'      => FormatUtils::date($start),
            'openingDayLabel' => FormatUtils::date((string) (new PeriodService())->dayBeforeStart()),
        ];
    }

    // -- Chart

    /**
     * POST: leave_out, the starting chart's account names that were
     * unticked; names, starting chart name => the name typed for it.
     * Create chart, once.
     */
    public static function chart(): array
    {
        $leaveOut = self::optionalJson('leave_out');
        $names    = self::optionalJson('names');

        if ($leaveOut === null || $names === null) {
            throw new AjaxException('The chart did not arrive whole. Reload the page and try again.');
        }

        try {
            $made = (new SetupService())->createChart($leaveOut, $names, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'message' => 'Chart created: ' . $made . ' accounts.',
            'made'    => $made,
        ];
    }

    // -- Accounts

    /**
     * POST: accounts, a list of {nickname, kind}; done, when the
     * row was sent by Next and the step is to be recorded. A row
     * with no nickname is an empty row.
     */
    public static function accounts(): array
    {
        $rows = self::optionalJson('accounts');
        if ($rows === null) {
            throw new AjaxException('The accounts did not arrive whole. Reload the page and try again.');
        }

        $service = new SetupService();

        try {
            $made = $service->addAccounts($rows, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        if (self::optionalBool('done')) {
            $service->saveProgress('accounts', null);
        }

        return [
            'message'  => count($made) === 1 ? 'Added ' . $made[0]['name'] . '.' : 'Added ' . count($made) . ' accounts.',
            'accounts' => $made,
        ];
    }

    /**
     * POST: account_id, the ledger account of a paying account the
     * step lists. Takes it back before Finish; after it an account
     * is renamed or archived on its own page.
     */
    public static function removeAccount(): array
    {
        try {
            $name = (new SetupService())->removeAccount(self::requireInt('account_id'), get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Removed ' . $name . '.'];
    }

    // -- Balances

    /**
     * POST: opening, in PeriodHandler's shape (OpeningRows): a list
     * of {account_id, side, amount} with an optional uncleared list
     * on a bank, cash or card row. Kept until Finish; an empty list
     * clears what was kept.
     */
    public static function opening(): array
    {
        $opening = self::optionalJson('opening');
        if ($opening === null) {
            throw new AjaxException('The balances did not arrive whole. Reload the page and try again.');
        }

        $service = new SetupService();

        try {
            $rows = $service->saveOpening($opening);
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        $service->saveProgress('opening', null);

        return [
            'message' => $rows === [] ? 'No opening balances kept.' : 'Balances kept. They post when you finish.',
            'kept'    => count($rows),
            'equity'  => (new LedgerQuery())->format($service->openingEquity()),
        ];
    }

    // -- Finish

    /**
     * Finish. A refusal carries the step that sets what is missing.
     * A second press, or a press on a page left open after another
     * admin finished, answers as the first did and writes nothing.
     */
    public static function finish(): array
    {
        $service = new SetupService();

        try {
            $result = $service->finish(get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400, ['step' => (string) $service->missingStep()]);
        }

        return [
            'message'          => 'Books is set up.',
            'finishedNow'      => $result->finishedNow,
            'openingReference' => (string) $result->openingReference,
            'backfill'         => $result->backfill,
            'backfillLine'     => SetupService::backfillLine($result->backfill),
        ];
    }

    /**
     * The last step's body as it stands now, for the page to redraw
     * each time the step is opened, and the first read's figures, for
     * the last panel to repaint its line. Asking keeps the read
     * moving (SetupService::watchBackfill()).
     */
    public static function status(): array
    {
        $service  = new SetupService();
        $backfill = $service->watchBackfill();
        $live     = BooksSetup::isLive();

        return [
            'live'         => $live,
            'backfill'     => $backfill,
            'backfillLine' => SetupService::backfillLine($backfill),
            'html'         => tssg_works_render_view('admin.modules.setup.partials.setup-done-body', BooksSetupController::doneData($service)),
            'missing'      => (string) ($live ? '' : $service->missingStep()),
        ];
    }
}
