<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/accounting-tab-periods.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Periods tab, the ordered workflow of ledger.md 4 with one
    primary action per section: the fiscal year and the Books start
    date as the settings hold them; the month just ended with its
    checklist and Lock October (modules/month-end.md 4, its own
    partial); the lock date with Move (a Works
    Admin, a modal with the new date and a reason); the months of the
    fiscal year shown with their state and totals; Close the year (a
    Works Manager) and Reopen (a Works Admin); the opening balances
    grid the setup wizard first fills (x-tssg.opening-grid, which
    both pages draw), revisited here and posting a replacement entry
    by reversal; an archived account the standing entry names shows
    read-only after the live ones and keeps its figure. Every action
    posts to PeriodHandler, from ledger.js and for the grid from
    opening-grid.js, and reloads the tab.

    Variables from AccountingController::periodsData():
      $fiscalYearStartLabel, $booksStartLabel, $booksStartSet,
      $settingsUrl, $lockDate, $lockDateLabel, $lockDateMin,
      $lockDateMax, $closedYears,
      $firstOpenDayLabel,
      $fiscalYear, $fiscalYears, $yearFromLabel, $yearToLabel,
      $yearEnd, $months, $closing, $yearLocked, $netLabel,
      $netIsProfit, $netIsZero, $canMoveLock, $canClose, $yearEnded,
      $canReopen,
      $canPostOpening, $openingRows, $openingHasArchived,
      $openingStanding, $monthEnd, $canLockMonth
--}}

