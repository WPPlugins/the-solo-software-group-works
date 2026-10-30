<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/list-display.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="tssg-list-table-wrapper">
    <table class="tssg-list-table"
           id="tssg-list-table"
           data-model-class="{{ $modelClass }}"
           @if($isStandard())
               data-edit-slug-prefix="{{ $editSlugPrefix }}-"
               data-type-field="type"
           @endif
           data-sort-by="{{ $result->sortField ?? 'created_at' }}"
           data-sort-dir="{{ $result->sortDir ?? 'DESC' }}"
           data-columns="{{ wp_json_encode($clientColumns()) }}"
           data-filters="{{ wp_json_encode($filtersMap) }}"
           data-filters-sig="{{ $filtersSignature() }}"
           data-columns-sig="{{ $columnsSignature() }}"
           data-view-mode="{{ $viewMode }}"
           @if(!empty($systemIds))
               data-system-ids="{{ wp_json_encode($systemIds) }}"
           @endif
           @if($rowTemplate)
               data-row-template="{{ $rowTemplate }}"
           @endif
           @if($backSlug)
               data-back-slug="{{ $backSlug }}"
           @endif>

        @if($isStandard())
            <x-tssg.record-list
                :items="$result->items"
                :result="$result"
                :model-class="$modelClass"
                :edit-slug-prefix="$editSlugPrefix"
                :columns="$columns"
            />
        @else
            {{ $slot }}
        @endif

    </table>
</div>

{{-- Infinite scroll sentinel --}}
<div id="infinite-scroll-sentinel"
     data-has-more="{{ $result->hasMorePages() ? 'true' : 'false' }}"
     data-next-page="{{ $result->currentPage + 1 }}"
     data-per-page="{{ $result->perPage }}"
     data-total-pages="{{ $result->totalPages() }}"
     data-total-items="{{ $result->total }}">
</div>
