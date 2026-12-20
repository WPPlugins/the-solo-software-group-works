<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/tabs/settings-user.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    My Profile tab. The field set lives in the shared
    user-profile-fields component (also rendered by the
    install wizard's Your Profile step); this tab is the
    full rendering, with the signature pad for a core-tier
    viewer ($profileSignature: a Servicer never prepares a
    document, so never signs one).

    $userSettings rows: user_* key => stored override ('' when
    unset). The resolvers behind these keys split: client-facing
    reads take the override only and fall through to the business
    settings, while admin-facing reads (activity actors, team
    lists, test send targets) still fall back to the WordPress
    profile so a list never shows a blank name.

    $calendarFeed: the personal calendar feed's state for the
    Calendar Feed panel (SettingsController::calendarFeedView()).

    $userMail: the person's work email, for its section and phone
    setup (MailboxesListController::userMail()), null for none.
--}}

<h2>My Profile</h2>
{{-- A Servicer never runs a test send, so their intro leaves it out. --}}
@if($profileSignature)
    <p class="description">
        Your personal details inside {{ $productName }}: how you are identified on messages
        you send, where test sends go, and the photo used in templates.
    </p>
@else
    <p class="description">
        Your personal details inside {{ $productName }}: how you are identified on messages
        you send, and the photo used in templates.
    </p>
@endif

<x-tssg.user-profile-fields
    :values="$userSettings"
    :include-signature="$profileSignature"
/>

{{-- The person's work email, with phone setup, in a partial the free build strips. --}}
@includeIf('admin.modules.settings.partials.settings-user-mail')

{{-- Personal calendar feed and the .ics download; both editions. --}}
@include('admin.modules.settings.partials.settings-calendar-feed')

{{-- Personal assistant usage, in a partial the free build strips. --}}
@includeIf('admin.modules.settings.partials.settings-user-ai-usage')

@includeIf('admin.modules.settings.partials.settings-user-connected-apps')
