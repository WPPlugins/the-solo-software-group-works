<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/partials/move-card.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One card of a move (MOVE.md, Cards), rendered by
    TSSG\Works\Components\MoveCard: its name and where it stands,
    What to export behind a closed disclosure, its file, Check and
    Import, and three regions move.js fills: the progress line, what
    a check found (with the card's own controls and the questions a
    person answers), and the result. A file reaches the card from the
    page's drop zone, which works out which list a file is, or from
    Upload directly to here, which says it. The file on the card is
    drawn as its tile, the thumbnail with the X that takes it away,
    with the line under it that says how it got here: detected,
    uploaded directly, or read with the columns a person picked.
    While a file is on the card the standing line and the line under
    the buttons say where it stands and what Import is waiting for
    (move.js).

    The buttons stand in core's button row, one width and centered
    (COMPONENTS.md, A row of buttons).

    On the move page a card is folded to its name and its standing
    line (the Section component's collapse) until a file is on it or
    a person opens it; one that an earlier run left something on is
    drawn open.

    A blocked card has no file controls: it says why it cannot run
    yet, with the one link that opens it. A card that is no list has no Import: its
    panel carries its own action. With $standalone the card is
    wrapped in the container move.js binds to, for a page that draws
    one card inside its own flow.

    Variables from the component:
      $present  (bool)    false when no card of this build reads the list
      $source   (string)  $list (string)  $label (string)
      $standing (string)  where the card stands, '' when nothing was imported yet
      $export   (string)  what to export and where, '' for none
      $blocked  (?string) why the card cannot run, null when it can
      $unblock  (array)   label and url of what opens a blocked card, [] for none
      $walks    (bool)    whether the card reads rows and has Import
      $importLabel (string) what the Import button reads: Import to CRM
      $standingView (string) a view of the card's app for what an earlier
                          run left waiting, '' for none
      $standingData (array) what that view is drawn with
      $standalone (bool)  $accept (string)
      $folded   (bool)    whether the card opens folded to its header
      $stagedJson (string) for a card drawn alone, the file staged on it earlier, as JSON
--}}

@if($present)

    @if($standalone)
        <div class="tssg-move tssg-move--single" data-source="{{ $source }}" data-move-staged="{{ $stagedJson }}">
    @endif

    <x-tssg.section
        :title="$label"
        :id="'tssg-move-card-' . $list"
        :collapsible="!$standalone"
        :initialCollapsed="$folded"
        class="tssg-move-card"
        data-move-card="{{ $list }}"
        data-move-label="{{ $label }}"
        data-walks="{{ $walks ? '1' : '0' }}">

        {{-- Where the card stands, in its header, so a folded card
             still says it. data-stands is what the server last said.
             While a file is on the card move.js draws the file's own
             state here, and what Works already holds of the list on
             the line under it. --}}
        <x-slot:titleActions>
            <p class="tssg-move-standing" data-move-standing data-none="Not started" data-stands="{{ $standing }}">{{ $standing !== '' ? $standing : 'Not started' }}</p>
            <p class="tssg-move-standing-before" data-move-standing-before hidden></p>
        </x-slot:titleActions>

        @if($blocked !== null)

            <p class="tssg-move-blocked">{{ $blocked }}</p>
            @if(!empty($unblock['url']))
                <div class="tssg-btn-row">
                    <a href="{!! esc_url($unblock['url']) !!}" class="tssg-btn tssg-btn-secondary">{{ $unblock['label'] ?? 'Set up' }}</a>
                </div>
            @endif

        @else

            {{-- What an earlier run left that still waits for the person,
                 in the card's own app's words. move.js empties it once
                 a new run's result is drawn. --}}
            <div class="tssg-move-standing-panel" data-move-standing-panel>
                @if($standingView !== '')
                    @includeIf($standingView, $standingData)
                @endif
            </div>

            @if($export !== '')
                <details class="tssg-move-export">
                    <summary>What to export</summary>
                    <p>{{ $export }}</p>
                </details>
            @endif

            <div class="tssg-move-file">
                <input type="file" id="tssg-move-file-{{ $list }}" data-move-file accept="{{ $accept }}" hidden>

                {{-- The file in this section: its tile, with the X
                     that takes it away, and under it how the file
                     got here. move.js shows it while a file is on
                     the card, and while one chosen here travels. --}}
                <div class="tssg-move-onfile" data-move-onfile hidden>
                    @include('admin.modules.move.partials.move-tile')
                    <p class="tssg-move-onfile-how" data-move-file-how></p>
                </div>

                {{-- Another file that waits for this section while it
                     holds one: which, and the press that swaps them.
                     Nothing is removed by either. --}}
                <p class="tssg-move-next" data-move-next hidden>
                    <span data-move-next-text></span>
                    <button type="button" class="tssg-link" data-move-next-go>Use it now</button>
                </p>

                {{-- With no file here: the way to put one straight
                     into this list, with no sorting. --}}
                <div class="tssg-move-choose" data-move-choose-block>
                    <div class="tssg-btn-row">
                        <button type="button" class="tssg-btn tssg-btn-secondary" data-move-choose data-target="tssg-move-file-{{ $list }}">Upload directly to {{ $label }}</button>
                    </div>
                    <p class="tssg-btn-row-hint">
                        @if($standalone)
                            The file you choose is read as {{ $label }}.
                        @else
                            A file chosen here is read as {{ $label }}, with no sorting. To have Works work out which list a file is, drop it in Your files at the top.
                        @endif
                    </p>
                </div>
            </div>

            {{-- A file chosen here that another card reads more
                 surely: which card, and the one press that takes it
                 there. The person chose this list and is not
                 overruled. --}}
            <p class="tssg-move-looks" data-move-looks hidden>
                <span data-move-looks-text></span>
                <button type="button" class="tssg-link" data-move-to></button>
            </p>

            <div class="tssg-move-ask-here" data-move-ask-here hidden></div>

            <p class="tssg-move-progress" data-move-progress hidden></p>

            <div class="tssg-move-found" data-move-found hidden></div>

            <div class="tssg-move-actions" data-move-actions hidden>
                <div class="tssg-btn-row">
                    <button type="button" class="tssg-btn {{ $walks ? 'tssg-btn-secondary' : 'tssg-btn-primary' }}" data-move-check>Check</button>
                    @if($walks)
                        <button type="button" class="tssg-btn tssg-btn-primary" data-move-bring disabled>{{ $importLabel }}</button>
                    @endif
                </div>
                {{-- Why Import is held, or what each press does;
                     move.js keeps it true to the card's state. --}}
                <p class="tssg-btn-row-hint tssg-move-actions-hint" data-move-actions-hint aria-live="polite">Check reads the file and saves nothing.</p>
            </div>

            <div class="tssg-send-feedback" data-move-card-feedback style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>

            <div class="tssg-move-result" data-move-result hidden></div>

        @endif

    </x-tssg.section>

    @if($standalone)
            @include('admin.modules.move.partials.move-columns')
        </div>
    @endif

@endif
