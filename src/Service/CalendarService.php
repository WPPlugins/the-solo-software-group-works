<?php
// src/Service/CalendarService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use DateTimeImmutable;
use DateTimeZone;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Edition;
use TSSG\Works\Contracts\DescribesCalendarEntry;
use TSSG\Works\Crm\Components\VisitRescheduleModal;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\AbstractJob;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Crm\Model\JobTask;
use TSSG\Works\Crm\Model\Meeting;
use TSSG\Works\Crm\Model\Project;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Model\ServiceLog;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Repository\CalendarEntryRepository;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettingKeys;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\Crypt;
use TSSG\Works\Utils\FormatUtils;

/**
 * The calendar's read side: the window the page, the widget and
 * the assistant show, its day counts, the needs-log and team lines,
 * one item's detail, the viewer's calendar prefs, and the conflict
 * read behind the booking checks (Part 9). The personal feed's state
 * (its token hash, scope and detail opt-in) lives here too, with the
 * event read the feed and the .ics export share (Part 12).
 *
 * Every read is a bounded range on an index
 * (CalendarEntryRepository::window() and its siblings, overlapping()
 * for conflicts), and a window's rows are labelled in a fixed
 * handful of queries (CalendarEntry::primeDisplay()), never one per
 * row (Part 10).
 *
 * Scoping is explicit and never inside find() (Part 5): a viewer
 * asks for a scope and gets it narrowed to their boundary by
 * effectiveScope(). Managers see any scope, a CRM User their own
 * work and what they lead, anyone else what they hold. Viewer null
 * is the current user; 0 is the system (a task or cron), which is
 * never narrowed and reads no prefs.
 *
 * Today is always current_time('Y-m-d'), bound as a parameter and
 * never CURDATE(): the site's day, not the database server's.
 */
final class CalendarService
{
    public const VIEW_AGENDA = 'agenda';
    public const VIEW_DAY    = 'day';
    public const VIEW_WEEK   = 'week';
    public const VIEW_MONTH  = 'month';
    public const VIEW_WIDGET = 'widget';

    /** The views a person can pick; the widget is never a pref. */
    public const VIEWS = [
        self::VIEW_AGENDA => 'Agenda',
        self::VIEW_DAY    => 'Day',
        self::VIEW_WEEK   => 'Week',
        self::VIEW_MONTH  => 'Month',
    ];

    public const SCOPE_ALL         = 'all';
    public const SCOPE_MINE        = 'mine';
    public const SCOPE_LEAD        = 'lead';
    public const SCOPE_OWN         = 'own';
    public const SCOPE_UNASSIGNED  = 'unassigned';
    public const SCOPE_USER_PREFIX = 'user:';

    /** Rows per load: a day, a week, a 14-day agenda page. */
    public const CAP_DAY    = 200;
    public const CAP_WEEK   = 500;
    public const CAP_AGENDA = 500;

    /**
     * Rows one booking check reads (conflicts()). Only rows that can
     * conflict are read, so the cap is reached only by a span that
     * is full of clashes, and a read past it refuses the booking
     * rather than pass on part of the span.
     */
    public const CAP_CONFLICTS = 200;

    public const AGENDA_DAYS       = 14;
    public const NEEDS_LOG_DAYS    = 14;
    public const NEXT_HORIZON_DAYS = 30;
    public const MONTH_CELLS       = 42;

    /**
     * The personal feed (Part 12): 30 days back to 180 ahead, at
     * most 2,000 events a response, a refresh hint of an hour, and
     * a 32-character token of which only the sha256 is stored.
     */
    public const FEED_DAYS_BACK    = 30;
    public const FEED_DAYS_AHEAD   = 180;
    public const FEED_MAX_EVENTS   = 2000;
    public const FEED_REFRESH      = 'PT1H';
    public const FEED_TOKEN_LENGTH = 32;

    /** leadsAnyService() answers, per user, for this request. */
    private static array $leadsService = [];

    private static ?CalendarEntryRepository $repo = null;

    public static function today(): string
    {
        return current_time('Y-m-d');
    }

    // -- Layers

    /**
     * The Show menu's switches, layer => label and kind: one per
     * kind the apps declare (CalendarEntry::kinds()), its plural the
     * label and, lower-cased, the key; then 'inactive', which brings
     * back skipped and completed rows. Built once.
     *
     * @return array<string, array{label: string, kind: ?string}>
     */
    public static function layers(): array
    {
        static $layers = null;

        if ($layers !== null) {
            return $layers;
        }

        $layers = [];

        foreach (CalendarEntry::kinds() as $kind => $row) {
            $layers[strtolower($row['plural'])] = ['label' => $row['plural'], 'kind' => $kind];
        }

        $layers['inactive'] = ['label' => 'Skipped and completed', 'kind' => null];

        return $layers;
    }

    /**
     * The keys savePref() takes: the view, the scope, one switch per
     * layer and the reminder.
     *
     * @return list<string>
     */
    public static function prefKeys(): array
    {
        $keys = ['view', 'scope'];

        foreach (array_keys(self::layers()) as $layer) {
            $keys[] = 'layer_' . $layer;
        }
        $keys[] = 'remind';

        return $keys;
    }

    // -- Scope

    /** Where a person lands the first time: managers on everyone, CRM Users on their own work. */
    public static function defaultScope(int $userId): string
    {
        if (Access::canViewAllSchedules($userId)) {
            return self::SCOPE_ALL;
        }

        return Access::isCrmUser($userId) ? self::SCOPE_OWN : self::SCOPE_MINE;
    }

    /**
     * The scope a person gets for the one they asked for. A manager
     * may ask for any ('user:N' only for someone who can hold a
     * visit), a CRM User keeps mine, lead and own and gets own for
     * anything else, and anyone else gets mine.
     */
    public static function effectiveScope(int $userId, string $requested): string
    {
        if (Access::canViewAllSchedules($userId)) {
            $scope = self::parseScope($requested);

            if ($scope !== null
                && str_starts_with($scope, self::SCOPE_USER_PREFIX)
                && !Access::isFieldUser(self::scopeUserId($scope))
            ) {
                $scope = null;
            }

            return $scope ?? self::defaultScope($userId);
        }

        if (Access::isCrmUser($userId)) {
            return in_array($requested, [self::SCOPE_MINE, self::SCOPE_LEAD, self::SCOPE_OWN], true)
                ? $requested
                : self::SCOPE_OWN;
        }

        return self::SCOPE_MINE;
    }

    /**
     * Whether the person has a scope to choose: the scope pill
     * shows, and a saved scope counts. It needs FEATURE_TEAM, since
     * without a team there is no one else to scope to, and then a
     * manager, or a CRM User who leads a live service. Anyone else's
     * boundary is fixed. Cheap per call: the lead check is
     * remembered for the request.
     */
    public static function hasScopeChoice(int $userId): bool
    {
        if ($userId <= 0 || !Access::available(Access::FEATURE_TEAM)) {
            return false;
        }

        return Access::canViewAllSchedules($userId)
            || (Access::isCrmUser($userId) && self::leadsAnyService($userId));
    }

    /**
     * The scope pill's options, scope => label; empty when there is
     * no pill to show (hasScopeChoice()). Managers get every scope
     * and each person who can hold a visit; a CRM User who leads a
     * service gets Mine, My services and Both.
     *
     * @return array<string, string>
     */
    public static function scopeOptions(int $userId): array
    {
        if (!self::hasScopeChoice($userId)) {
            return [];
        }

        if (Access::canViewAllSchedules($userId)) {
            $options = [
                self::SCOPE_ALL  => 'Everyone',
                self::SCOPE_MINE => 'Mine',
                self::SCOPE_LEAD => 'My services',
            ];

            foreach (UserSettings::fieldUserOptions() as $id => $name) {
                if ((int) $id !== $userId) {
                    $options[self::SCOPE_USER_PREFIX . (int) $id] = $name;
                }
            }

            $options[self::SCOPE_UNASSIGNED] = 'Unassigned';

            return $options;
        }

        return [
            self::SCOPE_MINE => 'Mine',
            self::SCOPE_LEAD => 'My services',
            self::SCOPE_OWN  => 'Both',
        ];
    }

