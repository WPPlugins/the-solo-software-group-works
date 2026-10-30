<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/messaging/partials/merge-tag-overlays.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Hidden <template> shells cloned at runtime by merge-tag-insert.js:

      tmpl-merge-tag-autocomplete  popup shown when the user types '{'
                                   inside a body textarea, plus an item
                                   row template for each tag inside it.

      tmpl-merge-tag-context-menu  right-click context menu shell. The
                                   list inside is populated by cloning
                                   the first picker's group nodes.

    Included once on any page that renders a merge-tag-picker (email
    details, mms details, campaign email/mms content).
--}}

<template id="tmpl-merge-tag-autocomplete">
    <div class="tssg-ac-popup" hidden>
        <div class="tssg-ac-list"></div>
    </div>
</template>

<template id="tmpl-merge-tag-autocomplete-item">
    <button type="button" class="tssg-ac-item">
        <span class="tssg-ac-tag"></span>
        <span class="tssg-ac-desc"></span>
    </button>
</template>

<template id="tmpl-merge-tag-context-menu">
    <div class="tssg-ctx-menu" hidden>
        <div class="tssg-ctx-search-wrap">
            <input type="text"
                   class="tssg-ctx-search"
                   placeholder="Search fields..."
                   autocomplete="off">
        </div>
        <div class="tssg-ctx-list"></div>
    </div>
</template>
