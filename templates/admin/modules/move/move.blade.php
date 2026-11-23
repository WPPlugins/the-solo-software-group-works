<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/move.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Move from QuickBooks (MOVE.md, The page), a workflow on the list
    layout's header: the way back, one drop zone that takes one file
    or several, a card for each list an installed app imports, and
    the checklist. A dropped file is staged by move.js
    (tssg_move_stage) and lands on the card that recognises it. Under
    the zone each file is a tile, as an upload is anywhere in Works:
    its ring while it travels, then its thumbnail with the X that
    takes it away, the list it was detected as and the way down to
    that section. One no card recognises is asked about under the
    tiles with Which list is this?, drawn from the templates in the
    columns partial. Each card then has its own Check and Import.
    Nothing here autosaves and nothing is written on GET.

    On a phone the checklist is folded above the cards; from the
    tablet up it sits beside them, open (move.js opens it).

    Variables from MoveController::render():
      $source      (string)  the product being left: quickbooks
      $sourceLabel (string)  QuickBooks
      $lists       (array)   the list key of each card, in page order
      $reminders   (array)   what only the person knows, a sentence each
      $checklist   (array)   rows: key, label, complete
      $checksDone  (int)     how many of them are ticked
      $backUrl     (string)  the page the person came from, else the dashboard
      $stagedJson  (string)  the files uploaded earlier and not yet used, as JSON
      $accept      (string)  the zone's accept list
      $typesLabel  (string)  the file types in words
      $maxMb       (int)     the size cap
      $maxRows     (int)     the row cap
--}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Move from ' . $sourceLabel)

@section('content')

    <x-tssg.page-hint
        :text="'Bring your records over from ' . $sourceLabel . ', one list today and the rest whenever you like. Works keeps a record of what came in and looks there first, so nothing is added twice.'" />

    <div class="tssg-move" id="tssg-move" data-source="{{ $source }}" data-move-staged="{{ $stagedJson }}">

        <div class="tssg-move-head">
            <a href="{!! esc_url($backUrl) !!}" class="tssg-view-tab-link">
                <x-tssg.icon name="back" />
                Back
            </a>
        </div>

        <hr class="wp-header-end">

        <div class="tssg-move-layout">

            <aside class="tssg-move-side">
                @include('admin.modules.move.partials.move-checklist')
            </aside>

            <div class="tssg-move-main">

                <x-tssg.section
                    title="Your files"
                    :hint="'Export each list from ' . $sourceLabel . ' and drop the files here, in any order. Works reads each file, works out which list it is and puts it in the matching section below. Nothing is imported until you check it there. An uploaded file is kept for a day.'"
                    class="tssg-move-drop">

                    {{-- The input stays hidden, as core's upload component
                         keeps its own: the zone is the one control, a tap
                         opens the picker and a drop lands here as a change.
                         From a keyboard its prompt is that control, and
                         Enter or Space opens the picker. --}}
                    <input type="file" id="tssg-move-files" data-move-files accept="{{ $accept }}" multiple hidden>
                    <div class="upload-zone" data-target="tssg-move-files">
                        <div class="upload-prompt" role="button" tabindex="0">
                            <span class="dashicons dashicons-upload"></span>
                            <p class="upload-text"><strong>Drop your {{ $sourceLabel }} files here, one or several</strong></p>
                            <p class="upload-hint">Works sorts each file into its list. {{ $typesLabel }}, up to {{ $maxMb }} MB and {{ number_format_i18n($maxRows) }} rows each</p>
                        </div>
                    </div>

                    {{-- What became of each file dropped here, a tile a
                         file, as the upload component draws one: its
                         progress, then its thumbnail with the X, the list
                         it was detected as and the way down to that
                         section, or why it was not read. The sections sit
                         below the fold, on a phone far below, so a file
                         is answered where it was dropped. Above the
                         tiles, what is still to do: uploading a file
                         imports nothing, and the page says so. --}}
                    <p class="tssg-move-tiles-lead" data-move-tiles-lead aria-live="polite" hidden></p>
                    <div class="tssg-file-upload-queue tssg-move-tiles" data-move-tiles role="list" aria-live="polite"></div>

                    <div class="tssg-move-asks" data-move-asks hidden></div>

                    <div class="tssg-send-feedback" data-move-feedback style="display: none;">
                        <span class="tssg-send-feedback-msg"></span>
                    </div>
                </x-tssg.section>

                @if($lists === [])
                    <p class="tssg-move-none">Nothing installed here reads a {{ $sourceLabel }} file.</p>
                @endif

                @foreach($lists as $list)
                    <x-tssg.move-card :list="$list" :source="$source" />
                @endforeach

            </div>

        </div>

        @include('admin.modules.move.partials.move-columns')

        {{-- A file's tile under the zone, cloned by move.js for each
             file dropped there or chosen in a section. --}}
        <template data-move-template="tile">
            @include('admin.modules.move.partials.move-tile')
        </template>

    </div>

@endsection