    /**
     * The scope a saved pref stands for now: one the pill offers.
     * effectiveScope() narrows it to the person's boundary, and this
     * narrows it to their choices, so the pill, the stored pref and
     * the rows drawn agree. Without a choice it is the default. A
     * manager's pill has no Both, and offers their own schedule as
     * Mine rather than by name.
     *
     * prefs() reads through here and leaves the stored value as it
     * is, so a choice that lapses with the Team license comes back
     * with it; meanwhile the page reads the default (a manager's is
     * everyone, the Team feature being what narrows it to anyone
     * else). The feed reads its own stored choice through
     * feedScope(), which keeps a narrowed manager narrow. Explicit
     * scopes (the assistant's 'own') go through effectiveScope()
     * alone.
     */
    private static function pillScope(int $userId, string $requested): string
    {
        if (!self::hasScopeChoice($userId)) {
            return self::defaultScope($userId);
        }

        $scope = self::effectiveScope($userId, $requested);

        if (Access::canViewAllSchedules($userId)) {
            if ($scope === self::SCOPE_OWN) {
                return self::defaultScope($userId);
            }

            if ($scope === self::SCOPE_USER_PREFIX . $userId) {
                return self::SCOPE_MINE;
            }
        }

        return $scope;
    }

    /**
     * Whether the user leads at least one live service, in one
     * query, remembered for the request. Trashed and draft services
     * do not count, as the default list view leaves them out.
     */
    public static function leadsAnyService(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        if (!array_key_exists($userId, self::$leadsService)) {
            $repo = Service::repo();

            self::$leadsService[$userId] = $repo !== null && $repo->execute(
                $repo->query()
                    ->filter('type', Service::TYPE)
                    ->filter('assigned_to', $userId)
                    ->excludeDeleted()
                    ->excludeDrafts()
                    ->limit(1)
            ) !== [];
        }

        return self::$leadsService[$userId];
    }

    // -- Prefs (Part 13)

    /**
     * The person's calendar prefs with every key filled: the view,
     * the scope as pillScope() reads it now (a role change or a lead
     * given up since it was saved narrows it; a lapsed Team license
     * sets it back to the default until the license returns), the
     * layer switches and the Remind me switch, plus any other stored
     * key untouched. The system (0) gets the defaults.
     *
     * @return array{view: string, scope: string, layers: array{visits: bool, meetings: bool, tasks: bool, projects: bool, inactive: bool}, remind: bool}
     */
    public static function prefs(int $userId): array
    {
        $stored = self::storedPrefs($userId);
        $layers = is_array($stored['layers'] ?? null) ? $stored['layers'] : [];

        $view = (string) ($stored['view'] ?? '');
        if (!isset(self::VIEWS[$view])) {
            $view = self::VIEW_AGENDA;
        }

        $scope = $userId > 0 && isset($stored['scope'])
            ? self::pillScope($userId, (string) $stored['scope'])
            : self::defaultScope($userId);

        $switches = [];
        foreach (array_keys(self::layers()) as $layer) {
            $switches[$layer] = array_key_exists($layer, $layers) ? (bool) $layers[$layer] : true;
        }

        return array_merge($stored, [
            'view'   => $view,
            'scope'  => $scope,
            'layers' => $switches,
            'remind' => array_key_exists('remind', $stored) ? (bool) $stored['remind'] : true,
        ]);
    }

    /**
     * Save one pref and return the prefs as they now read. Only that
     * key changes; every other stored key, including ones a later
     * feature adds, stays as it was. A scope is stored as
     * pillScope() narrows it, and only by someone with a choice.
     *
     * The prefs are one meta array, so each save reads it again from
     * the database first, past the request's meta cache: two quick
     * switches each save their own request, and a read primed when
     * the request began would put back what the other just changed.
     *
     * @throws \InvalidArgumentException with a message to show, on an
     *         unknown key or a value the key does not take
     */
    public static function savePref(int $userId, string $key, string $value): array
    {
        if ($userId <= 0) {
            throw new \InvalidArgumentException('Sign in to change your calendar settings.');
        }

        if (!in_array($key, self::prefKeys(), true)) {
            throw new \InvalidArgumentException('That calendar setting does not exist.');
        }

        if ($key === 'scope' && !self::hasScopeChoice($userId)) {
            throw new \InvalidArgumentException('There is no schedule choice to make.');
        }

        wp_cache_delete($userId, 'user_meta');
        $stored = self::storedPrefs($userId);

        if ($key === 'view') {
            if (!isset(self::VIEWS[$value])) {
                throw new \InvalidArgumentException('Choose Agenda, Day, Week or Month.');
            }
            $stored['view'] = $value;
        } elseif ($key === 'scope') {
            $stored['scope'] = self::pillScope($userId, $value);
        } else {
            $on = self::switchValue($value);
            if ($on === null) {
                throw new \InvalidArgumentException('That switch is either on or off.');
            }

            if ($key === 'remind') {
                $stored['remind'] = $on;
            } else {
                $stored['layers'] = is_array($stored['layers'] ?? null) ? $stored['layers'] : [];
                $stored['layers'][substr($key, strlen('layer_'))] = $on;
            }
        }

        UserSettings::set(UserSettingKeys::CALENDAR_PREFS, $stored, $userId);

        return self::prefs($userId);
    }

    /**
     * Whether the person wants reminders about the visits they hold.
     * ServiceReminderGates::visitActive() asks this for a staff
     * recipient; a client's reminder never does.
     */
    public static function remindsVisits(int $userId): bool
    {
        $stored = self::storedPrefs($userId);

        return array_key_exists('remind', $stored) ? (bool) $stored['remind'] : true;
    }

    // -- Feed (Part 12)

    /**
     * The feed's days, [from, to): FEED_DAYS_BACK before today
     * through FEED_DAYS_AHEAD after it, today's own day included.
     *
     * @return array{from: string, to: string}
     */
    public static function feedWindow(): array
    {
        $today = self::today();

        return [
            'from' => self::addDays($today, -self::FEED_DAYS_BACK),
            'to'   => self::addDays($today, self::FEED_DAYS_AHEAD + 1),
        ];
    }

    /**
     * The scope a person's feed reads, worked out from their live
     * capabilities on every request, never stored for anyone but a
     * manager: a CRM User gets their own work, a Servicer what they
     * hold. A manager gets the feed scope they chose, narrowed the
     * same way, while they still have a choice. A chosen person who
     * has since lost field access narrows to the manager's own work,
     * never to the default (everyone's schedule); the choice stays
     * stored, since clearing it would read as never chose.
     *
     * Without one (no Team feature: the free build, a lapsed
     * license), a manager who chose anything narrower than everyone
     * reads their own work, the scope of the download beside the
     * picker, rather than widening to everyone's schedule they can
     * no longer narrow; only one who never chose, or chose everyone,
     * reads their default. The stored choice stays, so it comes back
     * with the Team feature.
     */
    public static function feedScope(int $userId): string
    {
        if (!Access::canViewAllSchedules($userId)) {
            return self::effectiveScope($userId, self::SCOPE_OWN);
        }

        $chosen = self::storedPrefs($userId)['feed_scope'] ?? null;

        if (!is_string($chosen)) {
            return self::defaultScope($userId);
        }

        if (self::hasScopeChoice($userId)) {
            $scope  = self::effectiveScope($userId, $chosen);
            $parsed = self::parseScope($chosen);

            if ($parsed !== null && str_starts_with($parsed, self::SCOPE_USER_PREFIX) && $scope !== $parsed) {
                return self::effectiveScope($userId, self::SCOPE_OWN);
            }

            return $scope;
        }

        return $chosen === self::SCOPE_ALL
            ? self::defaultScope($userId)
            : self::effectiveScope($userId, self::SCOPE_OWN);
    }

    /**
     * Whether the person holds any feed state retireFeed() would
     * clear: the link's hash, the detail opt-in or a manager's
     * feed_scope. A role change retires the feed only when there is
     * one to retire (RoleInstaller).
     */
    public static function hasFeedState(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        return (string) UserSettings::get(UserSettingKeys::CALENDAR_FEED_HASH, '', $userId) !== ''
            || self::feedDetail($userId)
            || array_key_exists('feed_scope', self::storedPrefs($userId));
    }

    /** Whether the person opted in to client names and places in their feed. */
    public static function feedDetail(int $userId): bool
    {
        return (string) UserSettings::get(UserSettingKeys::CALENDAR_FEED_DETAIL, '', $userId) === '1';
    }

