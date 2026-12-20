<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/mail-compose-send.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The email modal in a send's mode (MAIL.md, Part 25): the email step
    of a send from a record or a list, filled in by the kind. Its first
    line says who it is sent as and from which address, Sending as the
    business or the mailbox picked, with Change only where the send has one
    recipient and the person holds a mailbox that can send. To says who in a word: the one client, or
    how many are picked ("42 clients"), never every address.

    There is no draft row. The root names a scope of its own
    (data-model-scope), so the page's autosave leaves the fields alone,
    and send.js keeps each as it changes (tssg_send_keep). The email
    editor asks the send, not a record, for its blocks and its
    Preview (data-editor-*), and the Preview is filled in for the
    first person on the list. The merge tags stay tags until each copy
    is rendered.

    Variables from MailCompose::sendForm():
      $target       (array) kind, subject_model, subject_id, options
      $item         (object) body_html, for the editor
      $tags         (array) the merge tags Insert Field offers
      $subject      (string) the subject line
      $to           (string) the one recipient, '' for a list
      $fromWho      (string) the business, or the name of the mailbox picked
      $fromAddress  (string) the address it leaves from; '' where $fromWho is it
      $business     (string) the address the business's email leaves from
      $fromNote     (string) what sending as the one picked means here
      $businessNote (string) what sending as the business means, for Change
      $mailboxNote  (string) what sending from a mailbox means, for Change
      $choices      (array) the mailboxes Change offers; [] for none
      $mailboxId    (int) the mailbox picked, 0 for the business
      $kept         (bool) the words are the person's kept edits
--}}

<div class="tssg-mail-compose tssg-mail-compose--send"
     data-send-step="email"
     data-model-scope
     data-model-class="send"
     data-model-id="0"
     data-editor-blocks="tssg_send_blocks"
     data-editor-preview="tssg_send_preview"
     data-editor-params="{{ wp_json_encode($target) }}">

    <div class="tssg-mail-compose__from">
        <span class="tssg-mail-compose__from-mark" aria-hidden="true"><x-tssg.icon name="mail" /></span>
        <span class="tssg-mail-compose__from-text">
            <span class="tssg-mail-compose__from-label">Sending as</span>
            <span class="tssg-mail-compose__from-who">
                <span class="tssg-mail-compose__from-name" data-send-from-who>{{ $fromWho }}</span>
                <span class="tssg-mail-compose__from-address" data-send-from-address data-business="{{ $business }}" @if($fromAddress === '') hidden @endif>{{ $fromAddress }}</span>
            </span>
        </span>
        @if($choices !== [])
            <button type="button"
                    class="tssg-mail-compose__change"
                    data-send-change
                    aria-expanded="false"
                    aria-controls="tssg-send-mailboxes">Change</button>
        @endif
    </div>

    @if($choices !== [])
        <div class="tssg-mail-compose__mailboxes" id="tssg-send-mailboxes" data-send-mailboxes hidden>
            <x-tssg.choice-list label="Send as">
                @foreach($choices as $choice)
                    <x-tssg.choice name="tssg_send_from"
                                   :value="$choice['value']"
                                   :label="$choice['label']"
                                   :note="$choice['note']"
                                   :checked="$choice['checked']"
                                   input-attr="send-from"
                                   :input-id="$choice['inputId']" />
                @endforeach
            </x-tssg.choice-list>
        </div>
    @endif

    <p class="tssg-mail-compose__carries"
       data-send-from-note
       data-business-note="{{ $businessNote }}"
       data-mailbox-note="{{ $mailboxNote }}">{{ $fromNote }}</p>

    <div class="tssg-mail-compose__to tssg-send-to">
        <span class="tssg-mail-compose__to-label">To</span>
        <span class="tssg-mail-compose__to-who" data-send-to>{{ $to }}</span>
    </div>

    <div class="field text-field tssg-mail-compose__subject">
        <label for="tssg-send-subject" class="field-label">
            <strong>Subject</strong>
        </label>
        <input type="text"
               id="tssg-send-subject"
               class="widefat"
               data-field="subject"
               value="{{ $subject }}"
               maxlength="255"
               autocomplete="off">
    </div>

    <x-tssg.email-editor :model="$item"
                         :tags="$tags"
                         :rows="8"
                         preview-hint="Filled in for the first person on the list. Each person's copy has their own details." />

    <x-tssg.modal-footer class="tssg-mail-compose__foot">
        <x-tssg.modal-button tone="primary" data-send-next>Next</x-tssg.modal-button>
        <x-slot:line>
            <p class="tssg-send-error" data-send-error role="alert" hidden></p>
            <button type="button" class="tssg-mail-compose__discard" data-send-over @if(!$kept) hidden @endif>Start over</button>
            <p class="tssg-mail-compose__saved" data-send-saved role="status" aria-live="polite"><span class="tssg-mail-compose__check" aria-hidden="true"></span><span class="screen-reader-text">Saved</span></p>
        </x-slot:line>
    </x-tssg.modal-footer>
</div>
