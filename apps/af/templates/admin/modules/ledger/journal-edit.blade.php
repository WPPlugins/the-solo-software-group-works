<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/journal-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The manual journal entry. Nothing here autosaves: the date, the
    memo and the lines are held in the browser and posted as one
    request by the Post button, which ledger.js offers once the lines
    balance and every line carries one side and an account. Built by
    hand on the admin layout, the credit note view's shape, with the
    difference kept in view under the lines and in the Post panel; the
    memo grows as it is typed and core's char counter appears as it
    nears the 255 limit.

    The date runs from the first open day (or the Books start date,
    when that is later) to the end of the next fiscal year; ledger.js
    says under the field when a date falls outside, and asks before
    posting one after today.

    Variables from JournalEditController::render():
      $listUrl, $defaultDate, $firstOpenDay, $latestDate, $today,
      $booksStart, $booksStartLabel, $latestLabel, $lockDateLabel,
      $currency, $currencySymbol, $accountGroups, $canAddAccount,
      $subtypesJson, $typeLabelsJson, $typeNounsJson
--}}

@extends('admin.layouts.admin')

@section('page-header')
    <x-tssg.admin-header
        page-type="edit"
        title="New journal entry"
        subtitle="Journal"
        :list-url="$listUrl"
        :is-deleted="false"
        :header-actions="[]"
    />
@endsection

@section('content')

    <x-tssg.page-hint text="A manual entry. Each line takes one account and one side; the entry posts when its debits and credits agree. A posted entry is never changed, only reversed." />

    <div id="poststuff" class="tssg-ledger tssg-ledger-editor">
        <div id="post-body" class="metabox-holder columns-2">

            <div id="post-body-content">

                <x-tssg.section title="Entry" hint="The date the entry belongs to and a memo the journal keeps.">
                    <div class="form-row">
                        <div class="form-col">
                            <div class="field">
                                <label for="tssg-jl-date" class="field-label"><strong>Date</strong></label>
                                <input type="date"
                                       id="tssg-jl-date"
                                       class="widefat"
                                       data-books-date="entry"
                                       value="{{ $defaultDate }}"
                                       min="{{ $firstOpenDay }}"
                                       max="{{ $latestDate }}"
                                       data-today="{{ $today }}"
                                       data-books-start="{{ $booksStart }}"
                                       data-books-start-label="{{ $booksStartLabel }}"
                                       data-latest-label="{{ $latestLabel }}"
                                       aria-describedby="tssg-jl-date-hint">
                                <span class="field-hint tssg-jl-date-hint" id="tssg-jl-date-hint" aria-live="polite" hidden></span>
                                @if($lockDateLabel !== '')
                                    <span class="field-hint">The ledger is locked through {{ $lockDateLabel }}; the first open day is {{ $firstOpenDay }}.</span>
                                @endif
                            </div>
                        </div>
                        <div class="form-col"></div>
                    </div>
                    <div class="field">
                        <label for="tssg-jl-memo" class="field-label"><strong>Memo</strong></label>
                        <textarea id="tssg-jl-memo"
                                  class="widefat tssg-jl-memo"
                                  rows="2"
                                  maxlength="255"
                                  placeholder="Why this entry? e.g. Move December fuel from Supplies to Vehicle"></textarea>
                        <x-tssg.char-counter target="" selector="#tssg-jl-memo" :segments="false" :warn="240" :max="255" :near="200" :quiet="true" />
                    </div>
                </x-tssg.section>

                <x-tssg.section title="Lines" hint="Each line takes one account and either a debit or a credit.">
                    <x-tssg.journal-lines
                        :account-groups="$accountGroups"
                        :currency-symbol="$currencySymbol"
                        :can-add-account="$canAddAccount" />
                </x-tssg.section>

            </div>

            <div id="postbox-container-1" class="postbox-container">

                <x-tssg.sidebar-panel title="Post" layout="actions" id="tssg-journal-post-panel">
                    <div class="tssg-jl-totals">
                        <div class="tssg-jl-total"><span class="tssg-info-label">Debits</span><strong class="tssg-jl-sum-debits">{{ $currencySymbol }}0.00</strong></div>
                        <div class="tssg-jl-total"><span class="tssg-info-label">Credits</span><strong class="tssg-jl-sum-credits">{{ $currencySymbol }}0.00</strong></div>
                        <div class="tssg-jl-total"><span class="tssg-info-label">Difference</span><strong class="tssg-jl-sum-difference is-zero">{{ $currencySymbol }}0.00</strong></div>
                    </div>
                    <div class="tssg-action-tier">
                        <div class="tssg-action-item">
                            <button type="button"
                                    class="tssg-send-btn tssg-btn-primary"
                                    id="tssg-jl-post"
                                    aria-describedby="tssg-jl-post-hint"
                                    disabled>
                                <span class="dashicons dashicons-yes-alt"></span>
                                Post entry
                            </button>
                            <span class="field-hint" id="tssg-jl-post-hint" aria-live="polite">Add at least two lines with amounts.</span>
                        </div>
                    </div>
                    <div class="tssg-send-feedback" id="tssg-jl-feedback" style="display: none;">
                        <span class="tssg-send-feedback-msg"></span>
                    </div>
                </x-tssg.sidebar-panel>

                <x-tssg.sidebar-panel title="How posting works">
                    <p class="tssg-sidebar-description">Posting saves the entry and opens it. It takes the next JE number and is recorded in the activity log as yours.</p>
                    <p class="tssg-sidebar-description">To correct a posted entry, reverse it from its page and post a new one.</p>
                    <p class="tssg-sidebar-description">Attach receipts on the entry's page after posting.</p>
                </x-tssg.sidebar-panel>

            </div>

        </div>
    </div>

    <x-tssg.actions-pill />

    @if($canAddAccount)
        @include('admin.modules.ledger.partials.account-quick-add-modal')
    @endif
    @include('admin.modules.vendors.partials.vendor-quick-add-modal')

@endsection
