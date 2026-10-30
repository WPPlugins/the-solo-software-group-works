<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/attachments-section.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.section :title="$title" :hint="$hint">
    <x-tssg.file-upload
        :model="$model"
        name="attachments"
        :multiple="$multiple"
        :accept="$accept"
        :searchable-thumb-select="$searchableThumbSelect"
    />
</x-tssg.section>
