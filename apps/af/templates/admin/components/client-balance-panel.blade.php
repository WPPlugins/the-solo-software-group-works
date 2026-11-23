<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/client-balance-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Balance panel on the two client edit pages (ClientBalancePanel),
    on core's sidebar and info classes only: the CRM's pages load no
    Books stylesheet.
--}}

<x-tssg.sidebar-panel title="Balance"
                      id="tssg-client-balance-panel"
                      :data-attrs="['panel-refresh' => 'tssg_af_client_balance_panel', 'model-id' => $clientId]"
                      description="What Books carries for this client across every invoice, payment and credit.">
    @if(!$ready)
        <p class="tssg-sidebar-empty-state">Books isn't set up yet, so nothing has posted.</p>
    @elseif(!$hasActivity)
        <p class="tssg-sidebar-empty-state">Nothing has posted for this client yet.</p>
    @else
        <div class="tssg-info-grid">
            <x-tssg.info-item label="Open receivable" :value="$receivable" />
            <x-tssg.info-item label="Credits on account" :value="$credits" />
            <x-tssg.info-item label="Lifetime billed" :value="$billed" :full-width="true" />
        </div>
    @endif
</x-tssg.sidebar-panel>
