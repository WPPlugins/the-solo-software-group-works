<?php
// src/Handlers/CalendarHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Controllers\Public\CalendarFeedController;
use TSSG\Works\Service\CalendarService;

/**
 * Calendar AJAX operations, dispatched via action_type:
 *
 *   range   One view's window, rendered: the page's region for
 *           agenda, day, week or month (or the agenda's next
 *           fourteen days, or the agenda of a day picked in the
 *           month or on the week's phone strip), or the dashboard
 *           widget's body. Comes back with the range's label and
 *           its prev and next steps.
 *   detail  One item for the detail sheet.
 *   counts  Items per day across a span, for the month dots.
 *   prefs   Save one calendar pref; the only writer of
 *           tssg_user_calendar_prefs.
 *   feed_token
 *           The personal feed: turn it on or give it a new link,
 *           turn it off, the detail opt-in and a manager's feed
 *           scope. The only writer of tssg_user_calendar_feed_*.
 *
 * Scheduling, moving and the conflict check are visit writes, so
 * they live on ServiceVisitHandler (paid) beside the visit page's
 * own; the calendar only reads.
 *
 * Field tier, so every staff account can read its own schedule.
 * The gate on what comes back is CalendarService: the scope it
 * narrows each window to, and canActOn() inside detail(). There is
 * no licenseFeature(): the calendar core is free, and visit rows
 * are hidden at read time by CalendarEntry::kinds().
 */
final class CalendarHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_calendar';
    }

    protected static function actions(): array
    {
        return ['tssg_calendar' => 'route'];
    }

    public static function route(): array
    {
        $actionType = self::optionalKey('action_type');

        return match ($actionType) {
            'range'      => self::range(),
            'detail'     => self::detail(),
            'counts'     => self::counts(),
            'prefs'      => self::prefs(),
            'feed_token' => self::feedToken(),
            default      => throw new AjaxException('Invalid action type.'),
        };
    }

    /**
     * A view's window as HTML, with its nav. The widget renders
     * its whole body; the page swaps only its region. A part
     * narrows the region: 'more' appends the agenda's next load,
     * 'day' is the agenda of one month cell or one pill of the
     * week's phone strip.
     */
    private static function range(): array
    {
        $view = self::optionalKey('view');
        if (!isset(CalendarService::VIEWS[$view]) && $view !== CalendarService::VIEW_WIDGET) {
            throw new AjaxException('Unknown calendar view.', 400);
        }

        $date  = self::postedDate('date');
        $part  = self::optionalKey('part');
        $group = self::optionalKey('group') ?: 'time';

        $partFits = match ($part) {
            ''      => true,
            'more'  => $view === CalendarService::VIEW_AGENDA,
            'day'   => in_array($view, [CalendarService::VIEW_MONTH, CalendarService::VIEW_WEEK], true),
            default => false,
        };

        if (!$partFits) {
            throw new AjaxException('Unknown calendar part.', 400);
        }

        if (!in_array($group, ['time', 'servicer'], true)) {
            throw new AjaxException('Unknown calendar grouping.', 400);
        }

        if ($view === CalendarService::VIEW_WIDGET) {
            $html = tssg_works_render_view('admin.modules.calendar.partials.widget', [
                'date' => $date,
            ]);
        } else {
            $html = tssg_works_render_view('admin.modules.calendar.partials.region', [
                'view'  => $view,
                'date'  => $date,
                'part'  => $part,
                'group' => $group,
            ]);
        }

        return array_merge(CalendarService::rangeFor($view, $date), ['html' => $html]);
    }

    /**
     * One item for the sheet. A missing item, one the parent guard
     * hides, and one the viewer may not open all read the same, so
     * the answer says nothing about records out of reach.
     */
    private static function detail(): array
    {
        $detail = CalendarService::detail(self::requireInt('entry_id'));

        if ($detail === null) {
            throw new AjaxException('That item is no longer on your calendar.', 404);
        }

        return [
            'html'  => tssg_works_render_view('admin.modules.calendar.partials.detail', [
                'detail' => $detail,
            ]),
            'title' => $detail['title'],
        ];
    }

    /**
     * Items per day for the month grid's dots. The span is capped
     * at the grid's six weeks so a request cannot ask for a year.
     */
    private static function counts(): array
    {
        $from = self::postedDate('from');
        $to   = self::postedDate('to');

        $days = (new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days;

        if ($to <= $from || $days > CalendarService::MONTH_CELLS) {
            throw new AjaxException('Pick a range of up to six weeks.', 400);
        }

        return ['counts' => CalendarService::dayCounts($from, $to)];
    }

    /**
     * Save one pref for the current user. CalendarService owns the
     * keys and values; what it refuses comes back as the message.
     */
    private static function prefs(): array
    {
        $key   = self::optionalKey('key');
        $value = self::optionalString('value');

        try {
            $prefs = CalendarService::savePref(get_current_user_id(), $key, $value);
        } catch (\InvalidArgumentException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'prefs' => $prefs,
            'key'   => $key,
            'value' => $value,
        ];
    }

    /**
     * The current user's feed, by op: 'regenerate' turns it on or
     * gives it a new link (the old one stops at once), 'off' turns
     * it off, 'detail' sets the opt-in, and 'scope' a manager's feed
     * scope. The plain token is in the answer once, as the url, and
     * nowhere else.
     */
    private static function feedToken(): array
    {
        $op     = self::optionalKey('op');
        $value  = self::optionalString('value');
        $userId = get_current_user_id();
        $url    = '';

        try {
            switch ($op) {
                case 'regenerate':
                    $wasOn   = CalendarService::feedState($userId)['on'];
                    $url     = CalendarFeedController::publicUrl(CalendarService::regenerateFeed($userId));
                    $message = $wasOn
                        ? 'New link ready. The old one has stopped working.'
                        : 'Your calendar feed is on.';
                    break;

                case 'off':
                    CalendarService::disableFeed($userId);
                    $message = 'Calendar feed turned off. Its link has stopped working.';
                    break;

                case 'detail':
                    $on = match (strtolower($value)) {
                        '1', 'true'  => true,
                        '0', 'false' => false,
                        default      => throw new AjaxException('That switch is either on or off.', 400),
                    };
                    CalendarService::setFeedDetail($userId, $on);
                    $message = $on
                        ? 'Client names and addresses are in your feed.'
                        : 'Your feed shows titles only, without client names or addresses.';
                    break;

                case 'scope':
                    CalendarService::setFeedScope($userId, $value);
                    $message = 'Feed schedule saved.';
                    break;

                default:
                    throw new AjaxException('Invalid feed action.', 400);
            }
        } catch (\InvalidArgumentException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'feed'    => CalendarService::feedState($userId),
            'url'     => $url,
            'op'      => $op,
            'value'   => $value,
            'message' => $message,
        ];
    }

    /**
     * A posted Y-m-d date that is a real day, or a 400.
     */
    private static function postedDate(string $key): string
    {
        $value = self::optionalString($key);

        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new AjaxException('Pick a valid date.', 400);
        }

        return $value;
    }
}
