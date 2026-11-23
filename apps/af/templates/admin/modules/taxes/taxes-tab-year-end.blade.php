<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/taxes-tab-year-end.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Year-end tab (modules/taxes.md 4), drawn whole: a fiscal year
    select (?fy=, the Periods tab's) over three sections. Checklist:
    what is still open before the year closes, each item counted by
    YearEnd\Checklist and linked to the screen that settles it, never
    a box a person ticks. Schedule C lines: the year's figures by the
    form's lines with last year's beside them, each line opening to
    its accounts, the accounts with a figure and no line under No
    Schedule C line, and on a chart with no tax line the year's totals
    by group in their place. Close the year: the year's net profit and
    its state, Close the year for a Works Manager and Reopen for a
    Works Admin, which are the Periods tab's modal and actions
    (partials.year-close-modal, ledger.js, PeriodHandler), so the two
    screens run one close; with items still open the modal names how
    many before it asks. The lines scroll sideways inside their card
    on a phone. Between the lines and the close a paid build draws the
    assistant's Review for Schedule C (partials.year-end-review,
    reached through @includeIf, so the free build draws nothing there).

    Variables from TaxesController::yearEndData(): $fiscalYear,
    $fiscalYears, $yearFromLabel, $yearToLabel, $checklist,
    $openItems, $scheduleC, $closing, $yearLocked, $lockDateLabel,
    $netLabel, $netIsProfit, $netIsZero, $canClose, $yearEnded,
    $canReopen, $periodsUrl
--}}

