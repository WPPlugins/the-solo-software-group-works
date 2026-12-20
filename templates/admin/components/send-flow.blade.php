<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/send-flow.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The sheets a send walks through, drawn once and empty: the box,
    the picker, the picker's filters and the confirm. send.js fills
    each with what SendHandler answers as the person reaches it. The
    filters sheet is drawn after the picker's, so it stands over it.
    The email step is the email modal's sheet and the text step is the
    text modal's, which the paid build draws through the slot below.
--}}

<x-tssg.sheet id="tssg-send-box"
              title="Send"
              class="tssg-send-sheet tssg-send-sheet--box"
              data-send-sheet="box" />

<x-tssg.sheet id="tssg-send-picker"
              title="Pick who"
              class="tssg-send-sheet tssg-send-sheet--picker"
              data-send-sheet="picker" />

<x-tssg.sheet id="tssg-send-filters"
              title="Filters"
              class="tssg-send-sheet tssg-send-sheet--filters"
              data-send-filters-sheet />

<x-tssg.sheet id="tssg-send-confirm"
              title="Look it over"
              class="tssg-send-sheet tssg-send-sheet--confirm"
              data-send-sheet="confirm" />

{{-- The text modal is the paid build's (texts are Premium), so it
     lives in a partial the free build strips. --}}
@includeIf('admin.partials.text-compose-slot')
