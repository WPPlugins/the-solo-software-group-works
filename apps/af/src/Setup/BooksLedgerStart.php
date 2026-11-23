<?php
// src/Setup/BooksLedgerStart.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Setup;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Contracts\LedgerStart;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * Books' side of core's LedgerStart (modules/setup.md 5, The CRM's
 * cards), declared by AfApp::provides(): the Books start date, from
 * the moment the wizard's Business step sets it, so a card of the
 * move can say which rows of a file the books will read as opening
 * balances before Books is finished as well as after.
 *
 * And the refusal a CRM document from before the start date meets
 * while the day before it is locked: the CRM's Create Credit asks it
 * of a credit dated before the start (modules/setup.md 5, Credits
 * from before the start date), and the answer is the sentence a bill
 * from before the start is refused with, PeriodService's own. The
 * date and that sentence are all that cross.
 */
final class BooksLedgerStart implements LedgerStart
{
    public function startDate(): ?string
    {
        $start = Settings::string(SettingKeys::AF_BOOKS_START_DATE, '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1 ? $start : null;
    }

    /**
     * A day on or after the start date asks nothing: a credit of that
     * day posts on the day it is made, as every credit has, so the
     * lock has nothing to say about the day it carries.
     */
    public function openingRefusal(string $day, string $what): ?string
    {
        $start = $this->startDate();
        if ($start === null || $day >= $start) {
            return null;
        }

        return (new PeriodService())->documentDateRefusal($day, true, $what);
    }
}