    /**
     * What My Profile shows: whether the feed is on, the detail
     * opt-in, the scope it reads, and the scope picker's options
     * (managers only; empty for everyone else).
     *
     * When the feed reads a scope the picker does not offer (a
     * chosen person who lost field access, feedScope()), that scope
     * joins the options as scopeFallback, so the picker shows what
     * the feed serves; the view draws it disabled, since it is not a
     * choice to save. sharesEveryone says a manager with no picker
     * (no Team feature) reads everyone's schedule while other staff
     * accounts exist, which the panel says in a line, since the
     * download beside it is the person's own work.
     *
     * @return array{on: bool, detail: bool, scope: string, scopeOptions: array<string, string>, scopeFallback: string, sharesEveryone: bool}
     */
    public static function feedState(int $userId): array
    {
        $hash    = (string) UserSettings::get(UserSettingKeys::CALENDAR_FEED_HASH, '', $userId);
        $scope   = self::feedScope($userId);
        $options = Access::canViewAllSchedules($userId) ? self::scopeOptions($userId) : [];

        $fallback = '';
        if ($options !== [] && !array_key_exists($scope, $options)) {
            $fallback = $scope;
            $options  = [
                $scope => $scope === self::SCOPE_OWN
                    ? 'Your own work (the person you chose no longer has field access)'
                    : 'Your own work',
            ] + $options;
        }

        return [
            'on'             => $userId > 0 && $hash !== '',
            'detail'         => self::feedDetail($userId),
            'scope'          => $scope,
            'scopeOptions'   => $options,
            'scopeFallback'  => $fallback,
            'sharesEveryone' => $options === []
                && $scope === self::SCOPE_ALL
                && count(UserSettings::fieldUserOptions()) > 1,
        ];
    }

    /**
     * Turn the feed on, or give it a new link: a fresh token whose
     * hash replaces the stored one, so the old URL stops working at
     * once. The token is returned for the link and kept nowhere.
     *
     * @throws \InvalidArgumentException when the person is not staff
     */
    public static function regenerateFeed(int $userId): string
    {
        if ($userId <= 0 || !Access::isFieldUser($userId)) {
            throw new \InvalidArgumentException('Sign in to turn on your calendar feed.');
        }

        $token = Crypt::urlToken(self::FEED_TOKEN_LENGTH);
        UserSettings::set(UserSettingKeys::CALENDAR_FEED_HASH, hash('sha256', $token), $userId);

        return $token;
    }

    /** Turn the feed off: the hash goes, so its link answers 404. */
    public static function disableFeed(int $userId): void
    {
        UserSettings::delete(UserSettingKeys::CALENDAR_FEED_HASH, $userId);
    }

    /**
     * Retire a feed for good when its owner loses CRM access: the
     * link, the detail opt-in and a manager's feed scope all go, so
     * giving the account a role again (a shared crew login, a worker
     * who comes back) does not revive the old link or what it showed.
     * Field grants are stripped on a role change for the same reason.
     * TeamRoleHandler calls it on Remove access. A role removed
     * anywhere else (the Users screen, wp-cli, another plugin) is
     * settled when that request ends (RoleInstaller's deferred pass,
     * which reads the final capabilities). The feed calls it too when
     * it finds its owner without access, the backstop for a change
     * that fires no role hook: a role's caps edited, a role deleted.
     */
    public static function retireFeed(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        self::disableFeed($userId);
        self::setFeedDetail($userId, false);

        wp_cache_delete($userId, 'user_meta');
        $stored = self::storedPrefs($userId);

        if (array_key_exists('feed_scope', $stored)) {
            unset($stored['feed_scope']);
            UserSettings::set(UserSettingKeys::CALENDAR_PREFS, $stored, $userId);
        }
    }

    public static function setFeedDetail(int $userId, bool $on): void
    {
        if ($on) {
            UserSettings::set(UserSettingKeys::CALENDAR_FEED_DETAIL, '1', $userId);
        } else {
            UserSettings::delete(UserSettingKeys::CALENDAR_FEED_DETAIL, $userId);
        }
    }

    /**
     * Save a manager's feed scope, as 'feed_scope' in the prefs
     * array. Read again past the meta cache before the write, as
     * savePref() does, so a pref saved in another request stays.
     *
     * @throws \InvalidArgumentException when there is no choice to
     *         make, or the scope is not one of the picker's
     */
    public static function setFeedScope(int $userId, string $scope): void
    {
        if (!Access::canViewAllSchedules($userId) || !self::hasScopeChoice($userId)) {
            throw new \InvalidArgumentException('There is no feed schedule to choose.');
        }

        if (!array_key_exists($scope, self::scopeOptions($userId))) {
            throw new \InvalidArgumentException('Choose one of the listed schedules.');
        }

        wp_cache_delete($userId, 'user_meta');
        $stored = self::storedPrefs($userId);

        $stored['feed_scope'] = $scope;

        UserSettings::set(UserSettingKeys::CALENDAR_PREFS, $stored, $userId);
    }

    /**
     * Whose feed a token opens, or 0. The token is checked for shape
     * first, then found by its hash in one meta lookup. That lookup
     * compares under the column's collation, which ignores case, so
     * the owner's stored hash is confirmed byte for byte with
     * hash_equals() before the id is trusted.
     */
    public static function feedUserId(string $token): int
    {
        if (!preg_match('/^[A-Za-z0-9]{' . self::FEED_TOKEN_LENGTH . '}$/', $token)) {
            return 0;
        }

        $hash = hash('sha256', $token);
        $id   = UserSettings::userIdWithValue(UserSettingKeys::CALENDAR_FEED_HASH, $hash);

        if ($id <= 0) {
            return 0;
        }

        $stored = (string) UserSettings::get(UserSettingKeys::CALENDAR_FEED_HASH, '', $id);

        return hash_equals($stored, $hash) ? $id : 0;
    }

    /**
     * The calendar's name in the app it is subscribed in: the
     * company, then the person, as 'Acme Lawn - Dana Reyes'. With
     * no company set, the product's name stands in. Plain text:
     * IcsService escapes it for iCalendar.
     */
    public static function feedName(int $userId): string
    {
        $company = trim(Settings::companyName()) ?: Edition::name();
        $person  = trim(UserSettings::displayName($userId));

        return $person !== '' ? $company . ' - ' . $person : $company;
    }

    /**
     * The feed's and the export's events for [from, to), in the
     * staff mapping (CalendarEntry::toIcsEvent()): every kind the
     * person may see, skipped and completed rows included, read and
     * labelled in the window's fixed handful of queries, with the
     * places read only for the detail opt-in.
     *
     * At most $limit rows are read (icsEntries()), and a full range
     * that runs through today gives up its oldest past rows first.
     *
     * A uid is one event. Should two rows share one (a reschedule
     * caught mid-write), the one with the higher sequence takes the
     * earlier one's place.
     *
     * @return array{events: IcsEvent[], truncated: bool}
     */
    public static function icsEvents(int $userId, string $scope, string $from, string $to, int $limit, bool $detail): array
    {
        $window = self::icsEntries($userId, $scope, $from, $to, $limit);

        CalendarEntry::primeDisplay($window['entries'], 0, self::today(), $detail);

        $events    = [];
        $sequences = [];

        foreach ($window['entries'] as $entry) {
            $event = $entry->toIcsEvent($detail);
            $uid   = $event->uid;

            if (isset($sequences[$uid]) && $event->sequence <= $sequences[$uid]) {
                continue;
            }

            $events[$uid]    = $event;
            $sequences[$uid] = $event->sequence;
        }

        return ['events' => array_values($events), 'truncated' => $window['truncated']];
    }

    /**
     * The rows behind icsEvents(), at most $limit, unprimed, in
     * order of start.
     *
     * A subscribed calendar is read for what is coming, so a range
     * that runs through today is read from today on first, and the
     * past fills only the room that leaves, latest first: a range
     * holding more than $limit rows loses its oldest past rows
     * before any upcoming one. A project running through today
     * comes back from both reads and is kept once. A range wholly
     * before or after today is one read, cut at its far end.
     *
     * @return array{entries: CalendarEntry[], truncated: bool}
     */
    private static function icsEntries(int $userId, string $scope, string $from, string $to, int $limit): array
    {
        $limit   = max(1, $limit);
        $today   = self::today();
        // Nothing here shows a total, so a truncated read runs no
        // COUNT ('count' => false): on a large site that count is
        // most of a poll's database time.
        $options = [
            'scope'    => $scope,
            'kinds'    => self::kindsFor($userId),
            'inactive' => true,
            'limit'    => $limit,
            'prime'    => false,
            'count'    => false,
        ];

        if (!($from < $today && $today < $to)) {
            $window = self::window($from, $to, $options, $userId);

            return ['entries' => $window['entries'], 'truncated' => $window['truncated']];
        }

        $ahead = self::window($today, $to, $options, $userId);
        $room  = $limit - count($ahead['entries']);

        // The rows already read, and how many of them the past read
        // will meet again: only a project starts before today and
        // still reaches into it.
        $read    = [];
        $carried = 0;

        foreach ($ahead['entries'] as $entry) {
            $read[(int) $entry->id] = true;

            if ((string) $entry->starts_at < $today . ' 00:00:00') {
                $carried++;
            }
        }

        // The ahead read filled the cap and holds nothing the past
        // read would meet again: there is no room for an earlier
        // row, so it is not read. Earlier rows may exist, so the
        // feed counts as cut.
        if ($room <= 0 && $carried === 0) {
            return [
                'entries'   => $ahead['entries'],
                'truncated' => $ahead['truncated'] || count($ahead['entries']) >= $limit,
            ];
        }

        $past = self::window($from, $today, [
            'limit'  => max(1, $room + $carried),
            'latest' => true,
        ] + $options, $userId);

        $earlier = array_values(array_filter(
            $past['entries'],
            static fn(CalendarEntry $entry): bool => !isset($read[(int) $entry->id])
        ));

        $truncated = $ahead['truncated'] || $past['truncated'] || count($earlier) > $room;
        $entries   = array_merge(array_slice($earlier, 0, max(0, $room)), $ahead['entries']);

        // Back in order of start, as one read would have them, so a
        // window under the cap renders as it always has.
        usort($entries, static function (CalendarEntry $a, CalendarEntry $b): int {
            return [(string) $a->starts_at, (int) $a->id] <=> [(string) $b->starts_at, (int) $b->id];
        });

        return ['entries' => $entries, 'truncated' => $truncated];
    }

