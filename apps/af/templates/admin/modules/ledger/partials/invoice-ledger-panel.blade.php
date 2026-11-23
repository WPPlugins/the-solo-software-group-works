<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/invoice-ledger-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Included by the admin-edit layout on tssg-invoice-edit through
    AfApp::sidebarPanels(), with the host page's variables: $model is
    the invoice. The component stands down without the Books grant.
--}}

<x-tssg.invoice-ledger-panel :invoice-id="(int) ($model->id ?? 0)"
                             :reference="(string) ($model->reference_number ?? '')" />
