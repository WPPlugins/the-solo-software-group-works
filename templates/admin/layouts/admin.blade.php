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

    {{-- The password asked for again before something sensitive
         (Utils\Reauth), opened by TSSGReauth.guard() from any page. --}}
    <x-tssg.password-again />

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

    {{-- The email modal's sheet, for a person who may send, opened by
         TSSGMail.compose() from any page (MAIL.md, Part 10). After the
         content, so a page's own fields come first in the document. --}}
    <x-tssg.mail-compose />

    {{-- The sheets a send walks through, for a person who may send
         (MAIL.md, Part 25): the box, the picker, the confirm and the
         text modal, opened by TSSGSend.start() from any page. --}}
    <x-tssg.send-flow />

</div>

{{-- Global file modal --}}
@include('admin.partials.file-modal')
