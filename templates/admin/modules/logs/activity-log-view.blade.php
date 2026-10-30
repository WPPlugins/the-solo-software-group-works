<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/logs/activity-log-view.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Read-only view for a single activity log entry.
    Single column, no sidebar, no edit/delete actions.
--}}

@extends('admin.layouts.admin')

@section('page-header')
    <x-tssg.admin-header
        page-type="edit"
        :title="$pageTitle"
        subtitle="Activity Log"
        :list-url="$listUrl ?? null"
        :is-deleted="false"
    />
@endsection

@section('content')

    <div id="poststuff">
        <div id="post-body" class="metabox-holder">
            <div id="post-body-content">

                <x-tssg.section title="Event Details" id="tssg-activity-log-detail">
                    <div class="tssg-logview">

                        <div class="tssg-logview-field">
                            <span class="tssg-logview-label">Action</span>
                            <div class="tssg-logview-value">
                                <span class="tssg-badge tssg-badge-action-{{ $model->action }}">
                                    {{ $model->actionLabel() }}
                                </span>
                            </div>
                        </div>

                        <div class="tssg-logview-field">
                            <span class="tssg-logview-label">Description</span>
                            <div class="tssg-logview-value">
                                {{ $model->linkedDescription() }}
                            </div>
                        </div>

                        <div class="tssg-logview-field">
                            <span class="tssg-logview-label">Actor</span>
                            <div class="tssg-logview-value">
                                {{ $model->linkedActorName() }}
                                <span class="tssg-logview-secondary">{{ ucfirst($model->actor_type ?? 'system') }}</span>
                            </div>
                        </div>

                        @if($model->ip_address)
                            <div class="tssg-logview-field">
                                <span class="tssg-logview-label">IP Address</span>
                                <div class="tssg-logview-value">
                                    {{ $model->ip_address }}
                                </div>
                            </div>
                        @endif

                        <div class="tssg-logview-field">
                            <span class="tssg-logview-label">Logged</span>
                            <div class="tssg-logview-value">
                                {{ $model->formattedCreatedAt() }}
                            </div>
                        </div>

                    </div>
                </x-tssg.section>

            </div>
        </div>
    </div>

@endsection
