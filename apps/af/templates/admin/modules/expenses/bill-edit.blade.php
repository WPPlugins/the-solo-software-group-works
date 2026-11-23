<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/bill-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The bill editor (modules/expenses.md 4). Every field autosaves
    through model-save.js against Bill::editableFields(); the lines
    are x-tssg.document-lines over BillLineHandler, with Qty x rate and
    Add job per card. The totals, the actions and the status are
    regions BillViewRefreshHandler swaps after a payment, a credit, an
    Apply or a void; the Posting and Payments and credits panels redraw
    through core's app panel refresh. A new bill is a draft until it
    has a vendor, a category and an amount: the warning banner and the
    Done prompt (expenses.js) say so once a detail has been saved
    without them. A bill with payments refuses changes to its lines,
    dates and tax with the sentence the model holds; a void bill and
    one behind the lock date are locked whole.

    Variables from BillEditController::afterModelLoaded() and
    regionData(): $isDraft, $hasDetails, $lines, $today,
    $firstOpenDay, $latestDate, $booksStart, $booksStartLabel,
    $latestLabel, $lockDateLabel, $postingAction, $firstAccountId,
    $categoryOptions, $related, $activity, $totals, $status,
    $statusLabel, $fromBefore, $isVoid, $isLocked, $lockNote,
    $paymentsNote, $linesLocked, $canPay, $payHint, $canCredit,
    $creditHint, $canVoid, $voidHint, $canVoidMoney, $balanceRaw,
    $title, $dueDate, $isDraftNow, $isReviewCopy, $isHeld
--}}

@extends('admin.layouts.admin-edit')

@section('title', $isDraft ? 'New bill' : 'Edit bill')

@section('edit-hint')
    <x-tssg.page-hint text="A bill to pay later. It is counted once it has a vendor, a category and an amount, and posts to the books when you leave this page. Each payment posts as it is recorded." />
    <div class="tssg-notice tssg-notice-warning tssg-document-unfinished"
         id="tssg-document-unfinished"
         data-draft="{{ $isDraft ? '1' : '0' }}"
         data-review="{{ $isHeld ? '1' : '0' }}"
         @if(!($isDraft && ($hasDetails || $isHeld))) hidden @endif>
        @if($isReviewCopy)
            <p>This bill was made by a repeat and waits for your review. Approve it under Repeat to count it.</p>
        @elseif($isHeld)
            <p>The assistant drafted this bill and it waits for your review. Check the date, the category and the amount, then approve it to count it.</p>
            <div class="tssg-notice-actions">
                <button type="button" class="tssg-btn tssg-btn-primary" id="tssg-recurring-approve">Approve</button>
            </div>
        @else
            <p>This bill isn't counted until it has a vendor, a category and an amount. Unfinished bills are discarded after {{ \TSSG\Works\Settings\Settings::draftWindow() }}.</p>
        @endif
    </div>
    <div class="tssg-refresh-region" id="tssg-region-bill-status">
        @include('admin.modules.expenses.partials.bill-status')
    </div>
@endsection

