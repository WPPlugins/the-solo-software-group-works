<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/partials/move-columns.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Which list is this? and Pick the columns (MOVE.md, Layouts), as
    two templates move.js clones for a file no card recognised, or
    one whose card could not find the columns it expects. The script
    fills the names and the options as text and builds no markup.
    The form opens on why it is asking, says under the list what
    that list needs of a file, and holds its button while a column
    the list cannot do without has none picked. Saving posts
    tssg_move_assign; the layout is kept once the file has been
    imported, so the same export is recognised from then on and a
    file that was taken away teaches the page nothing. The form's two
    buttons stand in core's button row.

    Where the build carries the assistant and a provider can be
    asked, the question also offers Read this file with AI
    (partials.move-layout-read, reached through @includeIf): the
    reading fills this same form, and the person confirms it or
    changes it here.

    A page may hold the pair twice or more, since a card drawn
    standalone brings its own, so the script takes the first of each
    it finds.
--}}

<template data-move-template="ask">
    <div class="tssg-move-ask" data-move-ask>
        <p class="tssg-move-ask-file">
            <strong data-move-ask-name></strong>
            <span class="tssg-move-ask-rows" data-move-ask-rows></span>
        </p>

        <p class="tssg-move-ask-why" data-move-ask-why></p>

        {{-- A file chosen on a card that another card reads more
             surely: the press that moves it there, above the columns
             nobody then has to pick. --}}
        <div class="tssg-btn-row tssg-move-ask-move">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-move-ask-move hidden></button>
        </div>

        <div class="field tssg-move-ask-list">
            <label class="field-label">Which list is this?</label>
            <select class="widefat" data-move-ask-list>
                <option value="">Choose a list</option>
            </select>
            <span class="field-hint" data-move-ask-reads hidden></span>
        </div>

        @includeIf('admin.modules.move.partials.move-layout-read')

        <div class="tssg-move-ask-columns" data-move-ask-columns hidden>
            <p class="field-label">Pick the columns</p>
            <p class="field-hint" data-move-ask-missing aria-live="polite"></p>
            <div class="tssg-move-columns" data-move-columns></div>
            <p class="field-hint">Works keeps this layout once the file has been imported, so the same export is recognized next time.</p>
        </div>

        <div class="tssg-btn-row tssg-move-ask-actions">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-move-ask-drop>Remove the file</button>
            <button type="button" class="tssg-btn tssg-btn-primary" data-move-ask-save disabled>Use this list</button>
        </div>
    </div>
</template>

<template data-move-template="column">
    <div class="tssg-move-column" data-move-column>
        <span class="tssg-move-column-name">
            <span class="tssg-move-column-header" data-move-column-header></span>
            <span class="tssg-move-column-sample" data-move-column-sample></span>
        </span>
        <select data-move-column-field>
            <option value="">Leave out</option>
        </select>
    </div>
</template>
