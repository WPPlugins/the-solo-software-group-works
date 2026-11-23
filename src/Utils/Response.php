<?php
// src/Utils/Response.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * Ends the visitor's response early, so work that follows runs with
 * nobody waiting on it.
 *
 * fastcgi_finish_request() on PHP-FPM, litespeed_finish_request() on
 * LiteSpeed (cPanel and CloudLinux mod_lsapi hosts among them). On
 * mod_php and CGI neither exists, the response stays open, and the
 * work runs before the connection closes; callers keep that work
 * bounded for those hosts. Either way ignore_user_abort() keeps the
 * work running if the visitor goes away.
 *
 * Calling it twice in one request is harmless: the second close
 * finds the response already sent.
 *
 * canFinish() says which kind of host this is, for a caller that
 * would sooner leave its work to another request than hold this
 * one's answer (SchedulerRunner::throttle()).
 */
final class Response
{
    /** Whether this host can end the response before the script does. */
    public static function canFinish(): bool
    {
        return function_exists('fastcgi_finish_request')
            || function_exists('litespeed_finish_request');
    }

    public static function finish(): void
    {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }

        ignore_user_abort(true);
    }
}
