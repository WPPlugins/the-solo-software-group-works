<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/books-setup-welcome.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 1, Welcome: nothing is asked. Three lines say what Books
    does with what the CRM already holds, one says how the books are
    kept and what starts them, one that everything after those two
    answers is optional, and one switch records whether the business
    comes from QuickBooks, which books-setup.js posts into the
    wizard's progress as it is touched. After Finish the panel says
    when Books was set up and by whom.

    Variables:
      $isLive      (bool)   Books is set up; the page is a review
      $finished    (?array) on, by: when Books was set up and by whom
      $quickbooks  (bool)   the switch as kept
      $hasBanking  (bool)   the Banking page opens on this site (SetupService::hasBanking())
--}}

<div class="tssg-wizard-panel">

    <h2 class="tssg-wizard-step-title">{{ $isLive ? 'Books is set up' : 'Welcome to Books' }}</h2>

    @if($isLive)
        <p class="tssg-wizard-step-lead">
            @if($finished)
                Books was set up on {{ $finished['on'] }} by {{ $finished['by'] }}.
            @else
                Books was set up before this wizard existed.
            @endif
            The start date and the currency are fixed. Every other answer is changed on its own step or page.
        </p>
    @else
        <p class="tssg-wizard-step-lead">
            Books keeps the accounts behind the work you already do in the CRM.
        </p>
    @endif

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">What Books does with what you already have</h3>
        <ul class="tssg-setup-points">
            <li>Every invoice the CRM sends and every payment it records posts to the books on its own, from the day the books start.</li>
            @if($hasBanking)
                <li>What you spend goes in here: expenses, bills and mileage, with bank statements imported and matched to them.</li>
            @else
                <li>What you spend goes in here: expenses, bills and mileage.</li>
            @endif
            <li>Sales tax, 1099s and the year-end figures come out of the same books, as reports an accountant can read.</li>
        </ul>
        <p class="description">
            The books are kept on accrual, and any report can be read on cash.
            @if(!$isLive)
                Two answers start them: how the business files its taxes, and the day the books begin. Nothing posts until you finish.
            @endif
        </p>
        @if(!$isLive)
            <p class="description">
                Everything after those two is optional. Do it here, or skip it and do it later in Books.
            </p>
        @endif
    </div>

    @if(!$isLive)
        <div class="tssg-wizard-card">
            <table class="form-table" role="presentation">
                <tbody>
                    <x-tssg.setting-toggle-switch
                        name="setup_quickbooks"
                        id="tssg-setup-quickbooks"
                        label="Coming from QuickBooks?"
                        :checked="$quickbooks"
                        data-setup-quickbooks
                        description="Turn this on if the books were kept in QuickBooks until now. The next step then says which start date fits."
                    />
                </tbody>
            </table>
        </div>
    @endif

    <footer class="tssg-wizard-footer">
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button"
                class="tssg-btn tssg-btn-primary"
                data-wizard-next>
            Next
        </button>
    </footer>

</div>
