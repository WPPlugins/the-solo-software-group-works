<?php
// src/Controllers/Public/CalendarFeedController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Enqueue\PublicAssets;
use TSSG\Works\Service\CalendarService;
use TSSG\Works\Service\IcsService;
use TSSG\Works\Utils\Log;

/**
 * Personal calendar feed, subscribed to from Google, Outlook or
 * Apple.
 *
 * URL: https://site.com/tssg/calendar-feed/TOKEN
 *
 * The token is the credential: whoever holds the link reads the
 * schedule it belongs to, the way a calendar app does, with no
 * login. Only its hash is stored, against the person's account, so
 * the link cannot be read back out of the database, and Regenerate
 * or Turn off on My Profile retires it at once.
 *
 * Nothing about the scope is stored with the link. It is worked out
 * from the person's live capabilities on every request: their own
 * work for a Servicer or a CRM User, the scope a manager chose. An
 * account that no longer exists answers 404. A role removed anywhere
 * retires the feed when that request ends (Remove access on the Team
 * tab, and RoleInstaller's deferred pass for the Users screen, wp-cli
 * or another plugin; CalendarService::retireFeed()), so giving the
 * role back does not revive the old link. An owner found here
 * without access answers 404 and is retired on that request, the
 * backstop for a change that fired no role hook.
 *
 * The window runs 30 days back to 180 ahead, capped at 2,000
 * events. The feed carries no METHOD, and each event's DTSTAMP is
 * its row's last change rather than the time of the request, so the
 * same data renders the same bytes and the ETag holds, with a bare
 * 304 to every poll, until something in it changes.
 */
final class CalendarFeedController extends AbstractPublicController
{
    protected static function queryVar(): string
    {
        return 'tssg_calendar_feed';
    }

    protected static function rewriteSlug(): string
    {
        return 'calendar-feed';
    }

    protected static function handle(string $token): void
    {
        $userId = CalendarService::feedUserId($token);

        if ($userId <= 0) {
            self::notFound();
            return;
        }

        // The backstop: a role change through a hook was retired when
        // its request ended, so this catches access lost with no role
        // hook (a role's caps edited, a role deleted) on the first
        // poll since.
        if (!Access::isFieldUser($userId)) {
            CalendarService::retireFeed($userId);
            self::notFound();
            return;
        }

        try {
            $range  = CalendarService::feedWindow();
            $events = CalendarService::icsEvents(
                $userId,
                CalendarService::feedScope($userId),
                $range['from'],
                $range['to'],
                CalendarService::FEED_MAX_EVENTS,
                CalendarService::feedDetail($userId)
            )['events'];

            $body = IcsService::calendar(
                $events,
                null,
                CalendarService::feedName($userId),
                CalendarService::FEED_REFRESH
            );

            self::streamInline($body, 'text/calendar', 'calendar.ics');
        } catch (\Throwable $e) {
            // No body: a calendar app keeps the copy it already has
            // and tries again on its next poll.
            Log::debug('[CalendarFeedController] ' . $e->getMessage());
            status_header(503);
        }
    }

    private static function notFound(): void
    {
        // The result card's stylesheet; the template carries no
        // asset tags of its own.
        PublicAssets::style('tssg-public-result', 'public/public-result.css');

        self::renderPage(
            'public.verify-result',
            [
                'success' => false,
                'title'   => 'Calendar Feed Not Found',
                'heading' => 'Calendar Feed Not Found',
                'message' => 'This calendar link is no longer active. '
                    . 'Get a new one from My Profile.',
            ],
            404
        );
    }
}
