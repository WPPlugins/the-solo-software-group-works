<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/bill-payments-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The bill editor's Payments and credits panel: one component, which
    DocumentPanelHandler renders again for the refresh.

    Variables: $model (the bill)
--}}

<x-tssg.bill-payments-panel :bill="$model" />
