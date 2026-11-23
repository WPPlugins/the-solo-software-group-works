<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/tax-period-figures.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    A period's figures on its page (modules/taxes.md 4): total sales,
    each part's taxable sales and tax, collected, adjustments, carried
    forward and the net due; then, once the period is paid, the amount,
    the difference and the account it was counted as, where it was
    paid from, the date, the method, the reference and the entry. The
    filing modal draws the same list from the same figures (taxes.js).

    Variables: $figureRows list<array{label, value, kind}>, $payment
    null|array{rows, entryUrl, entryReference}
--}}

<dl class="tssg-tax-figures tssg-tax-figures-page">
    @foreach($figureRows as $row)
        <div class="tssg-tax-figure {{ $row['kind'] === 'part' ? 'is-part' : '' }} {{ $row['kind'] === 'total' ? 'is-total' : '' }}">
            <dt>{{ $row['label'] }}</dt>
            <dd>{{ $row['value'] }}</dd>
        </div>
    @endforeach
</dl>

@if($payment !== null)
    <p class="tssg-taxes-subhead">Payment</p>
    <dl class="tssg-tax-figures tssg-tax-figures-page">
        @foreach($payment['rows'] as $row)
            <div class="tssg-tax-figure">
                <dt>{{ $row['label'] }}</dt>
                <dd>{{ $row['value'] }}</dd>
            </div>
        @endforeach
        @if($payment['entryUrl'] !== '')
            <div class="tssg-tax-figure">
                <dt>Entry</dt>
                <dd><a class="tssg-link" href="{!! esc_url($payment['entryUrl']) !!}">{{ $payment['entryReference'] }}</a></dd>
            </div>
        @endif
    </dl>
@endif
