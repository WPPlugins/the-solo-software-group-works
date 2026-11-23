<?php
// src/Handlers/Traits/RequiresLiveBooks.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers\Traits;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the
// message is a fixed sentence thrown to the dispatch envelope, which
// answers it as JSON; it is never written into HTML.

use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Handlers\AjaxException;

/**
 * The hold, for a handler that writes the journal itself
 * (modules/setup.md 5, The hold): a manual entry, the lock date, a
 * year's close and the Periods tab's opening balances. A document
 * waits behind the two posters, which stand down on their own; these
 * actions call JournalService and PeriodService directly, so they
 * ask here. Behind the gate no page reaches them before Finish, and
 * a page left open from another site's session, or a script, is
 * answered with the sentence a person can act on.
 */
trait RequiresLiveBooks
{
    protected static function requireLiveBooks(): void
    {
        if (!BooksSetup::isLive()) {
            throw new AjaxException(BooksSetup::refusal(), 409);
        }
    }
}
