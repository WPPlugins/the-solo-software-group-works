<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/vendors/partials/vendor-balance-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The vendor page's Balance panel: one component, which
    VendorHandler::balancePanel() renders again for the refresh.

    Variables: $model (the vendor)
--}}

<x-tssg.vendor-balance-panel :vendor="$model" />
