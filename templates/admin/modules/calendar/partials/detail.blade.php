<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/calendar/partials/detail.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One calendar item, as the detail sheet shows it: the head every
    kind shares, the kind's own facts, then what the viewer can do.
    CalendarHandler's detail route renders it into the sheet body.

    The body is the kind's partial, detail-{kind}, given the detail
    array spread as variables. The visit's partial is paid and the
    free build strips it, so it is reached with @includeIf; the free
    build never has a visit to show anyway.

    The title links to the record's page only when the viewer may
    open it. The actions are computed by the server from the
    viewer's abilities and the visit's log state, so nothing here
    decides. calendar-visit.js wires the two that are buttons: Create
    log, and Move, which carries the move modal's data for the visit
    (VisitRescheduleModal::dataFor()) as JSON.

    Variables:
      $detail (array) CalendarService::detail()
--}}

<article class="tssg-calendar-detail tssg-calendar-detail--{{ $detail['kind'] }}">

    {{-- The kind sits in the row the close button hangs into, and
         that row sticks under the sheet's bar, so what scrolls
         passes under one opaque band rather than under the button. --}}
    <div class="tssg-calendar-detail__top">
        <p class="tssg-calendar-detail__kind">{{ $detail['kindLabel'] }}</p>
    </div>

    <header class="tssg-calendar-detail__head">
        <h2 id="tssg-calendar-sheet-title" class="tssg-calendar-detail__title" tabindex="-1">
            @if($detail['url'] !== '')
                <a href="{!! esc_url($detail['url']) !!}" class="tssg-calendar-detail__title-link">{{ $detail['title'] }}</a>
            @else
                {{ $detail['title'] }}
            @endif
        </h2>

        <p class="tssg-calendar-detail__when">{{ $detail['when'] }}</p>

        @if($detail['statusLabel'] !== '')
            <span class="tssg-calendar-detail__status tssg-calendar-detail__status--{{ $detail['status'] }}">{{ $detail['statusLabel'] }}</span>
        @endif
    </header>

    @includeIf($detail['view'], $detail)

    @if(!empty($detail['actions']) || $detail['note'] !== '')
        <footer class="tssg-calendar-detail__actions">
            <div class="tssg-btn-row">
                @foreach($detail['actions'] as $action)
                    @if($action['type'] === 'log-create')
                        <button type="button"
                                class="tssg-btn tssg-btn-primary"
                                data-calendar-log-create
                                data-visit-id="{{ $action['visitId'] }}">{{ $action['label'] }}</button>
                    @elseif($action['type'] === 'move')
                        <button type="button"
                                class="tssg-btn tssg-btn-secondary"
                                data-calendar-visit-move="{{ $action['data'] }}"
                                data-visit-id="{{ $action['visitId'] }}">{{ $action['label'] }}</button>
                    @else
                        <a href="{!! esc_url($action['url']) !!}"
                           class="tssg-btn {{ $action['primary'] ? 'tssg-btn-primary' : 'tssg-btn-secondary' }}">{{ $action['label'] }}</a>
                    @endif
                @endforeach
            </div>

            @if($detail['note'] !== '')
                <p class="tssg-btn-row-hint">{{ $detail['note'] }}</p>
            @endif
        </footer>
    @endif

</article>