<div class="tssg-taxes tssg-taxes-year-end">

    <div class="tssg-taxes-bar">
        <x-tssg.show-select
            page="tssg-taxes"
            :params="['tab' => 'year-end']"
            name="fy"
            label="Fiscal year"
            :options="$fiscalYears"
            :selected="$fiscalYear"
            id="tssg-taxes-fy" />
        <span class="field-hint">{{ $yearFromLabel }} to {{ $yearToLabel }}</span>
    </div>

    <hr class="wp-header-end">

    {{-- 1. The checklist --}}
    <div class="section" id="tssg-year-end-checklist">
        <div class="section-header">
            <h3 class="section-title">Checklist</h3>
            <p class="section-hint">
                @if($checklist === [])
                    Finish Books setup first: the checklist reads the chart.
                @elseif($openItems === 0)
                    Nothing is open. Books counts each line; none is a box to tick.
                @else
                    {{ $openItems }} {{ $openItems === 1 ? 'item is' : 'items are' }} still open. Books counts each line; open one to settle it.
                @endif
            </p>
        </div>

        @if($checklist !== [])
            <ul class="tssg-checklist">
                @foreach($checklist as $item)
                    <li class="tssg-check {{ $item['done'] ? 'is-done' : 'is-open' }}">
                        <span class="tssg-badge {{ $item['done'] ? 'tssg-badge-check-done' : 'tssg-badge-check-open' }}">{{ $item['done'] ? 'Done' : 'To do' }}</span>
                        <span class="tssg-check-text">
                            @if($item['url'] !== '')
                                <a class="tssg-check-label" href="{!! esc_url($item['url']) !!}">{{ $item['label'] }}</a>
                            @else
                                <span class="tssg-check-label">{{ $item['label'] }}</span>
                            @endif
                            @if($item['detail'] !== '')
                                <span class="tssg-check-detail">{{ $item['detail'] }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    {{-- 2. Schedule C lines --}}
    <div class="section" id="tssg-schedule-c">
        <div class="section-header">
            <h3 class="section-title">Schedule C lines</h3>
            <p class="section-hint">Fiscal year {{ $fiscalYear }} on the lines of the form: as invoiced and billed, as paid, and last year as invoiced beside them.</p>
        </div>

        @if($scheduleC === null)
            <p class="tssg-sidebar-empty-state">Finish Books setup first.</p>
        @elseif($scheduleC['hasLines'])
            <div class="tssg-list-table-wrapper tssg-taxes-scroll">
                <div class="tssg-tax-c" role="table" aria-label="Schedule C lines">
                    <div class="tssg-tax-c-row tssg-tax-c-head" role="row">
                        <span role="columnheader">Line</span>
                        <span role="columnheader"></span>
                        <span role="columnheader" class="text-right">Accrual</span>
                        <span role="columnheader" class="text-right">Cash</span>
                        <span role="columnheader" class="text-right">{{ $scheduleC['lastYear'] }}</span>
                    </div>

                    @foreach($scheduleC['lines'] as $line)
                        <details class="tssg-tax-c-line">
                            <summary class="tssg-tax-c-row" role="row">
                                <span class="tssg-tax-c-no" role="cell">{{ $line['line'] }}</span>
                                <span class="tssg-tax-c-label" role="cell">{{ $line['label'] }}</span>
                                <span class="tssg-taxes-amount text-right" role="cell">{{ $line['amount'] }}</span>
                                <span class="tssg-taxes-amount text-right" role="cell">{{ $line['cash'] }}</span>
                                <span class="tssg-taxes-amount tssg-tax-c-last text-right" role="cell">{{ $line['last'] }}</span>
                            </summary>
                            <ul class="tssg-tax-c-accounts">
                                @foreach($line['accounts'] as $account)
                                    <li>
                                        @if($account['url'] !== '')
                                            <a class="tssg-link" href="{!! esc_url($account['url']) !!}">{{ $account['name'] }}</a>
                                        @else
                                            <span>{{ $account['name'] }}</span>
                                        @endif
                                        <span class="tssg-taxes-amount">{{ $account['amount'] }}</span>
                                        <span class="tssg-taxes-amount">{{ $account['cash'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endforeach

                    @if($scheduleC['unmapped'] !== [])
                        <details class="tssg-tax-c-line is-unmapped" open>
                            <summary class="tssg-tax-c-row" role="row">
                                <span class="tssg-tax-c-no" role="cell"></span>
                                <span class="tssg-tax-c-label" role="cell">No Schedule C line</span>
                                <span role="cell"></span>
                                <span role="cell"></span>
                                <span role="cell"></span>
                            </summary>
                            <ul class="tssg-tax-c-accounts">
                                @foreach($scheduleC['unmapped'] as $account)
                                    <li>
                                        @if($account['url'] !== '')
                                            <a class="tssg-link" href="{!! esc_url($account['url']) !!}">{{ $account['name'] }}</a>
                                        @else
                                            <span>{{ $account['name'] }}</span>
                                        @endif
                                        <span class="tssg-taxes-amount">{{ $account['amount'] }}</span>
                                        <span class="tssg-taxes-amount">{{ $account['cash'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif

                    <div class="tssg-tax-c-row tssg-tax-c-total" role="row">
                        <span role="cell"></span>
                        <span role="cell">Net profit or loss</span>
                        <span class="tssg-taxes-amount text-right" role="cell">{{ $scheduleC['netProfit'] }}</span>
                        <span class="tssg-taxes-amount text-right" role="cell">{{ $scheduleC['cashNet'] }}</span>
                        <span class="tssg-taxes-amount tssg-tax-c-last text-right" role="cell">{{ $scheduleC['lastNet'] }}</span>
                    </div>
                </div>
            </div>
            @if($scheduleC['unmapped'] !== [])
                <p class="field-hint tssg-taxes-note">Open an account under No Schedule C line and choose its tax line, so its figure lands on the form.</p>
            @endif
        @else
            <div class="tssg-list-table-wrapper tssg-taxes-scroll">
                <div class="tssg-tax-c" role="table" aria-label="The year by group">
                    <div class="tssg-tax-c-row tssg-tax-c-head" role="row">
                        <span role="columnheader"></span>
                        <span role="columnheader"></span>
                        <span role="columnheader" class="text-right">Accrual</span>
                        <span role="columnheader" class="text-right">Cash</span>
                        <span role="columnheader" class="text-right">{{ $scheduleC['lastYear'] }}</span>
                    </div>
                    @foreach($scheduleC['groups'] as $group)
                        <div class="tssg-tax-c-row" role="row">
                            <span role="cell"></span>
                            <span class="tssg-tax-c-label" role="cell">{{ $group['label'] }}</span>
                            <span class="tssg-taxes-amount text-right" role="cell">{{ $group['amount'] }}</span>
                            <span class="tssg-taxes-amount text-right" role="cell">{{ $group['cash'] }}</span>
                            <span class="tssg-taxes-amount tssg-tax-c-last text-right" role="cell">{{ $group['last'] }}</span>
                        </div>
                    @endforeach
                    <div class="tssg-tax-c-row tssg-tax-c-total" role="row">
                        <span role="cell"></span>
                        <span role="cell">Net profit or loss</span>
                        <span class="tssg-taxes-amount text-right" role="cell">{{ $scheduleC['netProfit'] }}</span>
                        <span class="tssg-taxes-amount text-right" role="cell">{{ $scheduleC['cashNet'] }}</span>
                        <span class="tssg-taxes-amount tssg-tax-c-last text-right" role="cell">{{ $scheduleC['lastNet'] }}</span>
                    </div>
                </div>
            </div>
            <p class="field-hint tssg-taxes-note">This chart carries no Schedule C lines, so the year reads by group.</p>
        @endif

        @if($scheduleC !== null && $scheduleC['reportUrl'] !== '')
            <p class="field-hint tssg-taxes-note">
                <a class="tssg-link" href="{!! esc_url($scheduleC['reportUrl']) !!}">Open the Schedule C Summary</a> to print it or download it.
            </p>
        @endif
    </div>

    {{-- The assistant's review of the lines, where the build carries it --}}
    @if($scheduleC !== null)
        @includeIf('admin.modules.taxes.partials.year-end-review')
    @endif

    {{-- 3. The close: the Periods tab's own --}}
    <div class="section" id="tssg-year-end-close">
        <div class="section-header">
            <h3 class="section-title">Close the year</h3>
            <p class="section-hint">Closing moves the year's income, cost of sales and expenses to Retained Earnings in one entry dated {{ $yearToLabel }}, and moves the lock date there when it is earlier.</p>
        </div>
        <div class="tssg-info-grid">
            <div class="tssg-info-item">
                <span class="tssg-info-label">{{ $closing ? 'Closed' : 'State' }}</span>
                <span class="tssg-info-value">
                    @if($closing)
                        <a href="{!! esc_url($closing['url']) !!}" class="tssg-activity-link">{{ $closing['reference'] }}</a> on {{ $closing['date'] }}
                    @else
                        Open
                    @endif
                </span>
            </div>
            <div class="tssg-info-item">
                <span class="tssg-info-label">{{ $netIsProfit ? 'Net profit' : 'Net loss' }}{{ $closing ? ', moved' : ' to move' }}</span>
                <span class="tssg-info-value">{{ $netLabel }}</span>
            </div>
        </div>
        <div class="tssg-btn-row">
            @if($canClose)
                <button type="button" class="tssg-btn tssg-btn-primary tssg-ledger-close-btn">
                    <span class="dashicons dashicons-yes-alt"></span>
                    Close the year
                </button>
            @elseif($canReopen)
                <button type="button"
                        class="tssg-btn tssg-btn-secondary tssg-ledger-reopen-btn"
                        data-fiscal-year="{{ $fiscalYear }}">
                    <span class="dashicons dashicons-undo"></span>
                    Reopen the year
                </button>
            @endif
        </div>
        @if($closing && $yearLocked)
            <p class="tssg-btn-row-hint">The year's last day is on or before the lock date. To reopen the year, a Works Admin moves the lock date before {{ $yearToLabel }} first, on the <a class="tssg-link" href="{!! esc_url($periodsUrl) !!}">Periods tab</a>.</p>
        @elseif($closing && !$canReopen)
            <p class="tssg-btn-row-hint">Reopening is a Works Admin's action.</p>
        @elseif(!$closing && !$yearEnded)
            <p class="tssg-btn-row-hint">The year ends on {{ $yearToLabel }}. It can be closed from the day after.</p>
        @elseif(!$closing && $yearLocked)
            <p class="tssg-btn-row-hint">The year's last day is on or before the lock date. Move the lock date on the <a class="tssg-link" href="{!! esc_url($periodsUrl) !!}">Periods tab</a> to close it.</p>
        @elseif(!$closing && $netIsZero)
            <p class="tssg-btn-row-hint">The year's profit and loss accounts net to zero; there is nothing to move.</p>
        @elseif($canClose && $openItems > 0)
            <p class="tssg-btn-row-hint">{{ $openItems }} checklist {{ $openItems === 1 ? 'item is' : 'items are' }} still open. You can close anyway; the modal asks first.</p>
        @endif
    </div>

    @if($canClose)
        @include('admin.modules.ledger.partials.year-close-modal')
    @endif

</div>