<div class="tssg-ledger tssg-ledger-periods">

    <div class="tssg-ledger-bar">
        <x-tssg.show-select
            page="tssg-accounting"
            :params="['tab' => 'periods']"
            name="fy"
            label="Fiscal year"
            :options="$fiscalYears"
            :selected="$fiscalYear"
            id="tssg-ledger-fy" />
    </div>

    <hr class="wp-header-end">

    {{-- 1. The year as the settings hold it --}}
    <div class="section tssg-ledger-step">
        <div class="section-header">
            <h3 class="section-title">Fiscal year</h3>
            <p class="section-hint">Fiscal year {{ $fiscalYear }} runs from {{ $yearFromLabel }} to {{ $yearToLabel }}.</p>
        </div>
        <div class="tssg-info-grid">
            <div class="tssg-info-item">
                <span class="tssg-info-label">Fiscal year starts</span>
                <span class="tssg-info-value">{{ $fiscalYearStartLabel }}</span>
            </div>
            <div class="tssg-info-item">
                <span class="tssg-info-label">Books start date</span>
                <span class="tssg-info-value">{{ $booksStartLabel }}</span>
            </div>
        </div>
        <p class="field-hint">The first month is set on the <a href="{!! esc_url($settingsUrl) !!}" class="tssg-activity-link">Accounting settings tab</a>. The Books start date was set when Books was set up and cannot be changed.</p>
    </div>

    {{-- 2. The month just ended, ending in its lock (modules/month-end.md 4) --}}
    @include('admin.modules.ledger.partials.month-end-checklist')

    {{-- 3. The lock date --}}
    <div class="section tssg-ledger-step" id="tssg-ledger-lock">
        <div class="section-header">
            <h3 class="section-title">Lock date</h3>
            <p class="section-hint">Nothing posts on or before it. A manual entry dated there is refused; an automatic entry moves to the first open day and keeps its original date. A Works Admin can move it or remove it.</p>
        </div>
        <div class="tssg-info-grid">
            <div class="tssg-info-item">
                <span class="tssg-info-label">Locked through</span>
                <span class="tssg-info-value">{{ $lockDateLabel }}</span>
            </div>
            <div class="tssg-info-item">
                <span class="tssg-info-label">First open day</span>
                <span class="tssg-info-value">{{ $firstOpenDayLabel }}</span>
            </div>
        </div>
        @if($canMoveLock)
            <div class="tssg-ledger-group-foot">
                <div class="tssg-btn-row">
                    <button type="button" class="tssg-btn tssg-btn-secondary tssg-ledger-lock-btn">
                        <span class="dashicons dashicons-lock"></span>
                        Move the lock date
                    </button>
                </div>
            </div>
        @else
            <p class="field-hint">Moving the lock date is a Works Admin's action.</p>
        @endif
    </div>

    {{-- 4. The months --}}
    <div class="section tssg-ledger-step">
        <div class="section-header">
            <h3 class="section-title">Months of {{ $fiscalYear }}</h3>
            <p class="section-hint">Open months take entries; locked months sit on or before the lock date; closed months belong to a closed year.</p>
        </div>
        <div class="tssg-list-table-wrapper tssg-ledger-table-wrapper">
            <table class="tssg-list-table tssg-list-table--cards tssg-ledger-table tssg-ledger-months">
                <thead>
                    <tr>
                        <th class="manage-column column-primary">Month</th>
                        <th class="manage-column">State</th>
                        <th class="manage-column text-right">Entries</th>
                        <th class="manage-column text-right">Posted</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($months as $month)
                        <tr class="iedit level-0 is-{{ $month['state'] }}">
                            <td class="column-month column-primary" data-label="Month">{{ $month['label'] }}</td>
                            <td class="column-state tssg-card-aside" data-label="State">
                                <span class="tssg-badge tssg-badge-period-{{ $month['state'] }}">{{ ucfirst($month['state']) }}</span>
                            </td>
                            <td class="column-entries tssg-card-start text-right" data-label="Entries">{{ $month['entries'] }}</td>
                            <td class="column-posted tssg-card-end text-right" data-label="Posted">{{ $month['debits'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- 5. The year-end close --}}
    <div class="section tssg-ledger-step" id="tssg-ledger-close">
        <div class="section-header">
            <h3 class="section-title">Year-end close</h3>
            <p class="section-hint">Closing moves the year's income, cost of sales and expenses to Retained Earnings in one entry dated the year's last day, and moves the lock date there when it is earlier. Reopening reverses that entry on the same day, once the lock date is moved before it.</p>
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
        <div class="tssg-ledger-group-foot">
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
                <p class="tssg-btn-row-hint">The year's last day is on or before the lock date. To reopen the year, a Works Admin moves the lock date before {{ $yearToLabel }} first; the reversal is dated that day.</p>
            @elseif($closing && !$canReopen)
                <p class="tssg-btn-row-hint">Reopening is a Works Admin's action.</p>
            @elseif(!$closing && !$yearEnded)
                <p class="tssg-btn-row-hint">The year ends on {{ $yearToLabel }}. It can be closed from the day after.</p>
            @elseif(!$closing && $yearLocked)
                <p class="tssg-btn-row-hint">The year's last day is on or before the lock date; move the lock date to close it.</p>
            @elseif(!$closing && $netIsZero)
                <p class="tssg-btn-row-hint">The year's profit and loss accounts net to zero; there is nothing to move.</p>
            @endif
        </div>
    </div>

    {{-- 6. Opening balances --}}
    <div class="section tssg-ledger-step" id="tssg-ledger-opening" data-opening-root>
        <div class="section-header">
            <h3 class="section-title">Opening balances</h3>
            <p class="section-hint">The balance sheet as it stood the day before the Books start date. Enter each balance as the account normally carries it: money in an asset, money owed on a liability. A negative number is the unusual side, such as an overdrawn bank account. Opening Balance Equity takes the other side; posting again replaces the standing entry by reversal.</p>
        </div>

        @if($openingStanding)
            <p class="field-hint">Standing: <a href="{!! esc_url($openingStanding['url']) !!}" class="tssg-activity-link">{{ $openingStanding['reference'] }}</a>, dated {{ $openingStanding['date'] }}.</p>
        @endif

        @if(!$booksStartSet)
            <p class="tssg-sidebar-empty-state">Finish Books setup first.</p>
        @else
            <x-tssg.opening-grid
                :rows="$openingRows"
                :read-only="!$canPostOpening"
                :total="true"
                id="tssg-ledger-opening-grid" />

            @if($openingHasArchived)
                <p class="field-hint">Archived accounts keep their opening balance. Restore one to change it.</p>
            @endif

            @if($canPostOpening)
                <div class="tssg-ledger-group-foot">
                    <div class="tssg-btn-row">
                        <button type="button" class="tssg-btn tssg-btn-primary tssg-ledger-opening-btn">
                            <span class="dashicons dashicons-yes-alt"></span>
                            Post opening balances
                        </button>
                    </div>
                    <p class="tssg-btn-row-hint tssg-ledger-opening-feedback" aria-live="polite"></p>
                </div>
            @else
                <p class="field-hint">Posting opening balances is a Works Manager's action.</p>
            @endif
        @endif
    </div>

    @if($canMoveLock)
        @include('admin.modules.ledger.partials.lock-date-modal')
    @endif
    @if($canLockMonth && $monthEnd['state'] === 'open')
        @include('admin.modules.ledger.partials.month-lock-modal')
    @endif
    @if($canClose)
        @include('admin.modules.ledger.partials.year-close-modal')
    @endif

</div>