@section('main-content')

    <x-tssg.section title="Bill" hint="Who sent it, their number, and when it is due.">

        <x-tssg.vendor-select :model="$model" name="vendor_id" label="Vendor"
            header="Find a vendor"
            :disabled="$linesLocked"
            hint="Pick the vendor, or add one with New vendor. The due date follows their terms." />

        <div class="form-row">
            <div class="form-col">
                <x-tssg.field :model="$model" name="vendor_invoice_no" label="Vendor's invoice number" placeholder="The number printed on their bill" />
            </div>
            <div class="form-col"></div>
        </div>

        <div class="form-row">
            <div class="form-col">
                <div class="field text-field">
                    <label for="bill_date" class="field-label"><strong>Bill date</strong></label>
                    <input type="date"
                           id="bill_date"
                           name="bill_date"
                           class="widefat autosave-field"
                           data-field="bill_date"
                           data-books-date="bill"
                           value="{{ $model->bill_date }}"
                           @if($openingRefusal !== '') min="{{ $firstOpenDay }}" @endif
                           max="{{ $latestDate }}"
                           data-today="{{ $today }}"
                           data-books-start="{{ $booksStart }}"
                           data-books-start-label="{{ $booksStartLabel }}"
                           data-books-opening
                           data-books-opening-day="{{ $openingDayLabel }}"
                           data-books-opening-refusal="{{ $openingRefusal }}"
                           data-latest-label="{{ $latestLabel }}"
                           aria-describedby="tssg-bill-date-hint">
                    <span class="field-hint tssg-books-date-hint" id="tssg-bill-date-hint" aria-live="polite" hidden></span>
                    @if($lockDateLabel !== '')
                        <span class="field-hint">The books are locked through {{ $lockDateLabel }}; the first open day is {{ $firstOpenDay }}.</span>
                    @endif
                </div>
            </div>
            <div class="form-col">
                <div class="field text-field">
                    <label for="due_date" class="field-label"><strong>Due date</strong></label>
                    <input type="date"
                           id="due_date"
                           name="due_date"
                           class="widefat autosave-field"
                           data-field="due_date"
                           value="{{ $model->due_date }}">
                    <span class="field-hint">The bill date plus the vendor's terms. It follows them until you set a date of your own, which then stays.</span>
                    {{-- A notice, never a refusal: the dates are kept
                         as they are, and expenses.js shows or hides
                         the line as either changes. --}}
                    <span class="field-message field-message--warning" id="tssg-bill-due-warning" role="status"
                          @if(!$model->dueBeforeBillDate()) hidden @endif>The due date is before the bill date. Both are kept as they are. Change either one if that is not what you mean.</span>
                </div>
            </div>
        </div>

        <x-tssg.textarea :model="$model" name="memo" label="Memo" :rows="3"
            placeholder="Anything worth remembering about this bill" />

    </x-tssg.section>

    <x-tssg.document-lines :document="$model" kind="bill" :lines="$lines" :locked="$linesLocked"
        hint="What the bill is for. Qty x rate when it lists quantities; Add job puts a line on a client's job." />

    <x-tssg.section title="Totals" id="tssg-totals-section">
        <div class="tssg-refresh-region" id="tssg-region-bill-totals">
            @include('admin.modules.expenses.partials.bill-totals')
        </div>
    </x-tssg.section>

    @includeIf('admin.modules.expenses.partials.bill-recurring')

    <x-tssg.attachments-section :model="$model"
        title="Attachments"
        hint="The vendor's bill, as a PDF or a photo."
        accept="image/*,.pdf,application/pdf" />

@endsection

@section('sidebar')

    @include('admin.modules.expenses.partials.posting-panel')

    @include('admin.modules.expenses.partials.bill-payments-panel')

    <x-tssg.sidebar-panel title="Actions" layout="actions" id="tssg-bill-actions-panel">
        <div class="tssg-refresh-region tssg-action-tier" id="tssg-region-bill-actions">
            @include('admin.modules.expenses.partials.bill-actions')
        </div>
    </x-tssg.sidebar-panel>

    <x-tssg.sidebar-panel title="Related" id="tssg-bill-related" description="The vendor, and the jobs the lines are for.">
        <div class="tssg-refresh-region" id="tssg-region-bill-related">
            @include('admin.modules.expenses.partials.bill-related')
        </div>
    </x-tssg.sidebar-panel>

    <x-tssg.activity-panel
        :activity="$activity"
        :model-class="$modelClass"
        :model-id="(int) $model->id" />

@endsection

@section('overlays')
    @if($isDraft && !$isHeld)
        @include('admin.modules.expenses.partials.document-unnamed-modal', [
            'kind'          => 'bill',
            'discardAction' => 'tssg_af_bill_discard',
            'idName'        => 'bill_id',
            'modalTitle'    => "This bill isn't finished",
            'modalMessage'  => 'A bill is counted once it has a vendor, a category and an amount. Add them to keep what you\'ve entered, or discard this bill.',
            'keepLabel'     => 'Finish it',
        ])
    @endif
    @include('admin.modules.vendors.partials.vendor-quick-add-modal')
    @include('admin.modules.expenses.partials.payment-modal')
    @include('admin.modules.expenses.partials.credit-modal')
    @include('admin.modules.expenses.partials.void-modal')
@endsection
