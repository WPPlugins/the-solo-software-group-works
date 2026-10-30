<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/client/partials/client-import-mapping-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One mapping row inside the import wizard's <template>. The JS
    clones this per detected column, fills the header and sample
    text, and preselects the auto-mapped field. The select ships
    fully populated so no markup is built in JavaScript.
--}}

<div class="tssg-import-map-row">
    <div class="tssg-import-map-source">
        <span class="tssg-import-map-header"></span>
        <span class="tssg-import-map-sample"></span>
    </div>
    <select class="tssg-import-map-select">
        <option value="">Skip</option>
        @foreach($fields as $key => $label)
            <option value="{{ $key }}">{{ $label }}</option>
        @endforeach
    </select>
</div>
