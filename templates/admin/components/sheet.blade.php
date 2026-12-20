<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/sheet.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    A sheet that opens over a page, hidden until sheet.js shows it
    through TSSGModalSwipe, which owns display. The panel is the
    scroller and the swipe target. Anything carrying data-sheet-close
    closes it: the scrim and the button, whose cross sheet.css draws.
    The grip, the title and the button ride a bar that stays at the
    top while the panel scrolls. A sheet with no title keeps the
    heading in the bar, hidden, for TSSGSheet.title() to fill.
--}}

<div id="{{ $id }}"
     {{ $attributes->class(['tssg-sheet', 'tssg-sheet--dock' => $dock, 'tssg-sheet--titled' => $hasTitle()]) }}
     data-sheet
     @if($dock) data-sheet-dock @endif
     role="dialog"
     aria-modal="true"
     aria-labelledby="{{ $labelId() }}"
     style="display:none;">

    <div class="tssg-sheet__scrim" data-sheet-close></div>

    <div class="tssg-sheet__panel" data-sheet-panel>
        <div class="tssg-sheet__bar">
            <span class="tssg-sheet__grip" aria-hidden="true"></span>

            <h2 class="tssg-sheet__title"
                id="{{ $titleId() }}"
                data-sheet-title
                @if(!$hasTitle()) style="display:none;" @endif>{{ $title }}</h2>

            <button type="button"
                    class="tssg-sheet__close"
                    data-sheet-close
                    aria-label="Close"></button>
        </div>

        <div class="tssg-sheet__body" data-sheet-body>{{ $slot }}</div>
    </div>

</div>
