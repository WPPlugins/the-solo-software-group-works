<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/posting-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The editor's Posting panel: one component, which
    DocumentPanelHandler renders again for the refresh.

    Variables: $model (the expense, bill or trip), $postingAction
--}}

<x-tssg.posting-panel :document="$model" :action="$postingAction" />
