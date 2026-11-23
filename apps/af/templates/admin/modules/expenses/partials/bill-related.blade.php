<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/bill-related.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The bill's Related panel's content: the vendor, linking to its
    page, the jobs the lines are for and the invoices billed lines
    went on (round E). The content of #tssg-region-bill-related,
    swapped by BillViewRefreshHandler.

    Variables: $related (vendor, vendorUrl, jobs, invoices)
--}}

@if($related['vendor'] !== '' || $related['jobs'] !== [] || ($related['invoices'] ?? []) !== [])
    <div class="tssg-info-grid">
        @if($related['vendor'] !== '')
            <x-tssg.info-item label="Vendor" :value="$related['vendor']" :link="$related['vendorUrl']" :full-width="true" />
        @endif
        @foreach($related['jobs'] as $job)
            <x-tssg.info-item label="Job" :value="$job" :full-width="true" />
        @endforeach
        @foreach(($related['invoices'] ?? []) as $invoice)
            <x-tssg.info-item label="Billed on" :value="$invoice['label']" :link="$invoice['url']" :full-width="true" />
        @endforeach
    </div>
@else
    <p class="tssg-sidebar-empty-state">No vendor yet.</p>
@endif
