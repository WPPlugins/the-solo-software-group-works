<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/report-toolbar.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- The one GET form above a report (ReportToolbar). Every control is
     an argument in the address: report-params.js submits the form on
     a change, and the Show button submits it without script. A date
     field that is not in use is disabled, so it stays out of the
     address. --}}

@if($hasControls())
    <form method="get"
          action="{!! esc_url($action()) !!}"
          class="tssg-report-toolbar"
          data-report-toolbar>
        <input type="hidden" name="page" value="tssg-reports">
        <input type="hidden" name="report" value="{{ $reportKey }}">

        <div class="tssg-report-toolbar__row">

            @if($periodOptions !== [])
                <x-tssg.show-select
                    :form="false"
                    page="tssg-reports"
                    id="tssg-report-period"
                    :name="$periodName"
                    :label="$periodLabel"
                    :options="$periodOptions"
                    :selected="$periodSelected" />
            @endif

            {{-- Custom's dates. Inline display, since the filter
                 classes set one and would beat the hidden attribute. --}}
            @if($isRange())
                <div class="filter-dropdown tssg-report-date" data-report-custom @if(!$isCustom) style="display:none" @endif>
                    <label for="tssg-report-from" class="filter-label">From</label>
                    <input type="date" id="tssg-report-from" name="from" value="{{ $from }}"
                           class="filter-select tssg-report-date__input" @if(!$isCustom) disabled @endif>
                </div>
                <div class="filter-dropdown tssg-report-date" data-report-custom @if(!$isCustom) style="display:none" @endif>
                    <label for="tssg-report-to" class="filter-label">To</label>
                    <input type="date" id="tssg-report-to" name="to" value="{{ $to }}"
                           class="filter-select tssg-report-date__input" @if(!$isCustom) disabled @endif>
                </div>
            @elseif($isAsOf())
                <div class="filter-dropdown tssg-report-date" data-report-custom @if(!$isCustom) style="display:none" @endif>
                    <label for="tssg-report-as-of" class="filter-label">Date</label>
                    <input type="date" id="tssg-report-as-of" name="as_of" value="{{ $to }}"
                           class="filter-select tssg-report-date__input" @if(!$isCustom) disabled @endif>
                </div>
            @endif

            {{-- The basis: the segmented toggle's markup over a hidden
                 input, its sibling, which segmented-toggle.js writes. --}}
            @if($bases !== [])
                <div class="filter-dropdown tssg-report-basis">
                    <span class="filter-label" id="tssg-report-basis-label">Basis</span>
                    <div class="tssg-segmented-toggle"
                         role="radiogroup"
                         aria-labelledby="tssg-report-basis-label"
                         data-toggle-name="basis"
                         data-toggle-attr="report-arg">
                        @foreach($bases as $value => $text)
                            <button type="button"
                                    class="tssg-segmented-toggle__option {{ $isBasis($value) ? 'is-active' : '' }}"
                                    role="radio"
                                    aria-checked="{{ $isBasis($value) ? 'true' : 'false' }}"
                                    data-toggle-value="{{ $value }}">
                                {{ $text }}
                            </button>
                        @endforeach
                    </div>
                    <input type="hidden" name="basis" value="{{ $basis }}" data-report-arg="basis">
                    @foreach($basisHints as $value => $hint)
                        <span class="field-hint tssg-report-basis__hint"
                              data-toggle-hint="{{ $value }}"
                              @if(!$isBasis($value)) style="display:none" @endif>{{ $hint }}</span>
                    @endforeach
                </div>
            @endif

            @if($compareOptions !== [])
                <x-tssg.show-select
                    :form="false"
                    page="tssg-reports"
                    id="tssg-report-compare"
                    name="compare"
                    label="Compare with"
                    :options="$compareOptions"
                    :selected="$compare" />
            @endif

            <noscript>
                <button type="submit" class="tssg-btn tssg-btn-secondary">Show</button>
            </noscript>

        </div>

        @if($filters !== [])
            <x-tssg.filter-panel>
                @foreach($filters as $filter)
                    <x-tssg.filter-dropdown
                        :id="'tssg-report-filter-' . $filter['name']"
                        :name="$filter['name']"
                        :label="$filter['label']"
                        :options="$filter['options']"
                        :selected="$filter['selected']"
                        :placeholder="$filter['placeholder']" />
                @endforeach
            </x-tssg.filter-panel>
        @endif
    </form>
@endif
