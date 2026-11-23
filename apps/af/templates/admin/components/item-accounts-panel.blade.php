<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/item-accounts-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Income account panel on the CRM's item page
    (ItemAccountsPanel), on core's sidebar and field classes only:
    the page loads no Books stylesheet. A Works Admin gets the
    select, which item-accounts.js saves on change; everyone else
    reads the sentence. The select is not an autosave field, so the
    page's own save never carries it. On a draft's page the panel is
    drawn hidden behind core's draft gate, which the save that names
    the item lifts.
--}}

@if($ready)
<div class="tssg-draft-gate" @if($draft) hidden @endif>
    <x-tssg.sidebar-panel title="Income account"
                          id="tssg-item-accounts-panel"
                          :data-attrs="['model-id' => $itemId]"
                          description="Where Books posts the income of a line picked from this item. A posted invoice does not move when this changes.">
        @if($canSet)
            <x-tssg.select :model="$mapping"
                           name="income_account_id"
                           label="Posts to"
                           :options="$options"
                           :header="$defaultLabel"
                           :searchable="true"
                           :autosave="false" />
        @endif

        <p class="tssg-sidebar-tip" data-item-account-line>{{ $line }}</p>
        <p class="tssg-sidebar-tip" data-item-account-note @if($note === '') hidden @endif>{{ $note }}</p>
    </x-tssg.sidebar-panel>
</div>
@endif
