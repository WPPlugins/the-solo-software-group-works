<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/books-setup-opening.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 6, Balances: what was in each account on the day before the
    books start. The bank and card accounts named on the Accounts
    step are asked first, a plain question each; More balances opens
    the rest of the balance sheet, with the Periods tab's hint, and
    with it the checks and deposits that had not cleared under each
    bank and card row, where the build carries Banking. Accounts
    Receivable, Accounts Payable and Customer Credits are not asked:
    they arrive as invoices, bills and credit notes.

    With the Welcome step's switch on, the step opens with the
    move's Opening balances card (x-tssg.move-card, standalone): a
    trial balance from QuickBooks fills the rows below through the
    chart's mappings, and the page is drawn again with what it kept.
    The card is drawn whichever way the switch stands and shown by
    the root's is-from-quickbooks.

    The rows are x-tssg.opening-grid, the Periods tab's. Nothing here
    posts: Next keeps what was typed (tssg_af_setup_opening) and
    Finish posts it once. I'm just starting out clears what was kept
    and moves on; it stands in core's button row, centered, with its
    line under it. What is not asked, and where each comes from, is
    said under More balances, where a person would look for it. After
    Finish the step leads to the Periods tab, where opening balances
    are revised.

    Variables:
      $isLive           (bool)
      $chartReady       (bool)
      $startSet         (bool)   a Books start date is chosen
      $openingDay       (string) the day before it, as a person reads it
      $openingRows      (list)   OpeningGrid::rowsFor() the accounts asked
      $openingHasPaying (bool)   a bank or card account exists
      $openingHasMore   (bool)   a figure is kept outside the paying accounts, so More balances opens
      $openingStanding  (?array) reference, url: the opening entry that stands, in review
      $periodsUrl       (string) the Periods tab
      $optionalSteps    (array)  step => label, later
--}}

<div class="tssg-wizard-panel" data-setup-opening data-opening-root>

    <h2 class="tssg-wizard-step-title">Opening balances</h2>

    @if($isLive)

        <p class="tssg-wizard-step-lead">Opening balances are revised on the Periods tab, where posting them again replaces the entry that stands.</p>

        <div class="tssg-wizard-card">
            <p class="tssg-setup-waits">
                @if($openingStanding)
                    Posted as <a class="tssg-link" href="{!! esc_url($openingStanding['url']) !!}">{{ $openingStanding['reference'] }}</a>, dated {{ $openingDay }}.
                @else
                    None were posted when Books was set up.
                @endif
            </p>
            <p><a class="tssg-link tssg-link-go" href="{!! esc_url($periodsUrl) !!}">Open the Periods tab</a></p>
        </div>

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-next>Next</button>
        </footer>

    @elseif(!$chartReady || !$startSet)

        <p class="tssg-wizard-step-lead">A balance is what an account held on the day before the books start.</p>

        <div class="tssg-wizard-card">
            @if(!$startSet)
                <p class="tssg-setup-waits">Choose when the books start first.</p>
                <div class="tssg-btn-row">
                    <button type="button" class="tssg-btn tssg-btn-secondary" data-setup-go="business">Open the Business step</button>
                </div>
            @else
                <p class="tssg-setup-waits">Create the chart of accounts first.</p>
                <div class="tssg-btn-row">
                    <button type="button" class="tssg-btn tssg-btn-secondary" data-setup-go="chart">Open the Chart step</button>
                </div>
            @endif
        </div>

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-skip>Skip</button>
        </footer>

    @else

        <p class="tssg-wizard-step-lead">
            What the business had and owed on {{ $openingDay }}, the day before the books start. Leave a row empty if you do not know it yet.
        </p>

        @include('admin.modules.setup.partials.setup-optional', ['later' => $optionalSteps['opening']['later']])

        <div class="tssg-setup-from-quickbooks">
            <h3 class="tssg-wizard-card-title">From a QuickBooks trial balance</h3>
            <p class="description">
                Export the trial balance as of {{ $openingDay }} and Books fills the balances below from it, through the accounts you set on the Chart step.
                Unpaid invoices and bills are not typed here: they come in on the Move from QuickBooks page once Books is set up.
            </p>
            <x-tssg.move-card list="balances" :standalone="true" />
        </div>

        <div class="tssg-wizard-card">
            @if($openingHasPaying)
                <x-tssg.opening-grid
                    :rows="$openingRows"
                    show="paying"
                    :asks="true"
                    :day="$openingDay"
                    id="tssg-setup-opening-paying" />
            @else
                <p class="tssg-setup-waits">No bank or card account is named yet. Name them on the Accounts step, or type what you know under More balances.</p>
            @endif

            <p class="tssg-setup-equity">
                Books records the difference as Opening balance equity:
                <strong data-opening-equity>0.00</strong>
            </p>

            <div class="tssg-btn-row">
                <button type="button" class="tssg-btn tssg-btn-secondary" data-setup-save="opening-none">I'm just starting out</button>
            </div>
            <p class="tssg-btn-row-hint">A new business has no balances to enter. This clears the step and moves on.</p>
        </div>

        <div class="tssg-wizard-card">
            <div class="tssg-wizard-disclosure {{ $openingHasMore ? 'is-open' : '' }}" data-setup-more>
                <button type="button"
                        class="tssg-wizard-disclosure-toggle"
                        data-wizard-disclosure
                        aria-expanded="{{ $openingHasMore ? 'true' : 'false' }}">
                    More balances
                </button>

                <div class="tssg-wizard-disclosure-body">
                    <p class="description">
                        The rest of the balance sheet as it stood that day. Enter each balance as the account normally carries it: money in an asset, money owed on a liability. A negative number is the unusual side, such as an overdrawn bank account.
                    </p>
                    <x-tssg.opening-grid
                        :rows="$openingRows"
                        show="rest"
                        id="tssg-setup-opening-rest" />

                    <h4 class="tssg-setup-chart__type">Not in this list</h4>
                    <ul class="tssg-setup-points">
                        <li>Unpaid invoices come from the Invoices page on their own.</li>
                        <li>A credit a client still holds comes from its credit note.</li>
                        <li>A bill still owed is added on Expenses, Bills, with its real date.</li>
                    </ul>
                </div>
            </div>
        </div>

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            <button type="button" class="tssg-btn-inline tssg-wizard-skip-step" data-wizard-skip>Skip</button>
            <button type="button" class="tssg-btn-inline tssg-wizard-skip-step" data-setup-go="done">Finish now</button>
            <button type="button" class="tssg-btn tssg-btn-primary" data-setup-save="opening">Next</button>
        </footer>

    @endif

</div>
