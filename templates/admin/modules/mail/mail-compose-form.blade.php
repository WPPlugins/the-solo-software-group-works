<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/mail-compose-form.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The email modal's body (MAIL.md, Part 10, The email modal): Sending
    as, the name and the address it leaves from, with Change where
    there is more than one; To with Cc and Bcc, the lines that apply to
    them, the subject, the words, what rides underneath, This is
    promotional where a client is on it (Part 18), the files and Nudge
    me if no reply; and at the foot Send and Schedule, with Discard
    under them. MailComposeHandler answers it as the modal opens, and
    mail-compose.js starts what is in it.

    A new email of a person whose role sends to a list ($lists,
    Mail\Copies) has three things more: the Client picker at the end of
    To, Send separately under To once it names two people, and The
    business under Change, which turns Send and Schedule into Next,
    since the send's confirm sends it (MAIL.md, Part 25). The line
    under its This is promotional follows the email (decision 183).

    The root names the record its fields save into (data-model-scope),
    so the autosave, the editor and the file upload write the draft
    and not the page's own record. data-mail-draft is set once the
    email has its row: a new one gets it on the first keystroke, and
    only fields under it save themselves.

    There is no Save button. Every field saves itself as it changes,
    and the green check by the buttons says so.

    Variables from MailCompose::formData(): see the class.
--}}