    // -- Kinds and layers

    /**
     * The kinds this person may see, narrowed to the layers that
     * are on (null: every layer). Each kind needs its license
     * feature (CalendarEntry::kinds(), checked at read time), and then
     * visits need the field tier and the rest the core tier. The
     * system (0) sees every kind its build and license carry.
     *
     * @param array<string, bool>|null $layers
     * @return string[]
     */
    public static function kindsFor(int $userId, ?array $layers = null): array
    {
        $kinds = [];

        foreach (self::layers() as $layer => $def) {
            $kind = $def['kind'];

            if ($kind === null || ($layers !== null && empty($layers[$layer]))) {
                continue;
            }

            if (self::canSeeKind($userId, $kind)) {
                $kinds[] = $kind;
            }
        }

        return $kinds;
    }

    /**
     * The Show menu's switches for this person, layer => label: one
     * per kind they can see, then Skipped and completed. Visits is
     * missing wherever FEATURE_SERVICES is, and with it the only
     * thing that can be skipped, so that last switch reads Completed
     * there (the free build, a lapsed Services license). With no kind
     * to see at all (a Servicer on a lapsed license, a field-only
     * account on the free build) it would control nothing, so the
     * menu has no switches.
     *
     * @return array<string, string>
     */
    public static function layerOptions(int $userId): array
    {
        $visible = self::kindsFor($userId);
        $options = [];

        if ($visible === []) {
            return $options;
        }

        foreach (self::layers() as $layer => $def) {
            if ($def['kind'] === null || in_array($def['kind'], $visible, true)) {
                $options[$layer] = $def['label'];
            }
        }

        if (isset($options['inactive']) && !in_array(CalendarEntry::KIND_VISIT, $visible, true)) {
            $options['inactive'] = 'Completed';
        }

        return $options;
    }

    /**
     * The content layers this person can see but has switched off,
     * as the Show menu labels them, in its order. Skipped and
     * completed is left out: it mutes rows, it hides no kind.
     *
     * @return list<string>
     */
    public static function hiddenLayers(int $userId): array
    {
        $layers = self::prefs($userId)['layers'];
        $hidden = [];

        foreach (self::layerOptions($userId) as $layer => $label) {
            if (self::layers()[$layer]['kind'] !== null && empty($layers[$layer] ?? true)) {
                $hidden[] = $label;
            }
        }

        return $hidden;
    }

    /**
     * What an empty widget, agenda or day adds when layers are off,
     * so a hidden layer never reads as an empty schedule: 'Visits are
     * hidden. Turn them on under Show.' The widget has no Show menu of
     * its own, so it points at the calendar's. '' when nothing is
     * hidden.
     */
    public static function hiddenNote(int $userId, bool $onCalendar = true): string
    {
        $hidden = self::hiddenLayers($userId);

        if ($hidden === []) {
            return '';
        }

        $last  = array_pop($hidden);
        $names = $hidden === [] ? $last : implode(', ', $hidden) . ' and ' . $last;

        return $names . ' are hidden. Turn them on under Show'
            . ($onCalendar ? '.' : ' on the calendar.');
    }

    /**
     * Whether the current viewer's visits are hidden by a lapsed
     * license and they cannot act on the pricing link: a build that
     * carries visits, a license that does not cover them, a viewer
     * below core (a Servicer). Their schedule is mostly visits, so
     * the widget's empty day, the agenda and the Day view say why
     * (the strip-listed visits-locked-note partial), as the Show
     * menu's locked row does.
     */
    public static function visitsLocked(): bool
    {
        return Access::carries(Access::FEATURE_SERVICES)
            && !Access::allows(Access::FEATURE_SERVICES)
            && !Access::can(Access::CAP_CORE);
    }

    // -- Ranges

    /**
     * The days a view shows for a date, its nav label and the dates
     * its arrows go to. $from and $to are [from, to). An unknown
     * view is the agenda, and a date that does not parse is today.
     *
     * @return array{view: string, date: string, from: string, to: string, label: string, prev: string, next: string, today: string}
     */
    public static function rangeFor(string $view, string $date): array
    {
        $today = self::today();
        $date  = self::isDate($date) ? $date : $today;

        switch ($view) {
            case self::VIEW_DAY:
                $from  = $date;
                $to    = self::addDays($date, 1);
                $label = FormatUtils::date($date, 'D, M j');
                $prev  = self::addDays($date, -1);
                $next  = $to;
                break;

            // The week holding the date, from the site's first day of
            // the week, as the month's rows run. The steps go a week
            // either way from the date itself, so the day picked on a
            // phone's strip keeps its weekday.
            case self::VIEW_WEEK:
                $from  = self::weekStart($date);
                $to    = self::addDays($from, 7);
                $label = self::spanLabel($from, self::addDays($to, -1));
                $prev  = self::addDays($date, -7);
                $next  = self::addDays($date, 7);
                break;

            case self::VIEW_MONTH:
                $grid  = self::monthGrid($date);
                $from  = $grid['first'];
                $to    = self::addDays($from, self::MONTH_CELLS);
                $label = $grid['label'];
                $prev  = self::addMonths($date, -1);
                $next  = self::addMonths($date, 1);
                break;

            case self::VIEW_WIDGET:
                $from  = self::weekStart($date);
                $to    = self::addDays($from, 7);
                $label = self::dayLabel($date, $today);
                $prev  = self::addDays($date, -1);
                $next  = self::addDays($date, 1);
                break;

            default:
                $view  = self::VIEW_AGENDA;
                $from  = $date;
                $to    = self::addDays($date, self::AGENDA_DAYS);
                $label = self::spanLabel($from, self::addDays($to, -1));
                $prev  = self::addDays($date, -self::AGENDA_DAYS);
                $next  = $to;
        }

        return [
            'view'  => $view,
            'date'  => $date,
            'from'  => $from,
            'to'    => $to,
            'label' => $label,
            'prev'  => $prev,
            'next'  => $next,
            'today' => $today,
        ];
    }

    /** The first day of the week holding $date, by the site's start_of_week. */
    public static function weekStart(string $date): string
    {
        $day   = self::parseDay($date) ?? self::parseDay(self::today());
        $first = ((int) get_option('start_of_week', 0) % 7 + 7) % 7;
        $back  = ((int) $day->format('w') - $first + 7) % 7;

        return $day->modify('-' . $back . ' days')->format('Y-m-d');
    }

    /**
     * The month view's grid: six weeks from the start of the week
     * holding the 1st, so every month fits.
     *
     * @return array{first: string, days: string[], month: string, label: string}
     */
    public static function monthGrid(string $date): array
    {
        $day          = self::parseDay($date) ?? self::parseDay(self::today());
        $firstOfMonth = $day->format('Y-m-01');
        $first        = self::weekStart($firstOfMonth);

        $days = [];
        for ($i = 0; $i < self::MONTH_CELLS; $i++) {
            $days[] = self::addDays($first, $i);
        }

        return [
            'first' => $first,
            'days'  => $days,
            'month' => $day->format('Y-m'),
            'label' => FormatUtils::date($firstOfMonth, 'F Y'),
        ];
    }

    // -- Reads

