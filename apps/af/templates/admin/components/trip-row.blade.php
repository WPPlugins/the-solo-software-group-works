<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/trip-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- One row of the Mileage tab (TripRow): the cells follow the tab's
     column keys, and a cell's data-label is what the phone's card
     shows before the value. --}}

<tr class="iedit level-0 clickable-row"
    data-id="{{ $trip->id }}"
    data-edit-url="{!! esc_url($url) !!}">

    <th scope="row" class="check-column">
        <input type="checkbox" name="trip_ids[]" value="{{ $trip->id }}" autocomplete="off">
    </th>

    @foreach($keys as $key)
        @if($key === 'trip_date')
            <td class="column-trip_date tssg-card-start" data-label="Date">{{ $date }}</td>
        @elseif($key === 'purpose')
            <td class="column-purpose column-primary" data-label="Purpose">
                <span class="tssg-expense-name">{{ $purpose !== '' ? $purpose : $trip->displayTitle() }}</span>
            </td>
        @elseif($key === 'route')
            <td class="column-route tssg-card-hide" data-label="From and to">{{ $route }}</td>
        @elseif($key === 'miles')
            <td class="column-miles tssg-card-end text-right" data-label="Miles">{{ $miles }}</td>
        @elseif($key === 'amount')
            <td class="column-amount tssg-card-aside text-right" data-label="Amount">{{ $amount }}</td>
        @elseif($key === 'job')
            <td class="column-job tssg-card-hide" data-label="Job">{{ $job }}</td>
        @elseif($key === 'driver')
            <td class="column-driver tssg-card-hide" data-label="Driver">{{ $driver }}</td>
        @endif
    @endforeach

    <td class="column-delete">
        @if($canDelete)
            <button type="button" class="row-delete-btn" data-id="{{ $trip->id }}" title="Trash" aria-label="Trash">
                ×
            </button>
        @endif
    </td>
</tr>
