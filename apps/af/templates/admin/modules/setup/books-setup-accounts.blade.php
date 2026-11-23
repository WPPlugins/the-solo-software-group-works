<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/books-setup-accounts.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 4, Accounts: the accounts the business pays from and is paid
    into, a nickname and a kind each. The accounts already made are
    listed above one empty row, each with Remove until Finish; Add
    account sends the row (tssg_af_setup_accounts) and the step opens
    again with it listed. It is the card's action, so it stands under
    the two fields in core's button row, centered (core COMPONENTS.md,
    A row of buttons). Next sends a row left typed before it moves
    on, so nothing typed is lost. Where the build carries Banking
    each is a Banking row with its ledger account; where it does
    not, a chart account.

    A row that cannot be added says why under the nickname, in the
    field's own error state: no nickname typed, or a name the chart
    already has for another account (books-setup.js).

    Where Stripe is connected and the build carries Banking, Pay out
    to autosaves through core's settings save, as it does on the
    Banking settings tab. Skip and Finish now are on every step from
    here on, and each says under its title that it is optional and
    where the same thing is done later (partials.setup-optional).

    Variables:
      $chartReady     (bool)
      $payingAccounts (list)  account_id, name, kindLabel, card, removable
      $accountKinds   (array) kind => label
      $payoutShown    (bool)  Stripe is connected, Banking is carried and a bank account exists
      $payoutOptions  (array) account id => name, after Undeposited Funds
      $payoutValue    (string)
      $optionalSteps  (array)  step => label, later
--}}

<div class="tssg-wizard-panel" data-setup-accounts>

    <h2 class="tssg-wizard-step-title">Accounts</h2>
    <p class="tssg-wizard-step-lead">
        The accounts the business pays from and is paid into. A nickname is enough. Books never asks for a sign-in or an account number.
    </p>

    @if(!$chartReady)

        <div class="tssg-wizard-card">
            <p class="tssg-setup-waits">Create the chart of accounts first: an account here joins it.</p>
            <div class="tssg-btn-row">
                <button type="button" class="tssg-btn tssg-btn-secondary" data-setup-go="chart">Open the Chart step</button>
            </div>
        </div>

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-skip>Skip</button>
        </footer>

    @else

        @if(!$isLive)
            @include('admin.modules.setup.partials.setup-optional', ['later' => $optionalSteps['accounts']['later']])
        @endif

        @if($payingAccounts !== [])
            <div class="tssg-wizard-card">
                <h3 class="tssg-wizard-card-title">Accounts so far</h3>
                <ul class="tssg-setup-chart__list">
                    @foreach($payingAccounts as $account)
                        @include('admin.modules.setup.partials.setup-account-row')
                    @endforeach
                </ul>
                @if($isLive)
                    <p class="description">An account is renamed or archived {{ $optionalSteps['accounts']['later'] }}.</p>
                @endif
            </div>
        @endif

        <div class="tssg-wizard-card">
            <h3 class="tssg-wizard-card-title">{{ $payingAccounts === [] ? 'Add an account' : 'Add another' }}</h3>

            <div class="tssg-setup-account-form">
                <label class="field tssg-setup-account-form__field">
                    <span>Nickname</span>
                    <input type="text"
                           maxlength="100"
                           placeholder="e.g. Business Checking"
                           autocomplete="off"
                           aria-describedby="tssg-setup-account-message"
                           data-setup-account-nickname>
                </label>
                <p class="field-message field-message--error tssg-setup-account-form__message"
                   id="tssg-setup-account-message"
                   role="alert"
                   data-setup-account-message
                   hidden></p>
                <label class="tssg-setup-account-form__field">
                    <span>Kind</span>
                    <select data-setup-account-kind>
                        @foreach($accountKinds as $kind => $label)
                            <option value="{{ $kind }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <p class="description">A card is what the business owes on; everything else is money it holds.</p>

            <div class="tssg-btn-row">
                <button type="button" class="tssg-btn tssg-btn-secondary" data-setup-save="accounts">Add account</button>
            </div>
        </div>

        @if($payoutShown)
            <div class="tssg-wizard-card">
                <h3 class="tssg-wizard-card-title">Stripe payouts</h3>
                <table class="form-table" role="presentation">
                    <tbody>
                        <x-tssg.setting-select
                            name="settings[af_stripe_payout_account_id]"
                            label="Pay out to"
                            :options="$payoutOptions"
                            :value="$payoutValue"
                            autosaveKey="af_stripe_payout_account_id"
                            description="Payouts post to this account. Until one is chosen they wait in Undeposited Funds and match from there."
                        />
                    </tbody>
                </table>
            </div>
        @endif

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            @if(!$isLive)
                <button type="button" class="tssg-btn-inline tssg-wizard-skip-step" data-wizard-skip>Skip</button>
                <button type="button" class="tssg-btn-inline tssg-wizard-skip-step" data-setup-go="done">Finish now</button>
            @endif
            <button type="button" class="tssg-btn tssg-btn-primary" data-setup-next="accounts">Next</button>
        </footer>

    @endif

</div>
