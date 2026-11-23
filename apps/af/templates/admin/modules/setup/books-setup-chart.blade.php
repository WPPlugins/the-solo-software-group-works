<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/books-setup-chart.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 3, Chart: the one screen that makes a chart of accounts, in
    one press. Before the chart exists the step says what the
    starting chart holds, in a line a type, and Create chart makes
    it (tssg_af_setup_chart). Changing it is behind one disclosure,
    closed: the starting chart's accounts, each with a tick and its
    name in a field and, on the Schedule C chart, its line beside
    it, and under them the accounts Books posts to on its own, read
    only. The chart is made once: the step says so, and that the
    filing answer stays from then.

    Once the chart exists the step says that Books has what it
    needs, and lists what is left as optional, each with where it is
    done later. The chart as made is behind a disclosure
    (partials.setup-chart-rows) with one Add an account, the
    ledger's quick-add modal, in core's button row with its line
    under it.

    With the Welcome step's switch on, the made chart is followed by
    the move's Chart of accounts card (x-tssg.move-card, standalone),
    so the accounts QuickBooks had are set against it before the
    steps that name accounts. The card is drawn whichever way the
    switch stands and shown by the root's is-from-quickbooks, since
    the switch is changed without a reload. An account the card adds
    is in the chart above from the next time the page is drawn.

    Variables:
      $isLive        (bool)
      $chartReady    (bool)   the chart exists
      $chartLabel    (string) the starting chart as the screens name it
      $chartCount    (int)    the accounts on the chart as made
      $presetLines   (list)   what the starting chart holds, a sentence a type
      $presetGroups  (list)   label, accounts: name, line, child
      $systemRows    (list)   name, note: the accounts Books posts to
      $chartGroups   (list)   the chart as made, for partials.setup-chart-rows
      $optionalSteps (array)  step => label, later: the steps left, and where each is done later
      $accountingUrl (string) the Accounting page, where the chart is kept after Finish
--}}

<div class="tssg-wizard-panel" data-setup-chart>

    <h2 class="tssg-wizard-step-title">Chart of accounts</h2>

    @if($chartReady)

        <p class="tssg-wizard-step-lead">
            @if($isLive)
                The chart holds {{ $chartCount }} accounts. They are added, renamed and archived on the
                <a class="tssg-link" href="{!! esc_url($accountingUrl) !!}">Accounting page</a>.
            @else
                The chart is made: {{ $chartCount }} accounts. That is everything Books needs to start.
            @endif
        </p>

        @if(!$isLive)
            <div class="tssg-wizard-card">
                <h3 class="tssg-wizard-card-title">What is left is optional</h3>
                <p class="tssg-setup-waits">Do any of it here, or skip it and do it later in its own place. Finish now, and Books is ready to use.</p>
                <ul class="tssg-setup-later">
                    @foreach($optionalSteps as $step => $row)
                        <li class="tssg-setup-later__row">
                            <button type="button" class="tssg-link" data-setup-go="{{ $step }}">{{ $row['label'] }}</button>
                            <span class="tssg-setup-later__where">Later {{ $row['later'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="tssg-wizard-card">
            <div class="tssg-wizard-disclosure" data-setup-chart-list>
                <button type="button"
                        class="tssg-wizard-disclosure-toggle"
                        data-wizard-disclosure
                        aria-expanded="false">
                    See the chart
                </button>

                <div class="tssg-wizard-disclosure-body">
                    @include('admin.modules.setup.partials.setup-chart-rows')

                    @if(!$isLive)
                        <div class="tssg-btn-row">
                            <button type="button"
                                    class="tssg-btn tssg-btn-secondary tssg-ledger-add-account"
                                    data-new-url=""
                                    data-reload="1">
                                Add an account
                            </button>
                        </div>
                        <p class="tssg-btn-row-hint">Or leave it: accounts are added, renamed and archived at any time under Accounting.</p>
                    @endif
                </div>
            </div>
        </div>

        @if(!$isLive)
            <div class="tssg-setup-from-quickbooks">
                <h3 class="tssg-wizard-card-title">Your QuickBooks accounts</h3>
                <p class="description">
                    Optional. Export the account list from QuickBooks and set each account against this chart: one Books has, a new account, or nothing.
                    Opening balances, and the income account of each item, are then read through it. Later it is on the Move from QuickBooks page.
                </p>
                <x-tssg.move-card list="accounts" :standalone="true" />
            </div>
        @endif

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            @if(!$isLive)
                <button type="button" class="tssg-btn-inline tssg-wizard-skip-step" data-setup-go="done">Finish now</button>
            @endif
            <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-next>Next</button>
        </footer>

    @else

        <p class="tssg-wizard-step-lead">
            Books keeps its figures in a list of accounts. It starts yours with a {{ $chartLabel }} chart, so there is nothing to build: one press makes it.
        </p>

        <div class="tssg-wizard-card">
            <h3 class="tssg-wizard-card-title">Your starting chart</h3>
            <ul class="tssg-setup-points">
                @foreach($presetLines as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
            <p class="description">It does not have to be right today. Accounts are added, renamed and archived at any time under Accounting.</p>

            <div class="tssg-wizard-disclosure">
                <button type="button"
                        class="tssg-wizard-disclosure-toggle"
                        data-wizard-disclosure
                        aria-expanded="false">
                    Change the accounts it starts with
                </button>

                <div class="tssg-wizard-disclosure-body">
                    <p class="description">Untick an account the business will never use, or rename one to the words you use.</p>

                    @foreach($presetGroups as $group)
                        <h4 class="tssg-setup-chart__type">{{ $group['label'] }}</h4>
                        <ul class="tssg-setup-preset">
                            @foreach($group['accounts'] as $account)
                                <li class="tssg-setup-preset__row {{ $account['child'] ? 'is-child' : '' }}"
                                    data-setup-preset="{{ $account['name'] }}">
                                    <input type="checkbox"
                                           class="tssg-setup-preset__tick"
                                           id="tssg-setup-preset-{{ $loop->parent->index }}-{{ $loop->index }}"
                                           data-setup-preset-keep
                                           aria-label="Keep {{ $account['name'] }}"
                                           checked>
                                    <input type="text"
                                           class="tssg-setup-preset__name"
                                           value="{{ $account['name'] }}"
                                           maxlength="255"
                                           data-setup-preset-name
                                           aria-label="Name for {{ $account['name'] }}">
                                    @if($account['line'] !== '')
                                        <span class="tssg-setup-preset__line">{{ $account['line'] }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endforeach

                    <h4 class="tssg-setup-chart__type">Books' own accounts</h4>
                    <p class="description">Every chart has these. Books finds each by what it is for, so its name can be changed later and it is never archived.</p>
                    <ul class="tssg-setup-chart__list">
                        @foreach($systemRows as $row)
                            <li class="tssg-setup-chart__row">
                                <span class="tssg-setup-chart__name">{{ $row['name'] }}</span>
                                <span class="tssg-setup-chart__note">{{ $row['note'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>

        <p class="description tssg-setup-once">
            The chart is made once. How the business files cannot be changed after it, so go back if that answer is not right.
        </p>

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            <button type="button" class="tssg-btn tssg-btn-primary" data-setup-save="chart">Create chart</button>
        </footer>

    @endif

</div>
