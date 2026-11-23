<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/expense-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The expense editor (modules/expenses.md 4). Every field autosaves
    through model-save.js against Expense::editableFields(); the lines
    are x-tssg.document-lines over ExpenseLineHandler. A new expense is
    a draft until it has an amount and a category: the warning banner
    and the Done prompt (expenses.js) say so once a detail has been
    saved without them. The date carries the ledger's rules
    (books-dates.js); Paid to is the vendor picker with the
    keep-as-typed row; Paid from shows for a business account and says
    where the money sits while it is unset, and Team member for a team
    member's own money (round C); Client, Job, Billable and Markup open
    as a client is chosen. An expense behind the lock date is locked
    for editing with its sidebar live; one a reconciled statement
    line names says so, since its date, lines, account, vendor, client
    and job stay until the reconciliation is reopened.

    Variables from ExpenseEditController::afterModelLoaded():
      $isDraft, $hasDetails, $isLocked, $lockNote, $reconciledNote,
      $lines, $today,
      $firstOpenDay, $latestDate, $booksStart, $booksStartLabel,
      $latestLabel, $lockDateLabel, $showPayee, $paidByOptions,
      $paysFromAccount, $paysByStaff, $staffOptions, $payingAccounts,
      $paidFromUnset, $methodOptions, $clientOptions, $jobOptions,
      $hasParty, $isBilled, $billedNote, $isReviewCopy, $isHeld,
      $postingAction,
      $related, $activity
--}}

@extends('admin.layouts.admin-edit')

@section('title', $isDraft ? 'New expense' : 'Edit expense')

@section('edit-hint')
    <x-tssg.page-hint text="A purchase paid at the time. It is counted once it has an amount and a category, and posts to the books on its own when you leave this page." />
    <div class="tssg-notice tssg-notice-warning tssg-document-unfinished"
         id="tssg-document-unfinished"
         data-draft="{{ $isDraft ? '1' : '0' }}"
         data-review="{{ $isHeld ? '1' : '0' }}"
         @if(!($isDraft && ($hasDetails || $isHeld))) hidden @endif>
        @if($isReviewCopy)
            <p>This expense was made by a repeat and waits for your review. Approve it under Repeat to count it.</p>
        @elseif($isHeld)
            <p>The assistant drafted this expense and it waits for your review. Check the date, the category and the amount, then approve it to count it.</p>
            <div class="tssg-notice-actions">
                <button type="button" class="tssg-btn tssg-btn-primary" id="tssg-recurring-approve">Approve</button>
            </div>
        @else
            <p>This expense isn't counted until it has an amount and a category. Unfinished expenses are discarded after {{ \TSSG\Works\Settings\Settings::draftWindow() }}.</p>
        @endif
    </div>
    @if($lockNote !== '')
        <div class="tssg-notice tssg-notice-warning">
            <p>{{ $lockNote }}</p>
        </div>
    @elseif($reconciledNote !== '')
        <div class="tssg-notice tssg-notice-info">
            <p>{{ $reconciledNote }}</p>
        </div>
    @endif
@endsection

