<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/proposal/partials/proposal-rate-table.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Service plan rate table. Replaces the terminal Total block: a
    mixed-basis plan has no single headline figure, so each line
    states its own rate and basis and the closing rows are muted,
    explicitly labelled estimates rather than a Total.

    Variables (ProposalService::servicePlanViewData()):
      $planRateRows              array of title, description,
                                 rateDisplay, estDisplay, periodDisplay
      $planPeriodTotalFormatted  string, empty without a stream
      $planTermTotalFormatted    string, empty when not computable
      $planTermLabel             string, e.g. "7 mo"
      $planPeriodShort           string, e.g. "mo"
--}}

<table class="proposal-rate-table">
    <tbody>
        @foreach($planRateRows as $row)
            <tr>
                <td class="proposal-rate-item">
                    <div class="proposal-item-title">{{ $row['title'] }}</div>
                    @if($row['description'] !== '')
                        <div class="proposal-item-desc">{{ $row['description'] }}</div>
                    @endif
                </td>
                <td class="proposal-rate-rate">{{ $row['rateDisplay'] }}</td>
                <td class="proposal-rate-est">{{ $row['estDisplay'] }}</td>
                <td class="proposal-rate-period">{{ $row['periodDisplay'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="proposal-rate-estimates">
    @if($planPeriodTotalFormatted !== '')
        <div class="proposal-rate-estimate-row">
            <span>Estimated per {{ $planPeriodShort }}</span>
            <span>{{ $planPeriodTotalFormatted }}</span>
        </div>
    @endif

    @if($planTermTotalFormatted !== '')
        <div class="proposal-rate-estimate-row">
            <span>Estimated term{{ $planTermLabel !== '' ? ' (' . $planTermLabel . ')' : '' }}</span>
            <span>{{ $planTermTotalFormatted }}</span>
        </div>
    @endif
</div>
