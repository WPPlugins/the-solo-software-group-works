<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/messaging/log-view.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Variables (MessageLogViewController):
      $model              (MessageLog)
      $sentAtFormatted    (string)  '' when not sent
      $loggedAtFormatted  (string)
      $body               (string)  what the send carried; an email a
                                    person wrote is drawn from its own row
      $bodyLine           (string)  said in its place where it cannot be
                                    shown, or ''
      $headerActions      (array)   Resend, except on an email written in
                                    Mail
--}}

@extends('admin.layouts.admin')

@section('page-header')
    <x-tssg.admin-header
        page-type="edit"
        :title="$model->subject_rendered ?? 'Sent Details'"
        subtitle="Sent Log"
        :model="$model"
        :list-url="$listUrl ?? null"
        :is-deleted="false"
        :header-actions="$headerActions"
    />
@endsection

@section('content')

    <div id="poststuff">
        <div id="post-body" class="metabox-holder columns-2">

            {{-- Main content --}}
            <div id="post-body-content">

                <div class="section">
                    <h3 class="section-title">Sent Details</h3>

                    <div class="tssg-log-status-row">
                        <span class="tssg-log-status is-{{ $model->status }}">
                            {{ $model->statusLabel() }}
                        </span>

                        <span class="tssg-badge tssg-badge-{{ $model->type }}">
                            {{ $model->typeLabel() }}
                        </span>
                    </div>

                    @if($model->shownError() !== '')
                        <div class="tssg-notice tssg-notice-warning">
                            <strong>Error:</strong>
                            {{ $model->shownError() }}
                        </div>
                    @endif

                    <div class="tssg-log-field">
                        <label class="field-label"><strong>Recipient</strong></label>
                        <div class="tssg-log-value">{{ $model->recipientDisplay() }}</div>
                    </div>

                    @if($model->subject_rendered)
                        <div class="tssg-log-field">
                            <label class="field-label"><strong>Subject</strong></label>
                            <div class="tssg-log-value">{{ $model->subject_rendered }}</div>
                        </div>
                    @endif

                    <div class="tssg-log-field">
                        <label class="field-label">
                            <strong>Body</strong>
                            <span class="field-hint">rendered as sent</span>
                        </label>

                        @if($bodyLine !== '')
                            <div class="tssg-log-value">{{ $bodyLine }}</div>
                        @elseif($model->type === 'email')
                            <x-tssg.html-preview :html="$body" />
                        @else
                            <div class="tssg-log-value tssg-log-body-text">
                                {{ $body }}
                            </div>
                        @endif
                    </div>
                </div>

            </div>

            {{-- Sidebar --}}
            <div id="postbox-container-1" class="postbox-container">

                <div class="tssg-sidebar-panel tssg-info-panel">
                    <div class="tssg-sidebar-panel-body">
                        <h3 class="tssg-sidebar-panel-title">Info</h3>

                        <div class="tssg-info-grid">

                            <div class="tssg-info-item">
                                <span class="tssg-info-label">Type</span>
                                <span class="tssg-badge tssg-badge-{{ $model->type }}">
                                    {{ $model->typeLabel() }}
                                </span>
                            </div>

                            <div class="tssg-info-item">
                                <span class="tssg-info-label">Status</span>
                                <span class="tssg-log-status is-{{ $model->status }}">
                                    {{ $model->statusLabel() }}
                                </span>
                            </div>

                            @if($sentAtFormatted !== '')
                                <div class="tssg-info-item">
                                    <span class="tssg-info-label">Sent</span>
                                    <span class="tssg-info-value">{{ $sentAtFormatted }}</span>
                                </div>
                            @endif

                            <div class="tssg-info-item">
                                <span class="tssg-info-label">Logged</span>
                                <span class="tssg-info-value">{{ $loggedAtFormatted }}</span>
                            </div>

                        </div>
                    </div>
                </div>

            </div>

        </div>
    </div>

@endsection