    /**
     * The entries of [from, to) for a viewer, in order of start.
     *
     * Options: 'scope' (default the viewer's pref, narrowed by
     * effectiveScope(); 'user:N' allowed), 'kinds' (default the
     * layers that are on, always within kindsFor()), 'inactive'
     * (default the Skipped and completed layer), 'limit' (default
     * CAP_WEEK), 'spansOnly' (only rows of multi-day visits, and
     * of those only a span's first day, any day opening a week
     * counted from $from, and today's: what a month's bars start on
     * and open), 'latest'
     * (rows latest first, so the limit drops the earliest),
     * 'timedFirst' (timed rows ahead of all-day ones, for one day's
     * read: past the cap the day's untimed rows are dropped, never
     * its timed schedule; the rows come back out of start order, so
     * the caller partitions them, as partitionDay() does),
     * 'prime' (default true: labels, links and overlaps) and 'count'
     * (default true; false skips the COUNT a truncated read runs for
     * "+N more", so total is only the rows read, for a caller that
     * never shows it).
     *
     * One more row than the limit is read; when it comes back, the
     * window is truncated and total is the full count.
     *
     * @return array{entries: CalendarEntry[], truncated: bool, total: int, scope: string}
     */
    public static function window(string $from, string $to, array $options = [], ?int $viewerId = null): array
    {
        $query = self::resolveQuery($options, $viewerId);
        $limit = max(1, (int) ($options['limit'] ?? self::CAP_WEEK));
        $spans = !empty($options['spansOnly']);

        $result = ['entries' => [], 'truncated' => false, 'total' => 0, 'scope' => $query['scope']];

        if (!self::isDate($from) || !self::isDate($to) || $to <= $from) {
            return $result;
        }

        $entries = self::repo()->window(
            $query['repoScope'],
            $query['userId'],
            $query['kinds'],
            $from . ' 00:00:00',
            $to . ' 00:00:00',
            $limit + 1,
            $query['inactive'],
            $spans,
            !empty($options['latest']),
            !empty($options['timedFirst'])
        );

        $total     = count($entries);
        $truncated = $total > $limit;

        if ($truncated) {
            $entries = array_slice($entries, 0, $limit);
        }

        if ($truncated && ($options['count'] ?? true)) {
            $total   = self::repo()->countWindow(
                $query['repoScope'],
                $query['userId'],
                $query['kinds'],
                $from . ' 00:00:00',
                $to . ' 00:00:00',
                $query['inactive'],
                $spans
            );
        }

        if ($options['prime'] ?? true) {
            CalendarEntry::primeDisplay($entries, $query['viewer'], self::today());
            self::markOverlaps($entries);
        }

        return [
            'entries'   => $entries,
            'truncated' => $truncated,
            'total'     => $total,
            'scope'     => $query['scope'],
        ];
    }

    /**
     * Rows per day over [from, to), projects aside, with the same
     * options as window() ('limit', 'spansOnly' and 'prime' aside).
     *
     * @return array<string, int> Y-m-d => rows
     */
    public static function dayCounts(string $from, string $to, array $options = [], ?int $viewerId = null): array
    {
        return self::dayCountsSplit($from, $to, $options, $viewerId)['all'];
    }

    /**
     * dayCounts(), with the rows that are not a day of a multi-day
     * visit counted apart, from the same read: the month grid's dots
     * count those, its bars standing for the rest.
     *
     * @return array{all: array<string, int>, single: array<string, int>}
     */
    public static function dayCountsSplit(string $from, string $to, array $options = [], ?int $viewerId = null): array
    {
        if (!self::isDate($from) || !self::isDate($to) || $to <= $from) {
            return ['all' => [], 'single' => []];
        }

        $query = self::resolveQuery($options, $viewerId);
        $kinds = array_values(array_diff($query['kinds'], [CalendarEntry::KIND_PROJECT]));

        return self::repo()->dayCountsSplit(
            $query['repoScope'],
            $query['userId'],
            $kinds,
            $from . ' 00:00:00',
            $to . ' 00:00:00',
            $query['inactive']
        );
    }

    /**
     * Scheduled visits whose last day fell in the past
     * NEEDS_LOG_DAYS days and still wait for a completed log, in
     * the viewer's scope ('scope' option, else their pref). Layers
     * play no part; a viewer who cannot see visits gets zero.
     *
     * @return array{count: int, earliest: string}
     */
    public static function needsLog(?int $viewerId = null, array $options = []): array
    {
        $query = self::resolveQuery($options, $viewerId);

        if (!in_array(CalendarEntry::KIND_VISIT, self::kindsFor($query['viewer']), true)) {
            return ['count' => 0, 'earliest' => ''];
        }

        $today = self::today();

        return self::repo()->needsLog(
            $query['repoScope'],
            $query['userId'],
            self::addDays($today, -self::NEEDS_LOG_DAYS) . ' 00:00:00',
            $today . ' 00:00:00'
        );
    }

    /**
     * The managers' team line for today: visits scheduled or done,
     * how many pairs of blocking items overlap for one person, and
     * how many scheduled visits nobody holds (no servicer and no
     * lead to fall back on, or left unassigned on purpose).
     * Null unless the viewer picked Everyone on the scope pill, which
     * takes the Team feature (hasScopeChoice()), sees every schedule,
     * and can see visits at all: on a build or license without a
     * team, a manager's 'all' is only the default for a schedule of
     * one, and without the visit layer there is nothing to count.
     * Read unscoped, in one query, with no labels.
     *
     * The read is timed first, as Day's is: untimed visits all
     * start at midnight, and in start order a busy day's would fill
     * the read and push out the timed rows, the only ones that can
     * overlap. Past CAP_DAY rows the read is cut, so the visits are
     * counted in the database instead. A cut read that reached an
     * untimed row has every timed one, so its overlaps are exact;
     * only a day with more than CAP_DAY timed rows makes them a
     * lower bound ('partial'). A cut read counts the unassigned in
     * the database too, on the Unassigned scope's own predicate.
     *
     * @return array{visits: int, overlaps: int, partial: bool, unassigned: int}|null
     */
    public static function teamToday(?int $viewerId = null): ?array
    {
        $viewer = $viewerId ?? get_current_user_id();

        if (
            !self::hasScopeChoice($viewer)
            || !in_array(CalendarEntry::KIND_VISIT, self::kindsFor($viewer), true)
            || !Access::canViewAllSchedules($viewer)
            || self::prefs($viewer)['scope'] !== self::SCOPE_ALL
        ) {
            return null;
        }

        $today  = self::today();
        $window = self::window($today, self::addDays($today, 1), [
            'scope'    => self::SCOPE_ALL,
            'kinds'    => [CalendarEntry::KIND_VISIT, CalendarEntry::KIND_MEETING],
            'inactive' => true,
            'limit'      => self::CAP_DAY,
            'prime'      => false,
            'count'      => false,
            'timedFirst' => true,
        ], 0);

        $visits     = 0;
        $unassigned = 0;
        $blocking   = [];
        $sawUntimed = false;

        foreach ($window['entries'] as $entry) {
            $sawUntimed = $sawUntimed || (int) $entry->all_day;

            if ($entry->kind === CalendarEntry::KIND_VISIT
                && in_array($entry->status, [ServiceVisit::STATUS_SCHEDULED, ServiceVisit::STATUS_COMPLETED], true)
            ) {
                $visits++;

                if ($entry->status === ServiceVisit::STATUS_SCHEDULED && (int) $entry->user_id <= 0) {
                    $unassigned++;
                }
            }

            if ((int) $entry->blocks_time) {
                $blocking[] = $entry;
            }
        }

        if ($window['truncated']) {
            $visits = self::repo()->countLiveVisits(
                self::SCOPE_ALL,
                0,
                $today . ' 00:00:00',
                self::addDays($today, 1) . ' 00:00:00'
            );
            $unassigned = self::repo()->countLiveVisits(
                self::SCOPE_UNASSIGNED,
                0,
                $today . ' 00:00:00',
                self::addDays($today, 1) . ' 00:00:00'
            );
        }

        return [
            'visits'     => $visits,
            'overlaps'   => self::markOverlaps($blocking),
            'partial'    => $window['truncated'] && !$sawUntimed,
            'unassigned' => $unassigned,
        ];
    }

