<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/sidebar/proposal-version-history.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Sidebar addendum history panel. Only renders when addendums exist.

    Variables from AbstractProposalEditController::afterModelLoaded():
      $model           (AbstractProposal)
      $addendums       (AbstractProposal[]) - children if original, siblings if addendum
      $parentProposal  (AbstractProposal|null) - set when viewing an addendum
--}}

@if(($model->isOriginal() && !empty($addendums)) || $model->isAddendum())
    <x-tssg.sidebar-panel title="Addendum History" id="tssg-version-history">
        <div class="tssg-version-sidebar-list">

            {{-- Original --}}
            @if($model->isOriginal())
                <div class="tssg-version-sidebar-item is-current">
                    <span class="tssg-version-badge">Original</span>
                    <span class="tssg-version-sidebar-title">
                        {{ $model->reference_number ?? $model->typeLabel() }}
                    </span>
                    <span class="tssg-badge tssg-badge-status-{{ $model->status }}">
                        {{ $model->statusLabel() }}
                    </span>
                </div>
            @elseif($parentProposal)
                <div class="tssg-version-sidebar-item">
                    <span class="tssg-version-badge">Original</span>
                    <a href="{!! esc_url($parentProposal->adminEditUrl()) !!}"
                       class="tssg-version-sidebar-title tssg-version-link">
                        {{ $parentProposal->reference_number ?? $parentProposal->typeLabel() }}
                    </a>
                    <span class="tssg-badge tssg-badge-status-{{ $parentProposal->status }}">
                        {{ $parentProposal->statusLabel() }}
                    </span>
                </div>
            @endif

            {{-- Addendums --}}
            @foreach($addendums as $addendum)
                <div class="tssg-version-sidebar-item {{ $addendum->id === $model->id ? 'is-current' : '' }}">
                    <span class="tssg-version-badge">A{{ $addendum->version }}</span>
                    @if($addendum->id === $model->id)
                        <span class="tssg-version-sidebar-title">
                            {{ $addendum->reference_number ?? 'Change Order' }}
                        </span>
                    @else
                        <a href="{!! esc_url($addendum->adminEditUrl()) !!}"
                           class="tssg-version-sidebar-title tssg-version-link">
                            {{ $addendum->reference_number ?? 'Change Order' }}
                        </a>
                    @endif
                    <span class="tssg-badge tssg-badge-status-{{ $addendum->status }}">
                        {{ $addendum->statusLabel() }}
                    </span>
                </div>
            @endforeach

        </div>
    </x-tssg.sidebar-panel>
@endif
