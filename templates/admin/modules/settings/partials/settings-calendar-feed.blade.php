<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/partials/settings-calendar-feed.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    My Profile's Calendar Feed panel: the personal feed and the
    one-time .ics download. calendar-feed.js binds everything by id
    from #tssg-calendar-feed and moves data-feed-state between three
    states; settings.css shows each [data-feed-show] block in the
    states it lists:

      off   no feed: Turn on
      on    a feed whose link is not on the page. Only its hash is
            stored, so the link can be shown only in the answer
            that made it, and adding the feed somewhere new takes
            a new link
      link  a link just made: the copy row and the subscribe steps

    The status line, the scope picker and the detail switch show in
    every state. Both autosave through CalendarHandler's feed_token
    route, the only writer of the tssg_user_calendar_* keys.

    Variables:
      $calendarFeed['on']           (bool)   a feed is on
      $calendarFeed['detail']       (bool)   client names and addresses opt-in
      $calendarFeed['scope']        (string) the scope the feed reads
      $calendarFeed['scopeOptions'] (array)  scope => label; managers only
      $calendarFeed['scopeFallback'] (string) a served scope the picker does not offer, drawn disabled
      $calendarFeed['sharesEveryone'] (bool) a manager with no picker reads everyone's schedule
      $calendarFeed['exportUrl']    (string) the .ics download
      $calendarFeed['reach']        (string) the window and event cap the feed and download share
--}}

<x-tssg.section
    title="Calendar Feed"
    id="tssg-calendar-feed-section"
    hint="See your schedule in Google, Outlook or Apple Calendar through a private link only you have.">

    <div id="tssg-calendar-feed"
         class="tssg-calendar-feed"
         data-feed-state="{{ $calendarFeed['on'] ? 'on' : 'off' }}">

        <div data-feed-show="off">
            <p class="description">
                Your calendar feed is off. Turn it on to get a link
                your calendar app can subscribe to.
            </p>
            <p>
                <button type="button"
                        class="tssg-btn tssg-btn-primary"
                        id="tssg-calendar-feed-on">
                    Turn on
                </button>
            </p>
        </div>

        <div data-feed-show="link">
            <div class="tssg-copy-row">
                <input type="text"
                       id="tssg-calendar-feed-url"
                       class="regular-text code"
                       aria-label="Calendar feed link"
                       readonly
                       value="">
                <button type="button"
                        class="tssg-btn-inline tssg-copy-btn"
                        data-copy-target="tssg-calendar-feed-url">
                    Copy link
                </button>
            </div>

            <p class="description">
                Anyone with this link can see what your feed shows, so
                keep it to yourself. It is shown only now: copy it
                before you leave this page.
            </p>

            <ol class="tssg-calendar-feed-steps">
                <li>
                    <strong>Google Calendar:</strong> on a computer, next
                    to Other calendars choose +, then From URL. Paste
                    the link and choose Add calendar. It then shows on
                    your phone too.
                </li>
                <li>
                    <strong>Outlook:</strong> choose Add calendar, then
                    Subscribe from web, and paste the link.
                </li>
                <li>
                    <strong>Apple:</strong> on an iPhone, open Settings,
                    then Calendar, Accounts, Add Account, Other, Add
                    Subscribed Calendar, and paste the link. On a Mac,
                    in Calendar choose File, then New Calendar
                    Subscription.
                </li>
            </ol>

            <p class="description">
                Google refreshes a subscribed calendar on its own
                schedule, from a few hours up to about a day, and it
                cannot be made to refresh sooner. Outlook refreshes
                every few hours, and Apple lets you choose how often.
                The feed is a copy, so same-day changes still come
                through the usual notices.
            </p>
        </div>

        <div data-feed-show="on">
            <p class="description">
                Your calendar feed is on. Its link was shown once, when
                it was made, so to add the feed somewhere new, get a
                new link.
            </p>
        </div>

        <div class="tssg-btn-row tssg-calendar-feed-actions" data-feed-show="on link">
            <button type="button"
                    class="tssg-btn tssg-btn-secondary"
                    id="tssg-calendar-feed-regenerate">
                Get a new link
            </button>
            <button type="button"
                    class="tssg-btn tssg-btn-danger"
                    id="tssg-calendar-feed-off">
                Turn off
            </button>
        </div>

        {{-- Outside the state blocks, so the answer to Turn off still
             shows once its own block has hidden. --}}
        <p id="tssg-calendar-feed-status"
           class="tssg-action-flash tssg-btn-row-hint tssg-calendar-feed-status"
           role="status"></p>

        @if(!empty($calendarFeed['scopeOptions']))
            <div class="field">
                <label for="tssg-calendar-feed-scope" class="field-label">Whose schedule</label>
                <select id="tssg-calendar-feed-scope" data-calendar-feed="scope">
                    @foreach($calendarFeed['scopeOptions'] as $scope => $label)
                        <option value="{{ $scope }}" {{ $scope === $calendarFeed['scope'] ? 'selected' : '' }} {{ $scope === $calendarFeed['scopeFallback'] ? 'disabled' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="field-hint">What your feed shows. The download is always your own work.</p>
            </div>
        @elseif($calendarFeed['sharesEveryone'])
            <p class="description">
                Your feed shows everyone's schedule, as your calendar
                does. The download is your own work.
            </p>
        @endif

        <x-tssg.toggle-switch
            name="detail"
            input-attr="calendar-feed"
            input-id="tssg-calendar-feed-detail"
            label="Include client names and addresses"
            hint="Off by default. Applies to the feed and the download. Notes, prices and phone numbers are never included."
            :checked="$calendarFeed['detail']" />

        <p class="description">
            <a href="{!! esc_url($calendarFeed['exportUrl']) !!}">Download a copy (.ics)</a>:
            your own schedule as a one-time file. It does not update.
            {{ $calendarFeed['reach'] }}
        </p>

    </div>

</x-tssg.section>
