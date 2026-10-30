<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/wizard/wizard-owner.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 4, someone-else mode: designate the owner instead of
    filling a profile. The select autosaves OWNER_USER_ID
    through the standard settings path; where team seats are
    available each user has a hidden RoleAssignment row and
    wizard.js shows the one matching the selection so a CRM
    role can be granted inline. Otherwise the owner works
    through the WordPress Administrator backstop, so a hint
    replaces the control.

    Variables:
      $users        (array) Team-tab-shaped rows
      $ownerUserId  (int)
      $teamLicensed (bool)
      $wpUsersUrl   (string)
--}}

<div class="tssg-wizard-panel w-panel-other">

    <h2 class="tssg-wizard-step-title">{{ __('Who runs this business?', 'the-solo-software-group-works') }}</h2>
    <p class="tssg-wizard-step-lead">
        {{ __('The owner is who the CRM notifies about client activity and treats as the primary sender.', 'the-solo-software-group-works') }}
    </p>

    <div class="tssg-wizard-card">
        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="tssg-wizard-owner">{{ __('Owner', 'the-solo-software-group-works') }}</label>
                    </th>
                    <td class="setting-field">
                        <select id="tssg-wizard-owner"
                                data-autosave-key="owner_user_id"
                                data-searchable="true"
                                data-prefill="0">
                            <option value="">{{ __('Choose a user', 'the-solo-software-group-works') }}</option>
                            @foreach($users as $user)
                                <option value="{{ $user['id'] }}"
                                        @if($user['isOwner']) selected @endif>
                                    {{ $user['name'] }} ({{ $user['email'] }})
                                </option>
                            @endforeach
                        </select>
                        <p class="description">
                            @if($hasTeamTab ?? false)
                                {{ __('Need to add them? Create their WordPress account first, then re-open this step or use Settings > Team.', 'the-solo-software-group-works') }}
                            @else
                                {{ __('Need to add them? Create their WordPress account first, then re-open this step.', 'the-solo-software-group-works') }}
                            @endif
                            <a class="tssg-link" href="{!! esc_url($wpUsersUrl) !!}" target="_blank" rel="noopener">{{ __('Open WordPress Users', 'the-solo-software-group-works') }}</a>
                        </p>
                    </td>
                </tr>
            </tbody>
        </table>

        @if($teamLicensed)
            @includeIf('admin.modules.wizard.wizard-owner-roles')
        @else
            <p class="description tssg-wizard-owner-hint">
                {{ __('The owner should be a WordPress Administrator account; administrators have full CRM access automatically.', 'the-solo-software-group-works') }}
            </p>
        @endif
    </div>

    <footer class="tssg-wizard-footer">
        <button type="button"
                class="tssg-btn tssg-btn-secondary"
                data-wizard-back>
            {{ __('Back', 'the-solo-software-group-works') }}
        </button>
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button"
                class="tssg-btn-inline tssg-wizard-skip-step"
                data-wizard-skip>
            {{ __('Skip', 'the-solo-software-group-works') }}
        </button>
        <button type="button"
                class="tssg-btn tssg-btn-primary"
                data-wizard-next>
            {{ __('Next', 'the-solo-software-group-works') }}
        </button>
    </footer>

</div>