    /**
     * The first entry starting after $date, within
     * NEXT_HORIZON_DAYS, primed: the widget's "Next:" on an empty
     * day. Skipped and completed rows are not what comes next, so
     * they stay out unless the 'inactive' option asks for them. A
     * project already under way started before, so it is passed
     * over.
     */
    public static function nextAfter(string $date, array $options = [], ?int $viewerId = null): ?CalendarEntry
    {
        if (!self::isDate($date)) {
            return null;
        }

        $query = self::resolveQuery($options + ['inactive' => false], $viewerId);
        $from  = self::addDays($date, 1);

        $entries = self::repo()->window(
            $query['repoScope'],
            $query['userId'],
            $query['kinds'],
            $from . ' 00:00:00',
            self::addDays($from, self::NEXT_HORIZON_DAYS) . ' 00:00:00',
            self::CAP_DAY,
            $query['inactive']
        );

        foreach ($entries as $entry) {
            if ($entry->day() >= $from) {
                CalendarEntry::primeDisplay([$entry], $query['viewer'], self::today());

                return $entry;
            }
        }

        return null;
    }

    /**
     * One day of a primed window, split the way a day is drawn:
     *
     *   ongoing  a later day of a multi-day visit, or a project
     *            under way that began before this day
     *   anytime  untimed rows dated this day: untimed visits and
     *            meetings, tasks, a project's first day
     *   timed    the rest dated this day, by start then title
     *
     * @param CalendarEntry[] $entries
     * @return array{ongoing: CalendarEntry[], anytime: CalendarEntry[], timed: CalendarEntry[]}
     */
    public static function partitionDay(array $entries, string $day): array
    {
        $parts = ['ongoing' => [], 'anytime' => [], 'timed' => []];

        foreach ($entries as $entry) {
            if (!$entry instanceof CalendarEntry) {
                continue;
            }

            $shown = $entry->display();

            if ($shown['kind'] === CalendarEntry::KIND_PROJECT) {
                if ($shown['firstDay'] < $day && $day <= $shown['lastDay']) {
                    $parts['ongoing'][] = $entry;
                } elseif ($shown['date'] === $day) {
                    $parts['anytime'][] = $entry;
                }
                continue;
            }

            if ($shown['date'] !== $day) {
                continue;
            }

            if ($shown['kind'] === CalendarEntry::KIND_VISIT && $shown['spanDays'] > 1 && $shown['spanDay'] > 1) {
                $parts['ongoing'][] = $entry;
            } elseif ($shown['allDay']) {
                $parts['anytime'][] = $entry;
            } else {
                $parts['timed'][] = $entry;
            }
        }

        usort($parts['timed'], static function (CalendarEntry $a, CalendarEntry $b): int {
            $a = $a->display();
            $b = $b->display();

            if ($a['startMinutes'] !== $b['startMinutes']) {
                return $a['startMinutes'] <=> $b['startMinutes'];
            }

            return strcasecmp($a['title'], $b['title']);
        });

        return $parts;
    }

    /**
     * Flag the overlaps in a set of rows: two rows that block time,
     * held by the same person on the same day for different
     * subjects, whose [start, end) minutes meet. Both get
     * overlaps = true. Read from the rows' own columns, so it costs
     * nothing on an unprimed window.
     *
     * @param CalendarEntry[] $entries
     * @return int The number of overlapping pairs
     */
    public static function markOverlaps(array $entries): int
    {
        $groups = [];

        foreach ($entries as $entry) {
            if (!$entry instanceof CalendarEntry || !(int) $entry->blocks_time || (int) $entry->user_id <= 0) {
                continue;
            }

            $groups[(int) $entry->user_id . '|' . $entry->day()][] = $entry;
        }

        $pairs = 0;

        foreach ($groups as $group) {
            $count = count($group);

            for ($i = 0; $i < $count; $i++) {
                [$aStart, $aEnd] = self::slot($group[$i]);

                for ($j = $i + 1; $j < $count; $j++) {
                    if ($group[$i]->subject_model === $group[$j]->subject_model
                        && (int) $group[$i]->subject_id === (int) $group[$j]->subject_id
                    ) {
                        continue;
                    }

                    [$bStart, $bEnd] = self::slot($group[$j]);

                    if ($aStart < $bEnd && $bStart < $aEnd) {
                        $group[$i]->setDisplay('overlaps', true);
                        $group[$j]->setDisplay('overlaps', true);
                        $pairs++;
                    }
                }
            }
        }

        return $pairs;
    }

    // -- Conflicts (Part 9)

    /**
     * What a booking for one person would run into, on each day of
     * [first, last] (at most MAX_SPAN_DAYS of them), in one query on
     * idx_user_start (CalendarEntryRepository::overlapping()):
     *
     *   overlaps   rows that block time and whose minutes meet the
     *              candidate's [time, time + hours), H2; only when a
     *              time is given, since an untimed visit holds no slot
     *   untimed    all-day rows on those days, W1
     *   truncated  more than CAP_CONFLICTS rows could conflict, so the
     *              lists stop short of the span's end and the caller
     *              must not read them as complete
     *
     * No hours (or none above zero) is IcsService::DEFAULT_HOURS,
     * and the slot ends at midnight at the latest. The windows are
     * half-open, so back-to-back bookings do not conflict.
     * $excludeVisitIds are the visits being changed, whose own rows
     * never count (Self-exclusion).
     *
     * The items are calendar rows, one per day, so a booking that
     * spans several of the checked days appears once for each.
     * subjectKey says which items are the same booking, for a
     * caller that speaks per booking (W1's warnings, the override's
     * count). Each item is labelled 'Tue Oct 13 · 9:00–10:30 AM ·
     * Weekly lawn care · Rivera', with no time on an all-day row;
     * 'what' is the same label without its day.
     *
     * A viewer who is not a manager and neither holds nor leads the
     * row reads its kind ('Visit', 'Meeting') in place of the title
     * and client, and gets neither the entry's id nor its subject's:
     * only the busy window (day, time, kind), which the double-booking
     * check needs, and an opaque subjectKey ('booking-2') that groups
     * the days of one booking. Viewer null is the current user; 0 is
     * the system, which reads every label in full.
     *
     * @param int[] $excludeVisitIds
     * @return array{overlaps: list<array{entryId?: int, kind: string, date: string, label: string, what: string, subjectModel?: string, subjectId?: int, subjectKey: string}>, untimed: list<array{entryId?: int, kind: string, date: string, label: string, what: string, subjectModel?: string, subjectId?: int, subjectKey: string}>, truncated: bool}
     */
    public static function conflicts(
        int $userId,
        string $first,
        string $last,
        ?string $time,
        ?float $hours,
        array $excludeVisitIds = [],
        ?int $viewerId = null
    ): array {
        $found = ['overlaps' => [], 'untimed' => [], 'truncated' => false];

        if ($userId <= 0 || !self::isDate($first) || !self::isDate($last) || $last < $first) {
            return $found;
        }

        $last = min($last, self::addDays($first, ServiceVisit::MAX_SPAN_DAYS - 1));

        // The candidate's slot in minutes, from 'H:i' or 'H:i:s'.
        $start = null;
        $end   = null;

        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', trim((string) $time), $clock)) {
            $start = (int) $clock[1] * 60 + (int) $clock[2];
            $end   = min(1440, $start + (int) round(($hours > 0 ? $hours : IcsService::DEFAULT_HOURS) * 60));
        }

        $rows = self::repo()->overlapping(
            $userId,
            $first . ' 00:00:00',
            self::addDays($last, 1) . ' 00:00:00',
            $excludeVisitIds,
            $start === null ? null : [$start, $end],
            self::CAP_CONFLICTS + 1
        );

        if (count($rows) > self::CAP_CONFLICTS) {
            $found['truncated'] = true;
            $rows = array_slice($rows, 0, self::CAP_CONFLICTS);
        }

        if ($rows === []) {
            return $found;
        }

        // Sorted on the rows' own columns, so only what conflicts is
        // labelled, and a check that finds nothing costs one query.
        $matched = [];

        foreach ($rows as $row) {
            if ($start !== null && (int) $row->blocks_time) {
                [$rowStart, $rowEnd] = self::slot($row);

                if ($rowStart < $end && $start < $rowEnd) {
                    $matched[(int) $row->id] = [$row, 'overlaps'];
                }
            } elseif ((int) $row->all_day) {
                $matched[(int) $row->id] = [$row, 'untimed'];
            }
        }

        if ($matched === []) {
            return $found;
        }

        CalendarEntry::primeDisplay(array_column($matched, 0), 0, self::today());

        $viewer   = $viewerId ?? get_current_user_id();
        $fullView = $viewer <= 0 || Access::canViewAllSchedules($viewer);
        $opaque   = [];

