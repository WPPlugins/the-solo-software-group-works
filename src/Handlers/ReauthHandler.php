<?php
// src/Handlers/ReauthHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Utils\Reauth;
use TSSG\Works\Utils\TypedSecret;

/**
 * Takes the password the prompt (x-tssg.password-again) asked for
 * and has Utils\Reauth check it. A right one is held ten minutes in
 * the person's session, and the request that asked for it is sent
 * again by the page.
 *
 * The password arrives as password_hex, the bytes of what was typed
 * (Utils\TypedSecret), and goes nowhere but the check: it is not
 * logged, stored or sent back. A refusal says which of two things
 * it is, a wrong password or a check that is resting, and nothing
 * about the password itself.
 *
 * Gated at the field tier through Access::HANDLER_CAPS: whoever can
 * be asked, a Servicer included, can answer.
 */
final class ReauthHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_reauth';
    }

    protected static function actions(): array
    {
        return ['tssg_reauth' => 'confirm'];
    }

    public static function confirm(): array
    {
        $password = TypedSecret::fromHex(static::requireString('password_hex'));

        if ($password === null) {
            throw new AjaxException('Type your password.');
        }

        if (Reauth::confirm($password)) {
            return ['held_seconds' => Reauth::HOLD_SECONDS];
        }

        $rest = Reauth::restingFor();

        if ($rest > 0) {
            $minutes = (int) ceil($rest / MINUTE_IN_SECONDS);

            throw new AjaxException(
                'Too many tries. Try again in ' . $minutes . ($minutes === 1 ? ' minute.' : ' minutes.'),
                429,
                ['resting' => true]
            );
        }

        throw new AjaxException('That password is not right.', 403);
    }
}
