<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/sidebar/invoice-activity.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.activity-panel
    :activity="$activity ?? []"
    :model-class="get_class($model)"
    :model-id="$model->id ?? 0" />
