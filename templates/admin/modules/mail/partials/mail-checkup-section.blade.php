<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-checkup-section.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The checkup as a section (MAIL.md, Part 8, The checkup, and
    decision 66): its summary in the header, a bar and the counts in
    words, and the list under it, which mail-checkup.js runs and draws
    again. Settings > Mail folds the list under the summary, so the
    tab says how mail stands in a bar and a line and the rows open on
    a press; Mail setup's Checkup step draws it open, since the step
    is the list. One partial, so the two never differ in what they
    say.

    The id is the one the status line where mail is written links to
    (#tssg-mail-checkup), and a folded section opens when the page is
    reached that way.

    Variables:
      $folded (bool) folded under its summary until pressed
--}}

<x-tssg.section
    title="Checkup"
    id="tssg-mail-checkup"
    class="tssg-mail-checkup-section"
    :collapsible="$folded"
    :initialCollapsed="$folded">

    <x-slot:titleActions>
        <x-tssg.mail-checkup :summary="true" />
    </x-slot:titleActions>

    <x-tssg.mail-checkup :summarised="true" />
</x-tssg.section>
