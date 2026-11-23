<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/tax-rate-parts.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    A list of a rate's parts on its page (modules/taxes.md 4): the
    parts in force, the ones starting later or the ended ones, each
    with its name and percentage, the agency it is paid to and the
    days it runs. A part that can still move carries its buttons:
    Change percentage and End, Edit (every field while no posted
    invoice uses it, its name alone after that) and, while unused,
    Remove. taxes.js reads each row's data attributes to open the
    modal on it.

    Variables: $parts list<array> (TaxRateEditController::partRow()),
    $empty the sentence for none
--}}

@if($parts === [])
    @if($empty !== '')
        <p class="tssg-sidebar-empty-state">{{ $empty }}</p>
    @endif
@else
    <ul class="tssg-tax-parts">
        @foreach($parts as $part)
            <li class="tssg-tax-part"
                data-part-id="{{ $part['id'] }}"
                data-label="{{ $part['label'] }}"
                data-name="{{ $part['name'] }}"
                data-percent="{{ $part['percent'] }}"
                data-agency-id="{{ $part['agencyId'] }}"
                data-from="{{ $part['from'] }}"
                data-used="{{ $part['used'] ? '1' : '0' }}">
                <div class="tssg-tax-part-main">
                    <span class="tssg-tax-part-label">{{ $part['label'] }}</span>
                    <span class="tssg-tax-part-meta">
                        Paid to
                        @if($part['agencyUrl'] !== '')
                            <a class="tssg-link" href="{!! esc_url($part['agencyUrl']) !!}">{{ $part['agency'] }}</a>
                        @else
                            {{ $part['agency'] }}
                        @endif
                        &middot; From {{ $part['fromLabel'] }}@if($part['toLabel'] !== '') to {{ $part['toLabel'] }}@endif
                    </span>
                </div>
                @if($part['canChange'] || $part['canEnd'] || $part['canEdit'] || $part['canRemove'])
                    <div class="tssg-tax-part-actions">
                        @if($part['canChange'])
                            <button type="button" class="tssg-btn tssg-btn-secondary tssg-tax-part-change-btn">Change percentage</button>
                        @endif
                        @if($part['canEnd'])
                            <button type="button" class="tssg-btn tssg-btn-secondary tssg-tax-part-end-btn">End</button>
                        @endif
                        @if($part['canEdit'])
                            <button type="button" class="tssg-btn tssg-btn-secondary tssg-tax-part-edit-btn">Edit</button>
                        @endif
                        @if($part['canRemove'])
                            <button type="button" class="tssg-btn tssg-btn-danger tssg-tax-part-remove-btn">Remove</button>
                        @endif
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
@endif
