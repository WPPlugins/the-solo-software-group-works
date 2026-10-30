<?php
// src/Components/CalendarNav.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\CalendarController;
use TSSG\Works\Service\CalendarService;

/**
 * The bar above the calendar: where you are, how to move, and what
 * to show.
 *
 *   Row 1  ‹ the range label ›
 *   Row 2  Today, the view toggle, the scope pill and Show
 *
 * On a desktop the two rows share one line.
 *
 * The steps are real links to CalendarController::dayUrl(), so the
 * page moves without script; calendar.js loads the region in place
 * and rewrites each step's href and data-calendar-date after every
 * load. Every date and the label come from CalendarService::rangeFor(),
 * the same call the range route answers with, so the server-drawn
 * nav and a reloaded one never disagree.
 *
 * The view toggle and the Show menu's switches carry
 * data-calendar-pref, which calendar.js saves through the calendar
 * handler's prefs route; nothing here writes.
 *
 * The Show button counts the content layers switched off ("Show ·
 * 1 off"), since the layers also apply to the dashboard widget,
 * which has no Show menu of its own.
 *
 * The Show menu lists the layers this viewer can see, from
 * CalendarService::layerOptions(): a Servicer gets Visits and
 * Skipped and completed, a free build gets no Visits, and its last
 * switch reads Completed, since only a visit can be skipped. The bell for
 * visit reminders is paid and shows only with the services module;
 * on a lapsed license the Visits switch gives way to the house lock,
 * through a partial the free build strips, or, for a Servicer, to a
 * line saying why their visits are gone and who can bring them back,
 * with no switch beside it, since nothing else is theirs to show. A
 * menu with nothing in it is not drawn.
 *
 * Usage:
 *   <x-tssg.calendar-nav :view="$view" :date="$date" />
 */
class CalendarNav extends Component
{
    public string $view;
    public string $date;
    public string $label;

    public string $prevDate;
    public string $nextDate;
    public string $todayDate;
    public string $prevUrl;
    public string $nextUrl;
    public string $todayUrl;

    /** The view toggle's model: an object with ->view. */
    public object $prefsModel;

    /** @var array<string,string> */
    public array $viewOptions;

    /**
     * layerLabel is the switch's label on a content layer and '' on
     * Skipped and completed (Completed where visits are not shown),
     * which hides no kind; calendar.js counts the content layers that
     * are off.
     *
     * @var list<array{name: string, label: string, id: string, checked: bool, layerLabel: string}>
     */
    public array $switches = [];

    /**
     * The Show button: 'Show', or 'Show · 1 off' with an aria-label
     * naming the hidden layers, so a calendar a layer leaves blank
     * says why at a glance. calendar.js redraws both after a switch.
     */
    public string $showText  = 'Show';
    public string $showAria  = '';

    public bool $showBell;
    public bool $remind;

    public bool   $visitLayerLocked;
    public string $servicesFeature = Access::FEATURE_SERVICES;

    /**
     * The lock is for someone below core (a Servicer), who cannot
     * act on a pricing link: they get a plain line instead of the
     * house note.
     */
    public bool $visitLockFieldOnly = false;

    /**
     * Whether the Show menu has anything in it: a switch, the lock
     * line or the bell. A field-only account on the free build sees
     * no kind at all, so it gets no Show button.
     */
    public bool $showMenu = true;

    public function __construct(string $view, string $date)
    {
        $viewerId = get_current_user_id();
        $range    = CalendarService::rangeFor($view, $date);
        $prefs    = CalendarService::prefs($viewerId);

        $this->view  = (string) $range['view'];
        $this->date  = (string) $range['date'];
        $this->label = (string) $range['label'];

        $this->prevDate  = (string) $range['prev'];
        $this->nextDate  = (string) $range['next'];
        $this->todayDate = (string) $range['today'];
        $this->prevUrl   = CalendarController::dayUrl($this->prevDate);
        $this->nextUrl   = CalendarController::dayUrl($this->nextDate);
        $this->todayUrl  = CalendarController::dayUrl($this->todayDate);

        $this->prefsModel  = (object) ['view' => $this->view];
        $this->viewOptions = CalendarService::VIEWS;

        foreach (CalendarService::layerOptions($viewerId) as $key => $label) {
            $this->switches[] = [
                'name'       => 'layer_' . $key,
                'label'      => $label,
                'id'         => 'tssg-calendar-layer-' . $key,
                'checked'    => (bool) ($prefs['layers'][$key] ?? true),
                'layerLabel' => CalendarService::layers()[$key]['kind'] !== null ? $label : '',
            ];
        }

        $hidden = CalendarService::hiddenLayers($viewerId);
        if ($hidden !== []) {
            $this->showText = 'Show · ' . count($hidden) . ' off';
            $this->showAria = 'Show. Hidden: ' . implode(', ', $hidden);
        }

        $this->showBell = Access::available(Access::FEATURE_SERVICES);
        $this->remind   = (bool) ($prefs['remind'] ?? true);

        $this->visitLayerLocked = Access::carries(Access::FEATURE_SERVICES)
            && !Access::allows(Access::FEATURE_SERVICES);
        $this->visitLockFieldOnly = $this->visitLayerLocked && !Access::can(Access::CAP_CORE);

        $this->showMenu = $this->switches !== [] || $this->visitLayerLocked || $this->showBell;
    }

    public function render(): string
    {
        return 'admin.components.calendar-nav';
    }
}