@section('main-content')

    <x-tssg.section title="Expense" hint="When, to whom, and whose money it was.">

        <div class="form-row">
            <div class="form-col">
                <div class="field text-field">
                    <label for="expense_date" class="field-label"><strong>Date</strong></label>
                    <input type="date"
                           id="expense_date"
                           name="expense_date"
                           class="widefat autosave-field"
                           data-field="expense_date"
                           data-books-date="expense"
                           value="{{ $model->expense_date }}"
                           min="{{ $firstOpenDay }}"
                           max="{{ $latestDate }}"
                           data-today="{{ $today }}"
                           data-books-start="{{ $booksStart }}"
                           data-books-start-label="{{ $booksStartLabel }}"
                           data-latest-label="{{ $latestLabel }}"
                           aria-describedby="tssg-expense-date-hint">
                    <span class="field-hint tssg-books-date-hint" id="tssg-expense-date-hint" aria-live="polite" hidden></span>
                    @if($lockDateLabel !== '')
                        <span class="field-hint">The books are locked through {{ $lockDateLabel }}; the first open day is {{ $firstOpenDay }}.</span>
                    @endif
                </div>
            </div>
            <div class="form-col">
                <x-tssg.select :model="$model" name="method" label="Method"
                    :options="$methodOptions"
                    header="Not noted"
                    hint="How it was paid. For your records; it changes nothing in the books." />
            </div>
        </div>

        <x-tssg.vendor-select :model="$model" name="vendor_id" label="Paid to"
            header="Find a vendor"
            :keep-as-typed="true"
            :disabled="$isLocked"
            hint="Type the name on the receipt. Pick a vendor, add one with New vendor, or keep the name as typed." />

        <div id="tssg-expense-payee" @if(!$showPayee) hidden @endif>
            <x-tssg.field :model="$model" name="payee" label="Name as typed" placeholder="e.g. Shell station"
                hint="Kept as it was typed; no vendor is created." />
        </div>

        <div class="form-row">
            <div class="form-col">
                <x-tssg.segmented-toggle :model="$model" name="paid_by" label="Paid by"
                    :options="$paidByOptions"
                    :allow-clear="false"
                    hint="Whose money paid it. Your own money is counted as an investment in the business." />
            </div>
            <div class="form-col">
                <div id="tssg-expense-paid-from" @if(!$paysFromAccount) hidden @endif>
                    <x-tssg.select :model="$model" name="paid_from_account_id" label="Paid from"
                        :options="$payingAccounts"
                        header="Not sure yet"
                        :searchable="true" />
                    <span class="field-hint tssg-expense-paid-from-note" id="tssg-expense-paid-from-note" @if(!$paidFromUnset) hidden @endif>Counted in Undeposited Funds until you pick the account, or a bank statement matches it. Find these later under Paid from, Not sure yet.</span>
                </div>
                <div id="tssg-expense-paid-by-user" @if(!$paysByStaff) hidden @endif>
                    <x-tssg.select :model="$model" name="paid_by_user_id" label="Team member"
                        :options="$staffOptions"
                        header="Who paid"
                        :searchable="true"
                        hint="They are paid back through a payment to them, as a vendor is. The expense is counted once they are named." />
                </div>
            </div>
        </div>

    </x-tssg.section>

    <x-tssg.document-lines :document="$model" kind="expense" :lines="$lines" :locked="$isLocked"
        hint="The category it belongs to. Split it to spread one receipt across several." />

    <x-tssg.section title="Details" hint="Tax, the client it was for, and a memo.">

        <div class="form-row">
            <div class="form-col">
                <x-tssg.amount-field :model="$model" name="tax_amount" label="Tax paid" fixed="currency"
                    hint="Sales tax on the receipt, for your records. It is part of the cost." />
            </div>
            <div class="form-col"></div>
        </div>

        <div class="form-row">
            <div class="form-col">
                <x-tssg.select :model="$model" name="client_ref" label="Client"
                    :options="$clientOptions"
                    header="Find a client"
                    remote-action="tssg_af_party_search"
                    :remote-min="2"
                    empty-text="Type two or more letters to find a client"
                    :disabled="$isBilled"
                    hint="The client this was for, when it was for one." />
            </div>
            <div class="form-col">
                <x-tssg.select :model="$model" name="job_ref" label="Job"
                    :options="$jobOptions"
                    header="No job (optional)"
                    :disabled="$isBilled || $clientOptions === []"
                    hint="One of the client's jobs." />
            </div>
        </div>

        <div id="tssg-expense-billable" @if(!$hasParty) hidden @endif>
            <div class="form-row">
                <div class="form-col">
                    <x-tssg.toggle-switch name="billable" :model="$model" label="Billable"
                        :disabled="$isBilled"
                        :disabled-reason="$billedNote"
                        hint="Marks it for the client's next invoice." />
                </div>
                <div class="form-col">
                    <x-tssg.input-number :model="$model" name="markup_percent" label="Markup %"
                        :min="0" :max="100" :step="0.01"
                        hint="Added to the cost before it reaches the invoice." />
                </div>
            </div>
        </div>

        <x-tssg.textarea :model="$model" name="memo" label="Memo" :rows="3"
            placeholder="Anything worth remembering about this purchase" />

    </x-tssg.section>

    @includeIf('admin.modules.expenses.partials.expense-recurring')

    <x-tssg.attachments-section :model="$model"
        title="Receipts"
        hint="A photo or a PDF of the receipt. On a phone, take the photo."
        accept="image/*,.pdf,application/pdf" />

@endsection

@section('sidebar')

    @include('admin.modules.expenses.partials.posting-panel')

    @if($isDraft && !$isHeld)
        @include('admin.modules.expenses.partials.document-discard-panel', ['noun' => 'expense'])
    @endif

    <x-tssg.sidebar-panel title="Related" id="tssg-expense-related" description="Who it was for.">
        @if($related['client'] !== '')
            <div class="tssg-info-grid">
                <x-tssg.info-item label="Client" :value="$related['client']" :link="$related['clientUrl']" />
                @if($related['job'] !== '')
                    <x-tssg.info-item label="Job" :value="$related['job']" :full-width="true" />
                @endif
                @if($related['invoice'] !== '')
                    <x-tssg.info-item label="Billed on" :value="$related['invoice']" :link="$related['invoiceUrl']" :full-width="true" />
                @endif
            </div>
        @else
            <p class="tssg-sidebar-empty-state">No client yet.</p>
        @endif
    </x-tssg.sidebar-panel>

    <x-tssg.activity-panel
        :activity="$activity"
        :model-class="$modelClass"
        :model-id="(int) $model->id" />

@endsection

@section('overlays')
    @if($isDraft && !$isHeld)
        @include('admin.modules.expenses.partials.document-unnamed-modal', [
            'kind'          => 'expense',
            'discardAction' => 'tssg_af_expense_discard',
            'idName'        => 'expense_id',
            'modalTitle'    => "This expense isn't finished",
            'modalMessage'  => 'An expense is counted once it has an amount and a category. Add them to keep what you\'ve entered, or discard this expense.',
            'keepLabel'     => 'Finish it',
        ])
    @endif
    @include('admin.modules.vendors.partials.vendor-quick-add-modal')
@endsection
