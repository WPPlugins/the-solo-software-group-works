<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/books-setup-income.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 7, Income: where a sale is counted when its item says
    nothing. One select, Default income account, which autosaves
    through core's settings save as it does on the Accounting tab,
    with New income account as its create row (the ledger's
    quick-add modal). Most businesses leave it alone, and the step
    says so.

    Where the Library holds items, each may be given an income
    account of its own: the first fifty, behind a disclosure, each a
    select that saves as it is changed (tssg_af_item_account_save,
    the item page's own action). The rest are set on each item's
    page. Where the build carries the assistant and an item has no
    account of its own, the disclosure also offers Suggest accounts
    with AI (partials.books-assist, reached through @includeIf); an
    item changes only when the person presses Use on its suggestion.

    Variables:
      $isLive             (bool)
      $chartReady         (bool)
      $incomeDefault      (string) the account chosen, '' for Sales
      $incomeOptions      (array)  account id => label, after Sales
      $incomeAddNew       (string) the select's create row, as JSON
      $incomeItems        (list)   id, name, value: the first fifty items
      $incomeItemOptions  (array)  account id => label: the accounts an item may post to
      $incomeDefaultLabel (string) "Sales, the default"
      $incomeItemsTotal   (int)    every live item
      $incomeItemsMore    (int)    the items past the fifty listed
      $optionalSteps      (array)  step => label, later
--}}

<div class="tssg-wizard-panel" data-setup-income>

    <h2 class="tssg-wizard-step-title">Income</h2>

    @if(!$chartReady)

        <p class="tssg-wizard-step-lead">Where a sale is counted is an account on the chart.</p>

        <div class="tssg-wizard-card">
            <p class="tssg-setup-waits">Create the chart of accounts first.</p>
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

        <p class="tssg-wizard-step-lead">Every sale counts as Sales unless you say otherwise. Most businesses leave this alone.</p>

        @if(!$isLive)
            @include('admin.modules.setup.partials.setup-optional', ['later' => $optionalSteps['income']['later']])
        @endif

        <div class="tssg-wizard-card">
            <table class="form-table" role="presentation">
                <tbody>
                    <x-tssg.setting-select
                        name="settings[af_default_income_account_id]"
                        label="Default income account"
                        :options="$incomeOptions"
                        :value="$incomeDefault"
                        autosaveKey="af_default_income_account_id"
                        :searchable="true"
                        data-account-type="income"
                        data-add-new="{{ $incomeAddNew }}"
                        description="Where a sale is counted when its item names no account of its own."
                    />
                </tbody>
            </table>
        </div>

        @if($incomeItems !== [])
            <div class="tssg-wizard-card">
                <div class="tssg-wizard-disclosure">
                    <button type="button"
                            class="tssg-wizard-disclosure-toggle"
                            data-wizard-disclosure
                            aria-expanded="false">
                        Give items an income account of their own ({{ $incomeItemsTotal }})
                    </button>

                    <div class="tssg-wizard-disclosure-body">
                        <p class="description">A line picked from an item counts under the account chosen for it. An item left alone counts under the default. Each choice saves as it is made.</p>

                        @includeIf('admin.modules.setup.partials.books-assist', ['kind' => 'income'])

                        <ul class="tssg-setup-items">
                            @foreach($incomeItems as $item)
                                <li class="tssg-setup-items__row">
                                    <label for="tssg-setup-item-{{ $item['id'] }}">{{ $item['name'] }}</label>
                                    <select id="tssg-setup-item-{{ $item['id'] }}"
                                            data-setup-item-account
                                            data-item-id="{{ $item['id'] }}">
                                        <option value="">{{ $incomeDefaultLabel }}</option>
                                        @foreach($incomeItemOptions as $accountId => $label)
                                            <option value="{{ $accountId }}" {{ (string) $accountId === $item['value'] ? 'selected' : '' }}>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </li>
                            @endforeach
                        </ul>

                        @if($incomeItemsMore > 0)
                            <p class="description">The first fifty items are listed. The other {{ $incomeItemsMore }} are set on each item's page in the Library.</p>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            @if(!$isLive)
                <button type="button" class="tssg-btn-inline tssg-wizard-skip-step" data-wizard-skip>Skip</button>
            @endif
            <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-next>Next</button>
        </footer>

    @endif

</div>
