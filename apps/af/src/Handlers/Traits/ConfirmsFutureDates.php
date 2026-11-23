<?php
// src/Handlers/Traits/ConfirmsFutureDates.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers\Traits;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the
// message names the date and the thing it dates and is thrown to the
// dispatch envelope, which answers it as JSON; it is never written into
// HTML.

use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Utils\FormatUtils;

/**
 * A date after today posts only once the person has confirmed it
 * (modules/ledger.md, Manual dates; modules/expenses.md, Dates): the
 * page asks before sending future_ok, and a page that never asked
 * gets the question back as a 409 with confirm set to future_date,
 * which the editor and the modals answer by asking. Lifted from the
 * journal handler for every Books handler that posts a date: the
 * manual entry and its reversal, a payment and a credit.
 */
trait ConfirmsFutureDates
{
    protected static function requireFutureConfirmed(string $date, string $what): void
    {
        if ($date <= current_time('Y-m-d') || static::optionalBool('future_ok')) {
            return;
        }

        throw new AjaxException(
            'The ' . $what . ' is dated ' . FormatUtils::date($date) . ', after today. Confirm the date to post it.',
            409,
            ['confirm' => 'future_date']
        );
    }
}
