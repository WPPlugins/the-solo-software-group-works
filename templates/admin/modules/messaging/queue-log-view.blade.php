<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/messaging/queue-log-view.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Read-only detail view for one queued message.

    Variables (MessageQueueViewController::afterModelLoaded):
      $model            (MessageQueue)
      $recipientLabel   (string)
      $recipientUrl     (string|null)   client edit URL when a client
      $recipientDeleted (bool)          record set but since removed
      $channelLabel     (string)        '' when not a literal/known channel
      $hasBody          (bool)          literal row with rendered body
      $isHtmlBody       (bool)          render body as HTML (email)
      $preview          (array)         notifier rows: channel => [subject, body]
      $scheduledLabel   (string)        pre-formatted with time
      $sentLabel        (string)        '' when not sent
      $createdLabel     (string)
      $attemptsLabel    (string)        '' when no attempts yet

    Sidebar uses info-panel / info-item (info-item suppresses
    empty values, so Sent / Attempts drop out on their own).
    Read-only content fields use .tssg-log-field: the field
    component is a form input, not a display, so there is no
    component for these.
--}}

@extends('admin.layouts.admin')

@section('page-header')
    <x-tssg.admin-header
        page-type="edit"
        :title="$model->getTitle()"
        subtitle="Queue Log"
        :model="$model"
        :list-url="$listUrl ?? null"
        :is-deleted="false"
    />
@endsection

@section('content')

    <div id="poststuff">
        <div id="post-body" class="metabox-holder columns-2">

            {{-- Main content --}}
            <div id="post-body-content">

                <x-tssg.section title="Queue Details">

                    <div class="tssg-log-status-row">
                        <span class="tssg-log-status is-{{ $model->status }}">
                            {{ $model->statusLabel() }}
                        </span>
                        <span class="tssg-muted">{{ $model->moduleLabel() }}</span>
                    </div>

                    @if(in_array($model->status, ['failed', 'cancelled'], true) && $model->error_message)
                        <div class="tssg-notice tssg-notice-warning">
                            <strong>{{ $model->status === 'cancelled' ? 'Reason:' : 'Error:' }}</strong>
                            {{ $model->error_message }}
                        </div>
                    @endif

                    <div class="tssg-log-field">
                        <label class="field-label"><strong>Recipient</strong></label>
                        <div class="tssg-log-value">
                            @if($recipientUrl)
                                <a href="{!! esc_url($recipientUrl) !!}">{{ $recipientLabel }}</a>
                            @elseif($recipientDeleted)
                                <span class="tssg-muted">{{ $recipientLabel }} (record removed)</span>
                            @else
                                {{ $recipientLabel }}
                            @endif
                        </div>
                    </div>

                    @if($channelLabel !== '')
                        <div class="tssg-log-field">
                            <label class="field-label"><strong>Channel</strong></label>
                            <div class="tssg-log-value">{{ $channelLabel }}</div>
                        </div>
                    @endif

                    @if($model->rendered_subject)
                        <div class="tssg-log-field">
                            <label class="field-label"><strong>Subject</strong></label>
                            <div class="tssg-log-value">{{ $model->rendered_subject }}</div>
                        </div>
                    @endif

                    <div class="tssg-log-field">
                        <label class="field-label">
                            <strong>Body</strong>
                            <span class="field-hint">
                                {{ $hasBody ? 'queued content, sends as-is' : 'preview, rendered at send time' }}
                            </span>
                        </label>

                        @if($hasBody && $isHtmlBody)
                            <x-tssg.html-preview :html="$model->rendered_body" />
                        @elseif($hasBody)
                            <div class="tssg-log-value tssg-log-body-text">
                                {{ $model->rendered_body }}
                            </div>
                        @elseif(!empty($preview))
                            @foreach($preview as $channel => $rendered)
                                <div class="tssg-log-preview-channel">
                                    <div class="tssg-log-preview-channel-label">
                                        {{ $channel === 'email' ? 'Email' : 'MMS' }}
                                    </div>

                                    @if(!empty($rendered['subject']))
                                        <div class="tssg-log-preview-subject">
                                            <span class="tssg-muted">Subject:</span>
                                            {{ $rendered['subject'] }}
                                        </div>
                                    @endif

                                    @if($channel === 'email')
                                        <x-tssg.html-preview :html="$rendered['body']" />
                                    @else
                                        <div class="tssg-log-value tssg-log-body-text">
                                            {{ $rendered['body'] }}
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        @else
                            <div class="tssg-log-value tssg-muted">
                                This message renders from the
                                <code>{{ $model->message_slug }}</code>
                                template when it sends. No active template is
                                configured to preview.
                            </div>
                        @endif
                    </div>

                </x-tssg.section>

            </div>

            {{-- Sidebar --}}
            <div id="postbox-container-1" class="postbox-container">

                <x-tssg.info-panel title="Info">

                    <div class="tssg-info-item">
                        <span class="tssg-info-label">Status</span>
                        <span class="tssg-log-status is-{{ $model->status }}">
                            {{ $model->statusLabel() }}
                        </span>
                    </div>

                    <x-tssg.info-item label="Scheduled" :value="$scheduledLabel" />
                    <x-tssg.info-item label="Module"    :value="$model->moduleLabel()" />
                    <x-tssg.info-item label="Sent"      :value="$sentLabel" />
                    <x-tssg.info-item label="Attempts"  :value="$attemptsLabel" />
                    <x-tssg.info-item label="Created"   :value="$createdLabel" />

                </x-tssg.info-panel>

            </div>

        </div>
    </div>

@endsection
