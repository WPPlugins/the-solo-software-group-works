<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/partials/dashboard-setup.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Books dashboard's setup card (AfApp::dashboardPanels(),
    modules/setup.md 4): one component that reads whether Books is
    set up and how far its first read of the CRM has come. Before
    Finish it is the only panel; after it, the first, until the read
    has finished and it draws nothing.
--}}

<x-tssg.books-setup-card />
