<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/partials/setup-chart-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The chart as made, by type (modules/setup.md 4, Chart): each
    type's accounts in the chart's own order, a sub-account under
    its parent, the accounts Books posts to on its own marked as
    such. Read only: the step offers one Add an account under it,
    and the Accounting page is where the chart is kept.

    Variables:
      $chartGroups (list) type, label, accounts: name, note, system, child
--}}

<div class="tssg-setup-chart">
    @foreach($chartGroups as $group)
        @if($group['accounts'] !== [])
            <section class="tssg-setup-chart__group">
                <h4 class="tssg-setup-chart__type">{{ $group['label'] }} <span class="tssg-setup-chart__count">({{ count($group['accounts']) }})</span></h4>
                <ul class="tssg-setup-chart__list">
                    @foreach($group['accounts'] as $account)
                        <li class="tssg-setup-chart__row {{ $account['child'] ? 'is-child' : '' }}">
                            <span class="tssg-setup-chart__name">{{ $account['name'] }}</span>
                            <span class="tssg-setup-chart__note">{{ $account['note'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach
</div>
