<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/client-balance-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Included by the admin-edit layout on tssg-client-residential and
    tssg-client-commercial through AfApp::sidebarPanels(), with the
    host page's variables: $model is the client. The component stands
    down without the Books grant.
--}}

<x-tssg.client-balance-panel :client-id="(int) ($model->id ?? 0)" />
