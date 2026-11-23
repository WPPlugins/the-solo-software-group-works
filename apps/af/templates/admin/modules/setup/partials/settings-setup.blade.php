<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/partials/settings-setup.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Books setup section of the Accounting settings tab
    (modules/setup.md 4). Before Finish it is all the tab shows: one
    note that says the settings open once Books is set up, with the
    way into the wizard. After it: when Books was set up and by whom,
    the Books start date and the currency as fixed lines, since
    neither can change from then (modules/setup.md 5, Fixed after
    Finish), Review setup, the wizard opened as a review, and Move
    from QuickBooks, core's page, where the site has a card for it.
    Every line is a row of one settings table, so the section stacks
    on a phone as every settings section does.

    Variables from AfSettings::tabData('af_accounting'):
      $booksLive   (bool)
      $booksSetup  (array) wizardUrl, started; after Finish also
                   finished (?array on, by), startLabel, currency,
                   moveUrl ('' where no card reads a QuickBooks file)
--}}

@if(!$booksLive)

    <div class="tssg-notice tssg-notice-info">
        <div class="tssg-notice-title">
            <strong>Books isn't set up yet</strong>
        </div>
        <p class="tssg-notice-body">The accounting settings open once Books is set up. Two answers start your books, and nothing posts until you finish.</p>
        <p class="tssg-notice-actions">
            <a class="tssg-btn tssg-btn-primary" href="{!! esc_url($booksSetup['wizardUrl']) !!}">{{ $booksSetup['started'] ? 'Continue setup' : 'Set up Books' }}</a>
        </p>
    </div>

@else

    <x-tssg.section
        title="Books setup"
        hint="What was decided when Books was set up. The start date and the currency are fixed; every other answer is changed on this tab or on its own page.">
        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row">Set up</th>
                    <td>
                        @if($booksSetup['finished'])
                            <strong>{{ $booksSetup['finished']['on'] }}</strong> by {{ $booksSetup['finished']['by'] }}
                        @else
                            Before the setup wizard existed.
                        @endif
                    </td>
                </tr>
                <tr>
                    <th scope="row">Books start date</th>
                    <td>
                        <strong>{{ $booksSetup['startLabel'] }}</strong>
                        <p class="description">The day the books begin. It cannot be changed.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Currency</th>
                    <td>
                        <strong>{{ $booksSetup['currency'] }}</strong>
                        <p class="description">Books is kept in this currency. It was fixed when Books was set up.</p>
                    </td>
                </tr>
                {{-- The two ways on are rows of the table too: a link
                     with the line that says what it opens under it.
                     Beside its link the line ran on from the link's
                     arrow, and on a phone it broke around it. --}}
                <tr>
                    <th scope="row">Setup wizard</th>
                    <td>
                        <a class="tssg-link tssg-link-go" href="{!! esc_url($booksSetup['wizardUrl']) !!}">Review setup</a>
                        <p class="description">Every answer the wizard holds, a step each.</p>
                    </td>
                </tr>
                @if($booksSetup['moveUrl'] !== '')
                    <tr>
                        <th scope="row">QuickBooks</th>
                        <td>
                            <a class="tssg-link tssg-link-go" href="{!! esc_url($booksSetup['moveUrl']) !!}">Move from QuickBooks</a>
                            <p class="description">The chart, vendors, unpaid bills and opening balances, each from a file QuickBooks exports.</p>
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>
    </x-tssg.section>

@endif
