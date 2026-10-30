<?php
// src/Controllers/Admin/CalendarController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Components\VisitScheduleModal;
use TSSG\Works\Controllers\Admin\Abstract\AbstractController;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Crm\Model\Meeting;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Service\CalendarService;

/**
 * The Calendar page.
 *
 * A page of its own rather than the dashboard widget opening in
 * place: the phone's Back button works natively, a reminder can
 * link straight to a day, and the header nav carries it.
 *
 * Field tier, like the dashboard. Every staff account reads its
 * own schedule here, and CalendarService narrows the rows to the
 * viewer's scope, so the page needs no gate beyond the tier.
 *
 * The day rides the URL as &date= and is read in requestedDate()
 * alone. View and scope come from the viewer's calendar prefs, so a
 * shared link opens on the same day in each person's own view. The
 * one exception is a link that names its view for a reason of its
 * own (the widget's needs-log link opens the agenda), honoured for
 * that render only by requestedView() and never saved.
 *
 * The '+' on a day offers only what the viewer may do there, worked
 * out once per request in addOptions(): the page, its region and
 * the dashboard widget all ask it.
 */
final class CalendarController
{
    public const SLUG = 'tssg-calendar';

    /** The service edit page, which a new service from a day opens. */
    private const SERVICE_SLUG = 'tssg-job-service';

    /** addOptions() answers, per viewer, for this request. */
    private static array $addOptions = [];

    public function register(): void
    {
        add_submenu_page(
            AbstractController::HIDDEN_PARENT,
            'Calendar',
            'Calendar',
            Access::capabilityForNavSlug(self::SLUG),
            self::SLUG,
            [$this, 'render']
        );
    }

    /** The slug register() answers, so AdminMenu can place a nav entry behind it. */
    public function pageSlug(): string
    {
        return self::SLUG;
    }

    public function render(): void
    {
        // The page is registered under this capability and core
        // refuses the request before this runs; the check is restated
        // here, where the request is read.
        if (!current_user_can(Access::capabilityForNavSlug(self::SLUG))) {
            wp_die('You do not have permission to access this page.', 'Access denied', ['response' => 403]);
        }

        $viewerId = get_current_user_id();
        $prefs    = CalendarService::prefs($viewerId);

        tssg_works_display_view('admin.modules.calendar.calendar', [
            'pageTitle'     => 'Calendar',
            'view'          => self::requestedView((string) $prefs['view']),
            'date'          => self::requestedDate(),
            'group'         => 'time',
            'pageUrl'       => self::dayUrl(),
            'today'         => CalendarService::today(),
            'timezoneLabel' => self::timezoneLabel(),
            'add'           => self::addOptions($viewerId),
        ]);
    }

    /**
     * What the '+' on a day offers a viewer:
     *
     *   visit       the schedule modal, for someone who may schedule
     *               (a manager, or a CRM User who leads a service)
     *   meeting     the meeting modal, with its client picker
     *   serviceUrl  a signed link to a new service; calendar.js adds
     *               the day as start_date and the day's page as
     *               return_to, so Done comes back here
     *   pageUrl     this page, with no date, for that return trip
     *   visitHint   New service says "then schedule its visits": for
     *               someone who may start a service but leads none,
     *               so Schedule visit is missing and nothing says why
     *   any         whether there is a '+' at all
     *
     * The schedule modal is paid, so its predicate is asked only when
     * the class is there. New service drops out where the service
     * page is ProOverviewController's stand-in, as on the free build.
     * The link's nonce is minted for the signed-in user, who is the
     * viewer every caller passes.
     *
     * @return array{any: bool, visit: bool, meeting: bool, serviceUrl: string, pageUrl: string, visitHint: bool}
     */
    public static function addOptions(int $viewerId): array
    {
        if (isset(self::$addOptions[$viewerId])) {
            return self::$addOptions[$viewerId];
        }

        $visit   = class_exists(VisitScheduleModal::class) && VisitScheduleModal::canSchedule($viewerId);
        $meeting = user_can($viewerId, Access::capabilityForModel(Meeting::class));

        $serviceUrl = '';
        if (Access::available(Access::FEATURE_SERVICES)
            && !ProOverviewController::handles(self::SERVICE_SLUG)
            && user_can($viewerId, Access::capabilityForModel(Service::class))
        ) {
            $serviceUrl = AbstractEditController::newRecordUrl(self::SERVICE_SLUG);
        }

        return self::$addOptions[$viewerId] = [
            'any'        => $visit || $meeting || $serviceUrl !== '',
            'visit'      => $visit,
            'meeting'    => $meeting,
            'serviceUrl' => $serviceUrl,
            'pageUrl'    => self::dayUrl(),
            'visitHint'  => !$visit && $serviceUrl !== '' && class_exists(VisitScheduleModal::class),
        ];
    }

    /**
     * The day the page opens on, from &date=.
     *
     * The page's one superglobal read. It is a read-only screen
     * read, listed in bin/review-gate.php's residue like
     * SettingsController::render: it picks which day a
     * capability-gated screen shows and writes nothing. Anything
     * that is not a real calendar date falls back to today.
     */
    public static function requestedDate(): string
    {
        $raw = isset($_GET['date']) ? sanitize_text_field(wp_unslash((string) $_GET['date'])) : '';

        return self::isDate($raw) ? $raw : CalendarService::today();
    }

    /**
     * The view the page opens in: the saved one, unless &view= names
     * one of CalendarService::VIEWS. The widget's needs-log link asks
     * for the agenda, whose 14 days from the earliest visit always
     * reach yesterday, so every visit it counts is on screen whatever
     * view was used last. Never saved: the root carries it for this
     * render, calendar.js saves a view only when the toggle changes,
     * and its first step writes the address without it. A read-only
     * screen read, listed in
     * bin/review-gate.php's residue like requestedDate().
     */
    public static function requestedView(string $saved): string
    {
        $raw = isset($_GET['view']) ? sanitize_key(wp_unslash((string) $_GET['view'])) : '';

        return $raw !== '' && isset(CalendarService::VIEWS[$raw]) ? $raw : $saved;
    }

    /**
     * The page's URL, opened on $date when it is a real Y-m-d
     * date. The step links' no-JS fallback, the month cells, the
     * widget and the visit and log pages' back link all build
     * their href here.
     */
    public static function dayUrl(string $date = ''): string
    {
        $url = admin_url('admin.php?page=' . self::SLUG);

        return self::isDate($date) ? $url . '&date=' . $date : $url;
    }

    private static function isDate(string $value): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
            return false;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /**
     * The footer line. Every time on the page is site-local, so it
     * names the zone: a region reads with spaces ("America/New
     * York"), and a bare offset reads as UTC with that offset.
     */
    private static function timezoneLabel(): string
    {
        $zone = wp_timezone_string();

        $name = preg_match('/^[+-]\d{2}:\d{2}$/', $zone)
            ? 'UTC' . $zone
            : str_replace('_', ' ', $zone);

        return 'Times are shown in the site time zone, ' . $name . '.';
    }
}
