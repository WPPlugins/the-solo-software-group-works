<?php
// src/Utils/Reauth.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the
// exception is caught by the AJAX dispatch envelope and returned as JSON;
// it is never written into HTML.

use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Repository\UserSettingsRepository;
use WP_Session_Tokens;
use WP_User;

/**
 * Asking for the WordPress password again before something
 * sensitive, and holding the answer ten minutes.
 *
 * A signed-in browser is not proof of who is at it: a phone left on
 * a counter, a session someone else took over. What must not be
 * done by whoever holds the session (a takeover, an export, a new
 * password) asks for the password first. A handler calls demand();
 * the page's TSSGReauth.guard() shows the prompt
 * (x-tssg.password-again) when the answer asks for it, and sends the
 * request again once ReauthHandler has confirmed what was typed.
 *
 * The answer is held in the person's own WordPress session, the one
 * the request's cookie names. It ends when that session does, and
 * another browser signed in as the same person answers for itself.
 *
 * Wrong tries are counted per person, whichever session makes them.
 * After a few the check rests, and while it rests nothing is
 * checked at all, a right password included, so a guess made then
 * learns nothing. Tries are taken one at a time under a lock: a
 * burst of them sent at once is counted try by try.
 */
final class Reauth
{
    /** How long a right password holds, in seconds. */
    public const HOLD_SECONDS = 600;

    /** Wrong tries before the check rests, and how long it rests. */
    private const TRIES        = 5;
    private const REST_SECONDS = 600;

    /** The session's key for when the password was last typed. */
    private const SESSION_KEY = 'tssg_works_reauth';

    /** The person's wrong tries, a user setting no page can write. */
    private const TRIES_KEY = 'reauth_tries';

    private const LOCK      = 'tssg_works_reauth_';
    private const LOCK_TTL  = 30;
    private const LOCK_WAIT = 5;

    /** True when this person typed their password in this session within the hold. */
    public static function fresh(): bool
    {
        $userId = get_current_user_id();
        $token  = wp_get_session_token();

        if ($userId <= 0 || $token === '') {
            return false;
        }

        $session = WP_Session_Tokens::get_instance($userId)->get($token);
        $at      = is_array($session) ? (int) ($session[self::SESSION_KEY] ?? 0) : 0;
        $age     = time() - $at;

        return $at > 0 && $age >= 0 && $age < self::HOLD_SECONDS;
    }

    /**
     * Refuse unless the password is fresh. The exception's data
     * carries reauth, which is what tells the page to ask for it and
     * send the request again.
     */
    public static function demand(): void
    {
        if (self::fresh()) {
            return;
        }

        throw new AjaxException('Type your password to go on.', 403, ['reauth' => true]);
    }

    /**
     * Check what was typed against the person's WordPress password
     * and hold a right answer. False for a wrong one, for any try
     * made while the check rests (restingFor()), and for a request
     * with no session to hold the answer in.
     */
    public static function confirm(string $password): bool
    {
        $user  = wp_get_current_user();
        $token = wp_get_session_token();

        if (!$user->exists() || $token === '' || trim($password) === '') {
            return false;
        }

        $lock = self::LOCK . $user->ID;

        if (!Lock::acquire($lock, self::LOCK_TTL, self::LOCK_WAIT)) {
            return false;
        }

        try {
            // What an earlier try wrote, not what this request read
            // before it held the lock.
            wp_cache_delete($user->ID, 'user_meta');

            if (self::restingFor($user->ID) > 0) {
                return false;
            }

            if (!self::matches($user, $password)) {
                self::countWrong($user->ID);
                return false;
            }

            UserSettingsRepository::delete(self::TRIES_KEY, $user->ID);

            return self::hold($user->ID, $token);
        } finally {
            Lock::release($lock);
        }
    }

    /**
     * Seconds until the check takes another try from this person;
     * zero when it is not resting.
     */
    public static function restingFor(?int $userId = null): int
    {
        $tries = self::tries($userId ?? get_current_user_id());

        if ($tries['n'] < self::TRIES) {
            return 0;
        }

        return max(0, self::REST_SECONDS - (time() - $tries['at']));
    }

    // -- Internal

    /**
     * WordPress's own check, on the password as its sign-in form
     * hands it over. That form's text reaches the check with slashes
     * added, and a password set on the profile or the reset screen
     * was hashed the same way, so one with a quote or a backslash in
     * it matches slashed. One set from the command line matches as
     * typed. Both are WordPress's password for the person, so both
     * are tried; for any other password the two are the same text.
     */
    private static function matches(WP_User $user, string $password): bool
    {
        $typed   = trim($password);
        $slashed = wp_slash($typed);

        if (wp_check_password($slashed, $user->user_pass, $user->ID)) {
            return true;
        }

        return $slashed !== $typed && wp_check_password($typed, $user->user_pass, $user->ID);
    }

    private static function hold(int $userId, string $token): bool
    {
        $sessions = WP_Session_Tokens::get_instance($userId);
        $session  = $sessions->get($token);

        if (!is_array($session)) {
            return false;
        }

        $session[self::SESSION_KEY] = time();
        $sessions->update($token, $session);

        return true;
    }

    /**
     * A wrong try made after the last rest was over starts a new
     * count: old tries are not carried forever.
     */
    private static function countWrong(int $userId): void
    {
        $tries = self::tries($userId);
        $now   = time();

        if ($now - $tries['at'] >= self::REST_SECONDS) {
            $tries['n'] = 0;
        }

        UserSettingsRepository::set(
            self::TRIES_KEY,
            ['n' => $tries['n'] + 1, 'at' => $now],
            $userId
        );
    }

    /** @return array{n: int, at: int} */
    private static function tries(int $userId): array
    {
        $stored = UserSettingsRepository::get(self::TRIES_KEY, [], $userId);

        return [
            'n'  => is_array($stored) ? (int) ($stored['n'] ?? 0) : 0,
            'at' => is_array($stored) ? (int) ($stored['at'] ?? 0) : 0,
        ];
    }
}