        foreach ($matched as [$row, $bucket]) {
            $shown   = $row->display();
            $what    = [];
            $subject = (string) $row->subject_model . '|' . (int) $row->subject_id;
            $full    = $fullView || in_array($viewer, [(int) $row->user_id, (int) $row->lead_user_id], true);

            if (!$shown['allDay']) {
                $what[] = $shown['timeLabel'];
            }

            if ($full) {
                $what[] = $shown['title'];

                if ($shown['client'] !== '') {
                    $what[] = $shown['client'];
                }
            } else {
                $what[] = $shown['kindLabel'];
            }

            $item = [
                'kind'  => $shown['kind'],
                'date'  => $shown['date'],
                'label' => implode(' · ', array_merge([$shown['dateLabel']], $what)),
                'what'  => implode(' · ', $what),
            ];

            if ($full) {
                $item = ['entryId' => $shown['id']] + $item + [
                    'subjectModel' => (string) $row->subject_model,
                    'subjectId'    => (int) $row->subject_id,
                    'subjectKey'   => $subject,
                ];
            } else {
                $opaque[$subject] ??= 'booking-' . (count($opaque) + 1);
                $item['subjectKey'] = $opaque[$subject];
            }

            $found[$bucket][] = $item;
        }

        return $found;
    }

    // -- Detail (Part 8, Open)

    /**
     * What the detail sheet shows for one entry, or null when the
     * viewer may not see it: the row is gone or hidden by the
     * parent guard, its kind is not theirs to see, its subject is
     * gone, or the subject's own check refuses them (a visit asks
     * canActOn() 'view'; the rest ask their model's tier).
     *
     * A visit's sheet carries the last three logs of its service,
     * read-only: the one named exception in Part 5. Never billing,
     * never the client's other services. A scheduled visit the
     * viewer may manage also offers Move, which opens the shared
     * reschedule modal with the visit's own data (Part 8).
     *
     * @return array<string, mixed>|null
     */
    public static function detail(int $entryId, ?int $viewerId = null): ?array
    {
        $viewer = $viewerId ?? get_current_user_id();
        $entry  = $entryId > 0 ? self::repo()->findVisible($entryId) : null;

        if ($entry === null || !in_array((string) $entry->kind, self::kindsFor($viewer), true)) {
            return null;
        }

        $subject = self::subjectOf($entry);

        if ($subject === null || !self::mayView($subject, $viewer)) {
            return null;
        }

        $today = self::today();
        CalendarEntry::primeDisplay([$entry], $viewer, $today);
        $shown = $entry->display();

        $client     = AbstractClient::resolveById((int) $entry->client_id);
        $clientUrl  = $client && user_can($viewer, Access::capabilityForModel(AbstractClient::class))
            ? $client->adminEditUrl()
            : '';

        $detail = [
            'entryId'     => $shown['id'],
            'kind'        => $shown['kind'],
            'kindLabel'   => $shown['kindLabel'],
            'view'        => 'admin.modules.calendar.partials.detail-' . $shown['kind'],
            'title'       => $shown['title'],
            'url'         => $shown['url'],
            'when'        => self::when($shown),
            'status'      => $shown['status'],
            'statusLabel' => $shown['statusLabel'],
            'muted'       => $shown['muted'],
            'person'      => $shown['assigneeName'],
            'personLabel' => CalendarEntry::kinds()[$shown['kind']]['personLabel'] ?? 'Lead',
            'client'      => $shown['client'],
            'clientUrl'   => $clientUrl,
            'actions'     => [],
            'note'        => '',
            'visit'       => null,
            'meeting'     => null,
            'task'        => null,
            'project'     => null,
            'subject'     => null,
        ];

        if ($subject instanceof ServiceVisit) {
            return array_merge($detail, self::visitDetail($subject, $shown, $client, $viewer, $today));
        }

        if ($subject instanceof Meeting) {
            $detail['meeting'] = [
                'location'      => trim((string) ($subject->location ?? '')),
                'description'   => trim(wp_strip_all_tags((string) ($subject->description ?? ''))),
                'durationLabel' => $subject->durationLabel(),
            ];
        } elseif ($subject instanceof JobTask) {
            $job    = AbstractJob::resolveById((int) $subject->job_id);
            $isCore = user_can($viewer, Access::capabilityForModel(AbstractJob::class));

            $detail['task'] = [
                'jobTitle'    => $job && $isCore ? trim((string) ($job->title ?? '')) : '',
                'jobUrl'      => $job && $isCore ? $job->adminEditUrl() : '',
                'description' => trim(wp_strip_all_tags((string) ($subject->description ?? ''))),
                'completed'   => (bool) $subject->is_completed,
            ];
        } elseif ($subject instanceof Project) {
            $detail['project'] = [
                'description' => trim(wp_strip_all_tags((string) ($subject->description ?? ''))),
            ];
        } elseif ($subject instanceof DescribesCalendarEntry) {
            // An app's kind: its partial reads the facts the subject
            // lists, under one key the CRM's four never use.
            $detail['subject'] = (array) ($subject->calendarDisplay($viewer, $today)['detail'] ?? []);
        }

        return $detail;
    }

    /**
     * The visit's part of the sheet: where and who to call, what
     * the visit is for, the last three logs of its service, the log
     * action its state allows, and Move when the viewer may manage
     * a scheduled visit. The visit's id lets the sheet draw its
     * field actions panel.
     *
     * @param array<string, mixed> $shown
     * @return array{actions: array, note: string, person: string, visit: array{id: int, jobsite: string, mapUrl: string, phone: string, phoneHref: string, details: string, serviceDescription: string, spanLabel: string, recentLogs: array}}
     */
    private static function visitDetail(
        ServiceVisit $visit,
        array $shown,
        ?AbstractClient $client,
        int $viewer,
        string $today
    ): array {
        $service = $visit->service();
        $jobsite = $visit->effectiveJobsite($service)?->getFullAddress() ?? '';

        $contact = $service ? Contact::ofClient($service->contact_id, $service->client_id) : null;
        $rawPhone = trim((string) ($contact->phone ?? ''));
        if ($rawPhone === '') {
            $rawPhone = trim((string) ($client->phone ?? ''));
        }

        $digits = (string) preg_replace('/\D+/', '', $rawPhone);

        $actions = [];
        $note    = '';
        $canLog  = Access::canActOn($visit, 'log', $viewer);

        switch ($shown['logState']) {
            case ServiceVisit::LOG_DONE:
                $log = $visit->log();
                if ($log) {
                    $actions[] = self::action('link', 'View log', $log->adminEditUrl(), $visit);
                }
                break;

            case ServiceVisit::LOG_OPEN:
                $log = $visit->log();
                if ($log && $canLog) {
                    $actions[] = self::action('link', 'Continue log', $log->adminEditUrl(), $visit);
                }
                break;

            case ServiceVisit::LOG_AVAILABLE:
                if ($canLog) {
                    $actions[] = self::action('log-create', 'Create log', '', $visit);
                }
                break;

            case ServiceVisit::LOG_NOT_YET:
                $note = $visit->logStartsLabel($today);
                break;
        }

        if (class_exists(VisitRescheduleModal::class)
            && $visit->isScheduled()
            && Access::canActOn($visit, 'manage', $viewer)
        ) {
            $actions[] = array_merge(self::action('move', 'Move', '', $visit), [
                'primary' => false,
                'data'    => (string) wp_json_encode(VisitRescheduleModal::dataFor($visit, $viewer)),
            ]);
        }

        return [
            'actions' => $actions,
            'note'    => $note,
            // A visit nobody holds says so, rather than dropping the
            // Servicer line: on a manager's sheet that is the news.
            'person'  => (int) $shown['assigneeId'] > 0 ? $shown['assigneeName'] : 'Unassigned',
            'visit'   => [
                'id'                 => (int) $visit->id,
                'jobsite'            => $jobsite,
                'mapUrl'             => $jobsite !== ''
                    ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($jobsite)
                    : '',
                'phone'              => $rawPhone !== '' ? FormatUtils::phone($rawPhone) : '',
                'phoneHref'          => $digits !== '' ? 'tel:' . $digits : '',
                'details'            => trim((string) ($visit->details ?? '')),
                'serviceDescription' => $service ? trim(wp_strip_all_tags((string) ($service->description ?? ''))) : '',
                'spanLabel'          => $shown['spanLabel'],
                'recentLogs'         => $service ? ServiceLog::recentSummaries((int) $service->id, 3) : [],
            ],
        ];
    }

    /** @return array{type: string, label: string, url: string, visitId: int, primary: bool, data: string} */
    private static function action(string $type, string $label, string $url, ServiceVisit $visit): array
    {
        return [
            'type'    => $type,
            'label'   => $label,
            'url'     => $url,
            'visitId' => (int) $visit->id,
            'primary' => true,
            'data'    => '',
        ];
    }

    /**
     * 'Thu, Oct 2 · 9:00–10:30 AM' for one day, 'Oct 9 – Oct 18 ·
     * 8:00 AM–2:00 PM daily' for a span. A task reads 'Due Thu,
     * Oct 2' and a project its dates alone, 'Oct 1 – Oct 30', since
     * neither has a time of day.
     *
     * @param array<string, mixed> $shown
     */
    private static function when(array $shown): string
    {
        if ($shown['kind'] === CalendarEntry::KIND_TASK) {
            return 'Due ' . FormatUtils::date($shown['date'], 'D, M j');
        }

        if ($shown['kind'] === CalendarEntry::KIND_PROJECT) {
            return $shown['lastDay'] > $shown['firstDay']
                ? FormatUtils::date($shown['firstDay'], 'M j') . ' – ' . FormatUtils::date($shown['lastDay'], 'M j')
                : FormatUtils::date($shown['firstDay'], 'D, M j');
        }

        if (!$shown['multiDay']) {
            return FormatUtils::date($shown['date'], 'D, M j') . ' · ' . $shown['timeLabel'];
        }

        $when = FormatUtils::date($shown['firstDay'], 'M j')
            . ' – ' . FormatUtils::date($shown['lastDay'], 'M j')
            . ' · ' . $shown['timeLabel'];

        return $shown['allDay'] ? $when : $when . ' daily';
    }

    /** The record an entry stands for, or null when it is gone. */
    private static function subjectOf(CalendarEntry $entry): ?AbstractModel
    {
        $id      = (int) $entry->subject_id;
        $class   = CalendarEntry::kinds()[(string) $entry->kind]['subject'] ?? '';
        $subject = $class !== '' && class_exists($class) ? $class::find($id) : null;

        return $subject && !$subject->isDeleted() ? $subject : null;
    }

    private static function mayView(AbstractModel $subject, int $viewer): bool
    {
        if ($subject instanceof ServiceVisit) {
            return Access::canActOn($subject, 'view', $viewer);
        }

        return $viewer > 0 && user_can($viewer, Access::capabilityForModel($subject::class));
    }

    // -- Internals

    /**
     * Who is asking and what they get: the scope after narrowing,
     * the repository's scope and user for it, the kinds and whether
     * inactive rows show.
     *
     * @return array{viewer: int, scope: string, repoScope: string, userId: int, kinds: string[], inactive: bool}
     */
    private static function resolveQuery(array $options, ?int $viewerId): array
    {
        $viewer = max(0, $viewerId ?? get_current_user_id());
        $prefs  = self::prefs($viewer);

        if ($viewer === 0) {
            $scope = self::parseScope((string) ($options['scope'] ?? self::SCOPE_ALL)) ?? self::SCOPE_ALL;
        } else {
            $scope = self::effectiveScope($viewer, (string) ($options['scope'] ?? $prefs['scope']));
        }

        if (isset($options['kinds']) && is_array($options['kinds'])) {
            $kinds = array_values(array_intersect(
                array_map('strval', $options['kinds']),
                self::kindsFor($viewer)
            ));
        } else {
            $kinds = self::kindsFor($viewer, $prefs['layers']);
        }

        if (str_starts_with($scope, self::SCOPE_USER_PREFIX)) {
            [$repoScope, $userId] = ['user', self::scopeUserId($scope)];
        } elseif ($scope === self::SCOPE_ALL || $scope === self::SCOPE_UNASSIGNED) {
            [$repoScope, $userId] = [$scope, 0];
        } else {
            [$repoScope, $userId] = [$scope, $viewer];
        }

        return [
            'viewer'    => $viewer,
            'scope'     => $scope,
            'repoScope' => $repoScope,
            'userId'    => $userId,
            'kinds'     => $kinds,
            'inactive'  => array_key_exists('inactive', $options)
                ? (bool) $options['inactive']
                : $prefs['layers']['inactive'],
        ];
    }

    /**
     * Whether a person sees a kind: the build and the license carry
     * its feature, and the person holds its capability (the system
     * viewer, 0, sees every carried kind).
     */
    private static function canSeeKind(int $userId, string $kind): bool
    {
        $row = CalendarEntry::kinds()[$kind] ?? null;

        if ($row === null || ($row['feature'] !== '' && !Access::available($row['feature']))) {
            return false;
        }

        if ($userId <= 0) {
            return true;
        }

        // A kind an app declares stays behind that app's grant, the
        // door its own pages stand behind (ROLES.md, App grants).
        $owner = Apps::ownerOfClass((string) $row['subject']);

        if ($owner !== null && !Access::hasApp($owner, $userId)) {
            return false;
        }

        return user_can($userId, $row['capability']);
    }

    /** A scope that names something real, 'user:N' tidied, or null. */
    private static function parseScope(string $scope): ?string
    {
        $named = [
            self::SCOPE_ALL, self::SCOPE_MINE, self::SCOPE_LEAD,
            self::SCOPE_OWN, self::SCOPE_UNASSIGNED,
        ];

        if (in_array($scope, $named, true)) {
            return $scope;
        }

        if (preg_match('/^user:(\d{1,20})$/', $scope, $match) && (int) $match[1] > 0) {
            return self::SCOPE_USER_PREFIX . (int) $match[1];
        }

        return null;
    }

    private static function scopeUserId(string $scope): int
    {
        return (int) substr($scope, strlen(self::SCOPE_USER_PREFIX));
    }

    /** The prefs array as stored, or an empty one. */
    private static function storedPrefs(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        $stored = UserSettings::get(UserSettingKeys::CALENDAR_PREFS, [], $userId);

        return is_array($stored) ? $stored : [];
    }

    private static function switchValue(string $value): ?bool
    {
        return match (strtolower(trim($value))) {
            '1', 'true'  => true,
            '0', 'false' => false,
            default      => null,
        };
    }

    /** Start and end of a row in minutes on its own day; past midnight is 1440. */
    private static function slot(CalendarEntry $entry): array
    {
        $starts = (string) $entry->starts_at;
        $ends   = (string) $entry->ends_at;
        $start  = (int) substr($starts, 11, 2) * 60 + (int) substr($starts, 14, 2);
        $end    = substr($ends, 0, 10) > $entry->day()
            ? 1440
            : (int) substr($ends, 11, 2) * 60 + (int) substr($ends, 14, 2);

        return [$start, $end];
    }

    /** 'Today · Mon Oct 12', 'Tomorrow · ...', 'Yesterday · ...', or 'Wed Oct 14'. */
    private static function dayLabel(string $date, string $today): string
    {
        $label = FormatUtils::date($date, 'D M j');

        return match ($date) {
            $today                     => 'Today · ' . $label,
            self::addDays($today, 1)   => 'Tomorrow · ' . $label,
            self::addDays($today, -1)  => 'Yesterday · ' . $label,
            default                    => $label,
        };
    }

    /** 'Oct 12 – 25', or 'Oct 26 – Nov 8' across a month. */
    private static function spanLabel(string $first, string $last): string
    {
        return substr($first, 0, 7) === substr($last, 0, 7)
            ? FormatUtils::date($first, 'M j') . ' – ' . FormatUtils::date($last, 'j')
            : FormatUtils::date($first, 'M j') . ' – ' . FormatUtils::date($last, 'M j');
    }

    private static function isDate(string $date): bool
    {
        return self::parseDay($date) !== null;
    }

    /** A real Y-m-d date as midnight UTC, or null. UTC keeps day sums clear of DST. */
    private static function parseDay(string $date): ?DateTimeImmutable
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));

        return $day !== false && $day->format('Y-m-d') === $date ? $day : null;
    }

    private static function addDays(string $date, int $days): string
    {
        $day = self::parseDay($date);

        return $day ? $day->modify(sprintf('%+d days', $days))->format('Y-m-d') : $date;
    }

    /** The same day of a month $months away, clamped to that month's length. */
    private static function addMonths(string $date, int $months): string
    {
        $day = self::parseDay($date);

        if ($day === null) {
            return $date;
        }

        $index = (int) $day->format('Y') * 12 + (int) $day->format('n') - 1 + $months;
        $year  = intdiv($index, 12);
        $month = $index % 12 + 1;
        $last  = (int) gmdate('t', gmmktime(0, 0, 0, $month, 1, $year));

        return sprintf('%04d-%02d-%02d', $year, $month, min((int) $day->format('j'), $last));
    }

    private static function repo(): CalendarEntryRepository
    {
        return self::$repo ??= new CalendarEntryRepository();
    }
}
