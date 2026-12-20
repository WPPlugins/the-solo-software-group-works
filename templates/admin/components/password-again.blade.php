<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/password-again.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The prompt for the password asked again, hidden until reauth.js
    opens it through TSSGFormModal. The sign-in name rides a hidden
    field beside the password, so a password manager offers the right
    entry. The answer to a press (a wrong password, a check that is
    resting) is said at the end of the body, where a reader hears it.
--}}

<div id="tssg-password-again"
     class="tssg-modal-overlay tssg-password-again"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-password-again-title"
     aria-describedby="tssg-password-again-why"
     hidden>

    <div class="tssg-modal-backdrop"
         data-password-again-backdrop
         aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-password-again-title">
                Type your password
            </h2>
            <button type="button"
                    class="tssg-modal-close"
                    data-password-again-close
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">

            <p class="tssg-modal-message" id="tssg-password-again-why">
                This step needs your WordPress password. It is not asked for again for {{ $minutes() }} minutes.
            </p>

            <div class="tssg-password-again__field">
                <input type="text"
                       value="{{ $login() }}"
                       autocomplete="username"
                       readonly
                       hidden>

                <label for="tssg-password-again-input">Password</label>
                <input type="password"
                       id="tssg-password-again-input"
                       class="widefat"
                       autocomplete="current-password"
                       data-password-again-input>
            </div>

            <div aria-live="polite">
                @include('admin.partials.send-feedback', ['id' => 'tssg-password-again-feedback'])
            </div>

        </div>

        <x-tssg.modal-footer>
            <x-tssg.modal-button data-password-again-cancel>Cancel</x-tssg.modal-button>
            <x-tssg.modal-button tone="primary" data-password-again-submit>Confirm</x-tssg.modal-button>
        </x-tssg.modal-footer>

    </div>
</div>
