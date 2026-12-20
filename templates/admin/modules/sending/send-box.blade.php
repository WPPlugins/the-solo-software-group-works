<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/sending/send-box.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The box (MAIL.md, Part 25): Email, Text or Both, asked on the page
    Send was pressed on, starting on what the send was last. A channel
    the site cannot send is never here, and with one left the box is
    skipped altogether. Its Next is the step's one press, so it runs
    across the sheet (x-tssg.modal-footer's wide, MAIL.md, decision
    184).

    Variables from SendFlow::box():
      $label    (string) the send's name
      $choices  (array) value, label, note
      $start    (string) email, text or both
--}}

<div class="tssg-send-box" data-send-box>
    <x-tssg.choice-list label="Send it as">
        @foreach($choices as $choice)
            <x-tssg.choice name="tssg_send_channel"
                           :value="$choice['value']"
                           :label="$choice['label']"
                           :note="$choice['note']"
                           :checked="$choice['value'] === $start"
                           input-attr="send-channel"
                           :input-id="'tssg-send-channel-' . $choice['value']" />
        @endforeach
    </x-tssg.choice-list>

    <x-tssg.modal-footer :wide="true">
        <x-tssg.modal-button tone="primary" data-send-next>Next</x-tssg.modal-button>
        <x-slot:line>
            <p class="tssg-send-error" data-send-error role="alert" hidden></p>
        </x-slot:line>
    </x-tssg.modal-footer>
</div>
