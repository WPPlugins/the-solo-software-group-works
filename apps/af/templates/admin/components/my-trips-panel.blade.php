<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/my-trips-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The My trips panel (MyTripsPanel): a Servicer's latest trips with
    Log a trip under them, on the shelf the dashboard's widgets share.

    Variables: $canShow, $rows, $newTripUrl
--}}

@if($canShow)
    <section class="tssg-bills-due tssg-my-trips" aria-label="My trips">
        <header class="tssg-bills-due__header">
            <h2 class="tssg-bills-due__heading">My trips</h2>
            <p class="tssg-bills-due__subheading">
                @if($rows === [])
                    No trips logged yet.
                @else
                    The latest trips you logged.
                @endif
            </p>
        </header>

        @if($rows !== [])
            <ul class="tssg-bills-due__list">
                @foreach($rows as $row)
                    <li class="tssg-bills-due__row">
                        <a href="{!! esc_url($row['url']) !!}" class="tssg-bills-due__link">
                            <span class="tssg-bills-due__vendor">{{ $row['purpose'] !== '' ? $row['purpose'] : 'Trip' }}</span>
                            <span class="tssg-bills-due__reference">{{ $row['date'] }}</span>
                            <span class="tssg-bills-due__due">{{ $row['miles'] }}</span>
                            <span class="tssg-bills-due__balance">{{ $row['amount'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        <footer class="tssg-bills-due__footer">
            <a href="{!! esc_url($newTripUrl) !!}" class="tssg-link tssg-link-go tssg-bills-due__all">Log a trip</a>
        </footer>
    </section>
@endif
