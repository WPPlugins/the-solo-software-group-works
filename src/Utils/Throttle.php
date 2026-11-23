<?php
// src/Utils/Throttle.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * Fixed-window counters in transients, for the ceilings an endpoint
 * keeps on a caller nobody signed in: the connection endpoints'
 * (registrations per source, document fetches per site, pending
 * sign-ins per person, failing token requests per site, requests per
 * connection) and a public page's (promo codes tried on one
 * document). It lived under src/AI/Mcp/OAuth/ until pass 5 of the
 * security review, a paid tree the free build strips, where a public
 * handler could not reach it.
 *
 * None of the connection windows is keyed on the caller's address
 * alone except registration, because every app calls from its
 * vendor's cloud, where one address serves every customer of that
 * vendor; a per-address ceiling there would be a ceiling on the
 * vendor. Transients rather than a table: a window is short-lived,
 * an exact count is not the point, and a lost window on a host
 * without an object cache loosens a limit for a minute rather than
 * wedging anything. The prefix keeps its first name, so a window
 * open when the class moved stays the same window.
 */
final class Throttle
{
    private const PREFIX = 'tssg_ai_oauth_win_';

    /**
     * Count one hit against a named window and say whether the
     * window is still under its ceiling after it. The window opens
     * on its first hit and closes after $windowSeconds, whatever
     * lands in between.
     */
    public static function hit(string $name, int $ceiling, int $windowSeconds): bool
    {
        $key    = self::key($name);
        $window = get_transient($key);
        $now    = time();

        if (!is_array($window) || (int) ($window['until'] ?? 0) <= $now) {
            $window = ['n' => 0, 'until' => $now + $windowSeconds];
        }

        $window['n'] = (int) $window['n'] + 1;

        set_transient($key, $window, max(1, (int) $window['until'] - $now));

        return $window['n'] <= $ceiling;
    }

    private static function key(string $name): string
    {
        return self::PREFIX . substr(hash('sha256', $name), 0, 40);
    }
}
