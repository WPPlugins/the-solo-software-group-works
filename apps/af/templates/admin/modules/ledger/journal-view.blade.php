<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/journal-view.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Read-only journal entry (modules/ledger.md 4), the credit note
    view's shape: the entry's facts and its lines in the main column,
    the info panel, the one action and the activity in the sidebar.
    Reverse opens the modal partial, which posts to JournalEntryHandler
    on the date the person picks and follows the reversal to its own
    page; an automatic entry offers no Reverse and says why. Receipts
    attach under the lines through core's attachments section, whose
    uploads and removals write the files table and never the entry.
    The header takes the title alone: an entry has no updated_at for
    a saved line to read.

    Variables from JournalViewController::afterModelLoaded():
      $lines, $lineCount, $totals, $dateLabel, $intendedLabel,
      $postedLabel, $source, $reverses, $reversedBy, $canReverse,
      $reverseNote, $reverseDates, $activity
--}}

@extends('admin.layouts.admin')

@section('page-header')
    <x-tssg.admin-header
        page-type="edit"
        :title="$model->reference"
        subtitle="Journal entry"
        :list-url="$listUrl ?? null"
        :is-deleted="false"
        :header-actions="[]"
    />
@endsection

@section('content')

    <div id="poststuff" class="tssg-ledger tssg-ledger-view">
        <div id="post-body" class="metabox-holder columns-2">

            <div id="post-body-content">

                {{-- The record the attachments section's uploads and
                     removals name, as admin-edit.blade.php gives an
                     edit page (file-upload.js reads both). --}}
                <input type="hidden" id="model-id" value="{{ $model->id }}">
                <input type="hidden" id="model-class" value="{{ $modelClass }}">

                <div class="section">
                    <div class="section-header">
                        <h3 class="section-title">Entry {{ $model->reference }}</h3>
                        <p class="section-hint">A posted entry is never changed; a correction is a reversal and a new entry.</p>
                    </div>

                    <dl class="tssg-ledger-facts">
                        <div class="tssg-ledger-fact">
                            <dt>Date</dt>
                            <dd>{{ $dateLabel }}</dd>
                        </div>
                        @if($intendedLabel !== '')
                            <div class="tssg-ledger-fact">
                                <dt>Original date</dt>
                                <dd>{{ $intendedLabel }} <span class="field-hint">moved to the first open day by the lock date</span></dd>
                            </div>
                        @endif
                        <div class="tssg-ledger-fact">
                            <dt>Type</dt>
                            <dd><span class="tssg-badge tssg-badge-kind-{{ $model->kind }}">{{ $model->kindLabel() }}</span></dd>
                        </div>
                        @if($model->memo)
                            <div class="tssg-ledger-fact is-wide">
                                <dt>Memo</dt>
                                <dd>{{ $model->memo }}</dd>
                            </div>
                        @endif
                        @if($source)
                            <div class="tssg-ledger-fact is-wide">
                                <dt>Source</dt>
                                <dd>
                                    @if($source['url'] !== '')
                                        <a href="{!! esc_url($source['url']) !!}" class="tssg-activity-link">{{ $source['label'] }}</a>
                                    @else
                                        {{ $source['label'] }}
                                    @endif
                                    <span class="field-hint">posted {{ $source['postedAt'] }}@if(($source['receipts'] ?? '') !== ''), {{ $source['receipts'] }}@endif</span>
                                </dd>
                            </div>
                        @endif
                        @if($reverses)
                            <div class="tssg-ledger-fact">
                                <dt>Reverses</dt>
                                <dd><a href="{!! esc_url($reverses['url']) !!}" class="tssg-activity-link">{{ $reverses['reference'] }}</a></dd>
                            </div>
                        @endif
                        @if($reversedBy)
                            <div class="tssg-ledger-fact">
                                <dt>Reversed by</dt>
                                <dd><a href="{!! esc_url($reversedBy['url']) !!}" class="tssg-activity-link">{{ $reversedBy['reference'] }}</a></dd>
                            </div>
                        @endif
                    </dl>
                </div>

                <div class="section">
                    <div class="section-header">
                        <h3 class="section-title">Lines</h3>
                        <p class="section-hint">{{ $lineCount }} {{ $lineCount === 1 ? 'line' : 'lines' }}, balanced.</p>
                    </div>

                    <div class="tssg-list-table-wrapper tssg-ledger-table-wrapper">
                        <table class="tssg-list-table tssg-list-table--cards tssg-ledger-table tssg-ledger-view-lines">
                            <thead>
                                <tr>
                                    <th class="manage-column column-primary">Account</th>
                                    <th class="manage-column">Description</th>
                                    <th class="manage-column">Client</th>
                                    <th class="manage-column text-right">Debit</th>
                                    <th class="manage-column text-right">Credit</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($lines as $line)
                                    <tr class="iedit level-0">
                                        <td class="column-account column-primary" data-label="Account">
                                            {{ $line['account'] }}
                                            @if($line['code'] !== '')
                                                <span class="field-hint">{{ $line['code'] }}</span>
                                            @endif
                                        </td>
                                        <td class="column-description {{ $line['description'] === '' ? 'tssg-card-hide' : 'tssg-card-wide' }}" data-label="Description">{{ $line['description'] }}</td>
                                        <td class="column-client {{ $line['client'] === '' && $line['dims'] === '' ? 'tssg-card-hide' : 'tssg-card-wide' }}" data-label="Client">
                                            @if($line['clientUrl'] !== '')
                                                <a href="{!! esc_url($line['clientUrl']) !!}" class="tssg-activity-link">{{ $line['client'] }}</a>
                                            @else
                                                {{ $line['client'] }}
                                            @endif
                                            @if($line['dims'] !== '')
                                                <span class="field-hint">{{ $line['dims'] }}</span>
                                            @endif
                                        </td>
                                        <td class="column-debit {{ $line['debit'] === '' ? 'tssg-card-hide' : 'tssg-card-start' }} text-right" data-label="Debit">{{ $line['debit'] }}</td>
                                        <td class="column-credit {{ $line['credit'] === '' ? 'tssg-card-hide' : 'tssg-card-end' }} text-right" data-label="Credit">{{ $line['credit'] }}</td>
                                    </tr>
                                @endforeach
                                <tr class="tssg-ledger-totals">
                                    <td class="column-account column-primary" data-label="Totals">Totals</td>
                                    <td class="column-description tssg-card-hide"></td>
                                    <td class="column-client tssg-card-hide"></td>
                                    <td class="column-debit tssg-card-start text-right" data-label="Debits">{{ $totals['debits'] }}</td>
                                    <td class="column-credit tssg-card-end text-right" data-label="Credits">{{ $totals['credits'] }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <x-tssg.attachments-section
                    :model="$model"
                    title="Attachments"
                    hint="Receipts and papers behind this entry. Adding or removing one never changes the entry." />

            </div>

            <div id="postbox-container-1" class="postbox-container">

                <x-tssg.info-panel>
                    <x-tssg.info-item label="Reference" type="code" :value="$model->reference" :full-width="true" />
                    <x-tssg.info-item label="Type" type="badge" :badge-class="'tssg-badge-kind-' . $model->kind" :value="$model->kindLabel()" />
                    <x-tssg.info-item label="Lines" :value="(string) $lineCount" />
                    <x-tssg.info-item label="Date" :value="$dateLabel" />
                    <x-tssg.info-item label="Posted" :value="$postedLabel" />
                    <x-tssg.info-item label="Currency" :value="$model->currency" />
                    <x-tssg.info-item label="Total" :value="$totals['debits']" />
                </x-tssg.info-panel>

                <x-tssg.sidebar-panel title="Actions" layout="actions" id="tssg-journal-actions-panel">
                    <div class="tssg-action-tier">
                        @if($canReverse)
                            <div class="tssg-action-item">
                                <button type="button" class="tssg-send-btn tssg-btn-danger tssg-ledger-reverse-btn">
                                    <span class="dashicons dashicons-undo"></span>
                                    Reverse Entry
                                </button>
                                <span class="field-hint">Posts a new entry with every side swapped and points it back here. This one stays as posted.</span>
                            </div>
                        @else
                            <span class="field-hint">{{ $reverseNote }}</span>
                        @endif
                    </div>
                </x-tssg.sidebar-panel>

                <x-tssg.activity-panel
                    :activity="$activity"
                    :model-class="$modelClass"
                    :model-id="(int) $model->id" />

            </div>

        </div>
    </div>

    @if($canReverse)
        @include('admin.modules.ledger.partials.journal-reverse-modal')
    @endif

@endsection
