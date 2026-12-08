<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/layouts/admin.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Master admin layout.

    Header renders before .wrap so the CSS full-bleed trick
    anchors to the viewport. Child layouts fill two sections:
      page-header -- above .wrap, full viewport width
      content     -- inside .tssg-wrap
--}}

{{-- Page header (outside .wrap -- full content width) --}}
@yield('page-header')

{{-- Page content --}}
<div class="wrap tssg-wrap">

    {{-- Notices region. Global notices (shown on every admin page)
         render from self-gating components dropped in the global
         block; page notices come through @yield('notices'). --}}
    <div class="tssg-notice-region">

        {{-- Global notices: self-gating components shown on every
             admin page. None today; the dashboard's own go through
             the section below. --}}

        {{-- Page notices: cron status on the dashboard, the mail
             checkup's line on the email editor, pushed via
             @section('notices'). --}}
        @yield('notices')

        {{-- One-shot result notice after a redirect. Rendered here so
             every admin page gets it from one place; $flashNotice comes
             from AbstractController's trait and is absent (harmlessly)
             on pages that do not extend it. --}}
        @include('admin.partials.flash-notice')
    </div>

    {{-- Global confirm modal --}}
    <x-tssg.confirm-modal />

    {{-- Global bug report modal, opened from the header lifebuoy
         icon. In a partial the free build strips, like the
         assistant's slot below. --}}
    @includeIf('admin.partials.bug-report-slot')

    {{-- The assistant pill and the Managed AI disclosure. Both live
         in a partial the free build strips, because a component tag
         for a class that is not shipped fails at compile time no
         matter what surrounds it; @includeIf renders nothing when
         the partial is absent. --}}
    @includeIf('admin.partials.ai-slot')

    @yield('content')

</div>

{{-- Global file modal --}}
@include('admin.partials.file-modal')
