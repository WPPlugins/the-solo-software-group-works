<?php
// src/Setup/BooksSetup.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Setup;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Controllers\Admin\Setup\BooksSetupController;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * What the rest of Books asks about setup (modules/setup.md 5, The
 * hold). Books is live once af_setup_completed is set, which is
 * the wizard's Finish and nothing else. Until then Books is closed:
 * the two posters answer SKIPPED, every Books task returns, the
 * assistant's Books tools answer refusal(), no Books report is
 * listed and the panels Books draws on the CRM's pages say so. The
 * chart exists from the wizard's third step, so "a chart exists" is
 * no longer the question; ChartService::isReady() stays for the
 * code that asks only that.
 *
 * isLive() is read through Settings::kept(). The key is written
 * once in a site's life and never taken back, so a request that
 * read it before Finish stands down a moment longer and the walk
 * catches up, and a write in this request drops what was kept.
 */
final class BooksSetup
{
    /** True once af_setup_completed is set: the one question behind the hold. */
    public static function isLive(): bool
    {
        return filter_var(Settings::kept(SettingKeys::AF_SETUP_COMPLETED, ''), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * True from Finish until the first read of the CRM's history has
     * finished (ReconcileBillingPostings sets af_backfill_done, once):
     * while the dashboard's card and a report's note say the figures
     * are still filling in.
     */
    public static function isReading(): bool
    {
        return self::isLive() && !Settings::bool(AfSettings::BACKFILL_DONE, false);
    }

    /** The sentence a tool, a handler and a task's log line give while Books is not live. */
    public static function refusal(): string
    {
        return "Books isn't set up yet. A Works Admin sets it up from the Books dashboard.";
    }

    /**
     * The wizard's own state, af_setup_progress, as an array: the
     * last step completed, the QuickBooks switch, the filing answer
     * until the chart exists, and the balances typed on the Balances
     * step until Finish posts them (SetupService is its one writer).
     * [] when there is none, which is before the wizard was opened
     * and after Finish.
     *
     * @return array<string, mixed>
     */
    public static function progress(): array
    {
        return Settings::json(AfSettings::SETUP_PROGRESS, []);
    }

    /** The wizard's page, opened on a step when one is named. */
    public static function wizardUrl(string $step = ''): string
    {
        $url = admin_url('admin.php?page=' . BooksSetupController::SLUG);

        return $step === '' ? $url : $url . '&step=' . rawurlencode($step);
    }

    /**
     * The heldSettings() callable (AfApp::heldSettings()): the
     * sentence while Books holds a setting fixed, null before
     * Finish. Books holds the home currency, since every entry in
     * the ledger is kept in it.
     */
    public static function hold(string $key): ?string
    {
        if (!self::isLive()) {
            return null;
        }

        return $key === SettingKeys::DEFAULT_CURRENCY
            ? 'Books is kept in this currency. It was fixed when Books was set up.'
            : null;
    }
}
