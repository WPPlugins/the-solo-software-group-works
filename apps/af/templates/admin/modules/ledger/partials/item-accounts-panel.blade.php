<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/item-accounts-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Included by the admin-edit layout on tssg-item-edit through
    AfApp::sidebarPanels(), with the host page's variables: $model is
    the item and $isDraft whether it is still a draft. The component
    stands down without the Books grant and before the chart exists,
    and draws itself hidden for a draft, to be shown when the item is
    named.
--}}

<x-tssg.item-accounts-panel :item-id="(int) ($model->id ?? 0)" :draft="(bool) ($isDraft ?? false)" />
