<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/user-profile-fields.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Shared CRM profile field set; see UserProfileFields for
    the props. Signoff lives with Identity so the wizard's
    signature-free rendering stays whole; the signature pad
    composes only where includeSignature is set.
--}}

<x-tssg.section
    :title="__('Identity', 'the-solo-software-group-works')"
    :hint="$identityHint">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-input
                name="user_settings[user_display_name]"
                :label="__('Display Name', 'the-solo-software-group-works')"
                :value="$values['user_display_name']"
                autosaveKey="user_display_name"
                saveAttr="user-setting-key"
                data-prefill="{{ $prefillFlag('user_display_name') }}"
                :placeholder="__('Name your clients see on outgoing messages', 'the-solo-software-group-works')"
                :description="$displayNameDescription"
            />

            <x-tssg.setting-input
                type="email"
                name="user_settings[user_email]"
                :label="__('Email', 'the-solo-software-group-works')"
                :value="$values['user_email']"
                autosaveKey="user_email"
                saveAttr="user-setting-key"
                data-prefill="{{ $prefillFlag('user_email') }}"
                :placeholder="__('Reply-to address for CRM messages', 'the-solo-software-group-works')"
                :description="$emailDescription"
            />

            <x-tssg.setting-input
                type="tel"
                name="user_settings[user_phone]"
                :label="__('Phone', 'the-solo-software-group-works')"
                :value="$values['user_phone']"
                autosaveKey="user_phone"
                saveAttr="user-setting-key"
                data-format="phone"
                :placeholder="__('Your mobile number', 'the-solo-software-group-works')"
                :description="$phoneDescription"
            />

            {{-- Work-text consent row, in a partial the free build
                 strips (SMS is a paid module). --}}
            @includeIf('admin.partials.profile-sms-optin')

            <x-tssg.setting-file-upload
                name="user_settings[user_photo_url]"
                :label="__('Profile Photo', 'the-solo-software-group-works')"
                :currentUrl="$values['user_photo_url']"
                autosaveKey="user_photo_url"
                saveAttr="user-setting-key"
                uploadDir="user-profile"
                crop="square"
                :description="$photoDescription"
            />

            <x-tssg.setting-textarea
                name="user_settings[user_email_signoff]"
                :label="__('Email Signoff', 'the-solo-software-group-works')"
                :value="$values['user_email_signoff']"
                autosaveKey="user_email_signoff"
                saveAttr="user-setting-key"
                :rows="3"
                :placeholder="__('Your personal sign-off line, used as {signoff} in templates', 'the-solo-software-group-works')"
                :description="__('{signoff} in templates. Merge tags such as {sender_name} work here.', 'the-solo-software-group-works')"
            />
        </tbody>
    </table>
</x-tssg.section>

@if($includeSignature)
    <x-tssg.section :title="__('Signature', 'the-solo-software-group-works')">
        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="user_signature">{{ __('Signature', 'the-solo-software-group-works') }}</label>
                    </th>
                    <td class="setting-field">
                        <x-tssg.signature-pad
                            inputName="user_settings[user_signature]"
                            inputId="user_signature"
                            autosaveKey="user_signature"
                            saveAttr="user-setting-key"
                            :value="$values['user_signature']" />
                        <p class="description">
                            {{ __('Drawn on the authorization line of documents you sign. Falls back to your display name.', 'the-solo-software-group-works') }}
                        </p>
                    </td>
                </tr>
            </tbody>
        </table>
    </x-tssg.section>
@endif
