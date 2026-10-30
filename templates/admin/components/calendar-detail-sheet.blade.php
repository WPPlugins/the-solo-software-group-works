<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/calendar-detail-sheet.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The calendar's detail sheet, empty. calendar.js puts the detail
    route's html into the body and shows the sheet through
    TSSGModalSwipe, which owns display; the panel is its scroller
    and swipe target. Anything carrying data-calendar-sheet-close
    closes it: the scrim and the button, whose cross calendar.css
    draws. The grip and the button ride a bar that stays at the top
    while the panel scrolls, as the item's actions stay at its foot.
--}}

<div class="tssg-calendar-sheet"
     data-calendar-sheet
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-calendar-sheet-title"
     style="display:none;">

    <div class="tssg-calendar-sheet__scrim" data-calendar-sheet-close></div>

    <div class="tssg-calendar-sheet__panel" data-calendar-sheet-panel>
        <div class="tssg-calendar-sheet__bar">
            <span class="tssg-calendar-sheet__grip" aria-hidden="true"></span>

            <button type="button"
                    class="tssg-calendar-sheet__close"
                    data-calendar-sheet-close
                    aria-label="Close"></button>
        </div>

        <div class="tssg-calendar-sheet__body" data-calendar-sheet-body></div>
    </div>

</div>
