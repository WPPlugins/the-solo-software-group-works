<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/calendar-nav.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Range, steps, view, scope and the Show menu. The steps are links
    to the day they lead to, so the page works without script;
    calendar.js rewrites their href and data-calendar-date after each
    load, and the label through data-calendar-label.

    The Show menu is hidden until its button opens it. The locked
    Visits row is a partial the free build strips, reached with
    @includeIf; it slots in where the Visits switch would be.
--}}

<nav class="tssg-calendar-nav" aria-label="Calendar">

    <div class="tssg-calendar-nav__range">
        <a href="{!! esc_url($prevUrl) !!}"
           class="tssg-calendar-nav__step"
           data-calendar-step="prev"
           data-calendar-date="{{ $prevDate }}"
           aria-label="Previous"><span aria-hidden="true">&lsaquo;</span></a>

        <h2 class="tssg-calendar-nav__label" data-calendar-label>{{ $label }}</h2>

        <a href="{!! esc_url($nextUrl) !!}"
           class="tssg-calendar-nav__step"
           data-calendar-step="next"
           data-calendar-date="{{ $nextDate }}"
           aria-label="Next"><span aria-hidden="true">&rsaquo;</span></a>
    </div>

    <div class="tssg-calendar-nav__tools">
        <a href="{!! esc_url($todayUrl) !!}"
           class="tssg-calendar-nav__today"
           data-calendar-step="today"
           data-calendar-date="{{ $todayDate }}">Today</a>

        <div class="tssg-calendar-nav__views" role="group" aria-label="Calendar view">
            <x-tssg.segmented-toggle
                :model="$prefsModel"
                name="view"
                label=""
                :options="$viewOptions"
                input-attr="calendar-pref"
                input-id="tssg-calendar-view"
                :allow-clear="false" />
        </div>

        <x-tssg.calendar-scope-pill context="page" />

        @if($showMenu)
            <button type="button"
                    class="tssg-calendar-nav__show{{ $showAria !== '' ? ' has-hidden' : '' }}"
                    data-calendar-menu-toggle
                    @if($showAria !== '') aria-label="{{ $showAria }}" @endif
                    aria-expanded="false"
                    aria-controls="tssg-calendar-menu">{{ $showText }}</button>
        @endif
    </div>

    @if($showMenu)
        <div id="tssg-calendar-menu" class="tssg-calendar-menu" data-calendar-menu hidden>
            <p class="tssg-calendar-menu__heading" id="tssg-calendar-menu-heading">Show on the calendar</p>

            <ul class="tssg-calendar-menu__list" aria-labelledby="tssg-calendar-menu-heading">
                @if($visitLayerLocked)
                    @includeIf('admin.modules.calendar.partials.visit-layer-locked', ['feature' => $servicesFeature, 'fieldOnly' => $visitLockFieldOnly])
                @endif

                @foreach($switches as $switch)
                    <li class="tssg-calendar-menu__item"
                        @if($switch['layerLabel'] !== '') data-calendar-layer-label="{{ $switch['layerLabel'] }}" @endif>
                        <x-tssg.toggle-switch
                            :name="$switch['name']"
                            :label="$switch['label']"
                            input-attr="calendar-pref"
                            :input-id="$switch['id']"
                            :checked="$switch['checked']" />
                    </li>
                @endforeach

                @if($showBell)
                    <li class="tssg-calendar-menu__item tssg-calendar-menu__item--bell">
                        <x-tssg.toggle-switch
                            name="remind"
                            variant="bell"
                            label="Remind me about my visits"
                            input-attr="calendar-pref"
                            input-id="tssg-calendar-remind"
                            :checked="$remind" />
                    </li>
                @endif
            </ul>
        </div>
    @endif

</nav>
