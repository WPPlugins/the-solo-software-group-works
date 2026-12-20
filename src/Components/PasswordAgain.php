<?php
// src/Components/PasswordAgain.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Utils\Reauth;

/**
 * The prompt that asks for the WordPress password again before
 * something sensitive.
 *
 * Drawn once on every Works page by the admin layout, hidden. A
 * handler that needs the password fresh calls Utils\Reauth::demand().
 * The page makes that request under TSSGReauth.guard() (reauth.js),
 * which opens this prompt when the answer asks for it, has
 * ReauthHandler check what was typed, and makes the request again.
 * A right password is not asked for again in that session for as
 * long as Reauth holds it.
 *
 * The sign-in name rides a hidden field beside the password, so a
 * password manager offers the entry that belongs to this person.
 *
 * Usage:
 *   <x-tssg.password-again />
 */
class PasswordAgain extends Component
{
    public function login(): string
    {
        return (string) wp_get_current_user()->user_login;
    }

    /** How long a right password holds, as the prompt says it. */
    public function minutes(): int
    {
        return (int) (Reauth::HOLD_SECONDS / MINUTE_IN_SECONDS);
    }

    public function render(): string
    {
        return 'admin.components.password-again';
    }
}