<div class="tssg-mail-compose"
     data-mail-compose
     data-model-scope
     data-model-class="{{ $modelClass }}"
     data-model-id="{{ $id ?: '' }}"
     @if($id) data-mail-draft="{{ $id }}" @endif
     data-mail-mailbox="{{ $mailboxId }}"
     data-mail-kind="{{ $kind }}"
     data-mail-state="{{ $state }}"
     data-mail-thread="{{ $threadId }}"
     data-mail-title="{{ $title }}"
     @if($business) data-mail-business @endif
     @unless($editable) data-mail-locked @endunless>

    @if($notice !== '')
        <div class="tssg-mail-compose__notice" data-mail-notice>
            <p>{{ $notice }}</p>
            @if($canEdit)
                <div class="tssg-btn-row">
                    <button type="button" class="tssg-btn tssg-btn-secondary" data-mail-edit>Edit</button>
                    @if($canRetry)
                        <button type="button" class="tssg-btn tssg-btn-primary" data-mail-retry>Send again</button>
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{-- Who it is sent as: the name and the address it leaves from,
         with Change where there is more than one --}}
    <div class="tssg-mail-compose__from">
        <span class="tssg-mail-compose__from-mark" aria-hidden="true"><x-tssg.icon name="mail" /></span>
        <span class="tssg-mail-compose__from-text">
            <span class="tssg-mail-compose__from-label">Sending as</span>
            <span class="tssg-mail-compose__from-who" data-mail-from-who>
                @if($fromName !== '')
                    <span class="tssg-mail-compose__from-name">{{ $fromName }}</span>
                @endif
                <span class="tssg-mail-compose__from-address">{{ $fromAddress }}</span>
            </span>
        </span>
        @if($editable && count($choices) > 1)
            <button type="button"
                    class="tssg-mail-compose__change"
                    data-mail-change
                    aria-expanded="false"
                    aria-controls="tssg-mail-mailboxes">Change</button>
        @endif
    </div>

    @if($fromNote !== '')
        <p class="tssg-mail-compose__carries">{{ $fromNote }}</p>
    @endif

    @if($editable && count($choices) > 1)
        <div class="tssg-mail-compose__mailboxes" id="tssg-mail-mailboxes" data-mail-mailboxes hidden>
            <x-tssg.choice-list label="Send as">
                @foreach($choices as $choice)
                    <x-tssg.choice name="tssg_mail_from"
                                   :value="$choice['value']"
                                   :label="$choice['label']"
                                   :note="$choice['note']"
                                   :checked="$choice['checked']"
                                   input-attr="mail-from"
                                   :input-id="$choice['inputId']" />
                @endforeach
            </x-tssg.choice-list>
        </div>
    @endif

    <div class="tssg-mail-compose__people">
        {{-- The Client picker stands at the end of To: the send's own
             picker of clients, whose picks land in To as people --}}
        <x-tssg.recipients name="to_json"
                           id="tssg-mail-to"
                           label="To"
                           :value="$to"
                           :search-action="$search"
                           :typed="$typed"
                           :autosave="true"
                           :disabled="!$editable"
                           :placeholder="$typed ? 'Type a name or an address' : 'Type a name'">
            @if($lists)
                <x-slot:end>
                    <button type="button" class="tssg-mail-compose__picker" data-mail-picker aria-label="Client picker">
                        <x-tssg.icon name="team" />
                        <span class="tssg-mail-compose__picker-label" aria-hidden="true">Client picker</span>
                    </button>
                </x-slot:end>
            @endif
        </x-tssg.recipients>

        {{-- Send separately (decision 177): offered once To names two
             people, and on for good while the email is sent as the
             business --}}
        @if($lists)
            <div class="tssg-mail-compose__separately" data-mail-separately-row @if(!$business && count($to) < 2) hidden @endif>
                <x-tssg.toggle-switch name="tssg_mail_separately"
                                      label="Send separately: each gets their own copy"
                                      :checked="$separately"
                                      input-attr="mail-separately"
                                      input-id="tssg-mail-separately"
                                      :hint="$business ? 'Sent as the business, each person always gets their own copy.' : 'Each copy leaves from this mailbox as an email of its own, paced as a list is, and sits in its Sent.'"
                                      :disabled="$business" />
            </div>
        @endif

        @if($editable)
            <button type="button"
                    class="tssg-mail-compose__copies-open"
                    data-mail-copies-open
                    @if($copies) hidden @endif>Cc and Bcc</button>
        @endif
    </div>

    <div class="tssg-mail-compose__copies" data-mail-copies @if(!$copies) hidden @endif>
        <x-tssg.recipients name="cc_json"
                           id="tssg-mail-cc"
                           label="Cc"
                           :value="$cc"
                           :search-action="$search"
                           :typed="$typed"
                           :autosave="true"
                           :disabled="!$editable"
                           :placeholder="$typed ? 'Type a name or an address' : 'Type a name'" />
        <x-tssg.recipients name="bcc_json"
                           id="tssg-mail-bcc"
                           label="Bcc"
                           :value="$bcc"
                           :search-action="$search"
                           :typed="$typed"
                           :autosave="true"
                           :disabled="!$editable"
                           :placeholder="$typed ? 'Type a name or an address' : 'Type a name'" />
    </div>

    {{-- The lines that apply to who it is to, redrawn as they change --}}
    <div class="tssg-mail-compose__lines" data-mail-lines>
        @foreach(array_merge($bounced, $optedOut) as $line)
            <p class="tssg-mail-compose__line">{{ $line }}</p>
        @endforeach
    </div>

    <div class="field text-field tssg-mail-compose__subject">
        <label for="tssg-mail-subject" class="field-label">
            <strong>Subject</strong>
        </label>
        <input type="text"
               id="tssg-mail-subject"
               class="widefat autosave-field"
               data-field="subject"
               value="{{ $subject }}"
               maxlength="255"
               autocomplete="off"
               @if(!$editable) disabled @endif>
    </div>

    {{-- AI Fix stands in the corner of the words, and the chips the
         assistant's sheet offers on the email ride with it, where the
         build has them and the email is still a draft (MAIL.md, Part
         13, decisions 173 and 174). A send's lent modal has its own
         body and no draft row, so it draws none. --}}
    <x-tssg.email-editor :model="$item" :compose="true" :rows="8" :signature="$signature">
        @if($editable)
            <x-slot:corner>
                @includeIf('admin.modules.mail.partials.mail-assist', ['where' => 'compose', 'kind' => $kind])
            </x-slot:corner>
        @endif
    </x-tssg.email-editor>

    {{-- Saved replies (Mail\SavedReplies): the list is asked for on the
         press, and the one chosen is put in the draft, free to edit --}}
    @if($editable)
        <div class="tssg-mail-compose__replies" data-mail-replies>
            <button type="button" class="tssg-btn tssg-btn-secondary" data-mail-replies-open aria-expanded="false">Insert a saved reply</button>
            <div class="tssg-mail-compose__replies-list" data-mail-replies-list role="menu" hidden></div>
        </div>
    @endif

    @if($canQuote)
        <x-tssg.toggle-switch name="tssg_mail_quote"
                              label="Add the earlier email underneath"
                              :checked="$quotes"
                              input-attr="mail-quote"
                              input-id="tssg-mail-quote"
                              :hint="$quoteNote"
                              :disabled="!$editable" />
    @endif

    {{-- This is promotional (MAIL.md, Part 18): offered once a client
         is on the email, and kept in sight while it is on. It saves
         itself as any field does. For a person who may send to a list
         its line follows the email (decision 183), from the lines the
         row carries. --}}
    <div class="tssg-mail-compose__promotional"
         data-mail-promotional
         @foreach($promoteLines as $key => $line) data-mail-promote-{{ $key }}="{{ $line }}" @endforeach
         @unless($promotable || $promotional) hidden @endunless>
        <x-tssg.toggle-switch name="promotional"
                              label="This is promotional"
                              :checked="$promotional"
                              input-id="tssg-mail-promotional"
                              :hint="$promoteNote"
                              :disabled="!$editable" />
    </div>

    @if($carries !== '')
        <p class="tssg-mail-compose__carries">{{ $carries }}</p>
    @endif

    <div class="tssg-mail-compose__files" data-mail-files>
        <x-tssg.file-upload :model="$item"
                            name="tssg_mail_files"
                            label="Files"
                            upload-dir="mail"
                            :searchable-thumb-select="false" />
        <p class="field-hint" data-mail-bytes>{{ $bytesLine }}</p>
    </div>

    {{-- Nudge me if no reply (MAIL.md, Part 14), one of the email's
         options, where the build has it. Paid. Copies are emails of
         their own, so it folds away while the email leaves as copies,
         and an email sent as the business has no mailbox to be
         answered in, so it is not drawn. --}}
    @if($editable && !$business)
        <div class="tssg-mail-compose__nudge-row" data-mail-nudge-row @if($separately && count($to) > 1) hidden @endif>
            @includeIf('admin.modules.mail.partials.mail-compose-nudge', ['itemId' => (int) ($item->id ?? 0)])
        </div>
    @endif

    @if($editable)
        {{-- Schedule: a day and a time, folded until it is asked for --}}
        @unless($business)
        <div class="tssg-mail-compose__schedule" data-mail-schedule hidden>
            <p class="tssg-mail-compose__schedule-title">Send it later</p>
            <div class="tssg-mail-compose__when">
                <div class="field">
                    <label for="tssg-mail-day" class="field-label"><strong>Day</strong></label>
                    <input type="date" id="tssg-mail-day" value="{{ $day }}" min="{{ $today }}" data-mail-day>
                </div>
                <div class="field">
                    <label for="tssg-mail-time" class="field-label"><strong>Time</strong></label>
                    <input type="time" id="tssg-mail-time" value="{{ $time }}" step="300" data-mail-time>
                </div>
            </div>
            <p class="tssg-mail-compose__schedule-hint">It waits in Drafts until then, where it can be opened and changed.</p>
        </div>
        @endunless

        {{-- The sheet's foot (x-tssg.modal-footer), wide: Send and
             Schedule across it, half each, side by side on a phone too,
             and while a time is picked Schedule and Cancel in their
             place (MAIL.md, decision 204). Sent as the business, Next
             alone, to the send's confirm, which has Send and Schedule
             of its own. Under them the answer to a press, then Discard
             in the middle with the saved check beside it --}}
        <x-tssg.modal-footer class="tssg-mail-compose__foot" data-mail-foot :wide="true">
            @if($business)
                <x-tssg.modal-button tone="primary" data-mail-next>Next</x-tssg.modal-button>
            @else
                <x-tssg.modal-button tone="primary" data-mail-send>Send</x-tssg.modal-button>
                <x-tssg.modal-button data-mail-schedule-open>Schedule</x-tssg.modal-button>
                <x-tssg.modal-button tone="primary" data-mail-schedule-send hidden>Schedule</x-tssg.modal-button>
                <x-tssg.modal-button data-mail-schedule-cancel hidden>Cancel</x-tssg.modal-button>
            @endif
            <x-slot:line>
                <p class="tssg-mail-compose__error" data-mail-error role="alert" hidden></p>
                <button type="button" class="tssg-mail-compose__discard" data-mail-discard>Discard</button>
                <p class="tssg-mail-compose__saved" data-mail-saved role="status" aria-live="polite"><span class="tssg-mail-compose__check" aria-hidden="true"></span><span class="screen-reader-text" data-mail-saved-text></span></p>
            </x-slot:line>
        </x-tssg.modal-footer>
    @endif
</div>
