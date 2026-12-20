<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/vendors/vendor-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The vendor page (modules/vendors.md 4). Every field autosaves
    through model-save.js against Vendor::editableFields(); the tax
    id has its own partial and actions, so the number never rides the
    generic autosave. A new vendor is a draft until it has a name: the
    warning banner and the Done prompt (vendors.js) say so once a
    detail has been saved without one. Archive opens its modal, which
    shows a refusal in place; Restore posts through the confirm modal.
    An archived vendor's page is locked for editing and keeps its
    sidebar live, as the layout's is-locked state does. A staff vendor
    shows one sentence in place of its address and terms.

    Variables from VendorEditController::afterModelLoaded():
      $isDraft, $hasDetails, $isStaff, $staffNote, $isLocked,
      $categoryOptions, $countryOptions, $taxIdKinds, $aliases,
      $aliasKinds, $openBills, $openBillCount, $billsUrl,
      $recentPayments, $recentCredits, $recentExpenses, $expenseCount, $expensesUrl,
      $canVoid, $canPay, $payHint, $canArchive, $canRestore, $activity,
      $mailOffered

    Send Email opens core's email modal (TSSGMail.compose(), vendors.js)
    to the address in the Email field, for a person who may send. The
    Conversation panel is core's x-tssg.correspondence, in both
    editions, which draws nothing for a viewer who may not open the
    vendor. Neither is drawn on a draft or a staff vendor's page: a
    team member's mail is the team's, and Mail\VendorParties answers
    for no staff vendor.
--}}

@extends('admin.layouts.admin-edit')

@section('title', $isDraft ? 'New vendor' : 'Edit vendor')

@section('edit-hint')
    <x-tssg.page-hint text="Someone you pay. Every bill, expense and payment to them gathers here, and their balance is what you still owe." />
    <div class="tssg-notice tssg-notice-warning tssg-vendor-unnamed"
         id="tssg-vendor-unnamed"
         data-draft="{{ $isDraft ? '1' : '0' }}"
         @if(!($isDraft && $hasDetails)) hidden @endif>
        <p>This vendor isn't on the list until it has a name. Unnamed vendors are discarded after {{ \TSSG\Works\Settings\Settings::draftWindow() }}.</p>
    </div>
@endsection

@section('main-content')

    <x-tssg.section title="Details" hint="The name as it reads on their bills, and how to reach them.">

        <x-tssg.field :model="$model" name="name" label="Name" placeholder="e.g. Home Depot" :required="true" />

        <div class="form-row">
            <div class="form-col">
                <x-tssg.field :model="$model" name="contact_name" label="Contact name" placeholder="Who you deal with" />
            </div>
            <div class="form-col">
                <x-tssg.field :model="$model" name="email" label="Email" type="email" placeholder="billing@example.com" />
            </div>
        </div>

        <div class="form-row">
            <div class="form-col">
                <x-tssg.field :model="$model" name="phone" label="Phone" type="tel" placeholder="(555) 555-0100" />
            </div>
            <div class="form-col">
                <x-tssg.field :model="$model" name="website" label="Website" type="url" placeholder="https://" />
            </div>
        </div>

    </x-tssg.section>

    @if($isStaff)

        <x-tssg.section title="Team member">
            <p class="tssg-vendor-staff-note">{{ $staffNote }}</p>
        </x-tssg.section>

    @else

        <x-tssg.section title="Address" hint="Where their bills come from. Printed on nothing a client sees.">
            <div class="tssg-vendor-address">
                <x-tssg.field :model="$model" name="street" label="Street" placeholder="123 Main St" />
                <x-tssg.field :model="$model" name="street_2" label="Apt, Suite, Unit" placeholder="Suite 200" />
                <div class="form-row">
                    <div class="form-col">
                        <x-tssg.field :model="$model" name="city" label="City" />
                    </div>
                    <div class="form-col">
                        <x-tssg.field :model="$model" name="state" label="State / Province" />
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-col">
                        <x-tssg.field :model="$model" name="zip" label="ZIP / Postal code" />
                    </div>
                    <div class="form-col">
                        <x-tssg.select :model="$model" name="country" label="Country"
                            :options="$countryOptions"
                            :searchable="true" />
                    </div>
                </div>
            </div>
        </x-tssg.section>

        <x-tssg.section title="Terms and tax" hint="What a new bill for this vendor starts from, and what the 1099 needs.">

            <div class="form-row">
                <div class="form-col">
                    <x-tssg.input-number :model="$model" name="terms_days" label="Terms (days)"
                        :min="0" :max="365"
                        hint="A bill is due this many days after its date. 0 is due on receipt." />
                </div>
                <div class="form-col">
                    <x-tssg.select :model="$model" name="default_account_id" label="Default category"
                        :options="$categoryOptions"
                        header="None"
                        :searchable="true"
                        hint="The category a new bill or expense for this vendor starts with." />
                </div>
            </div>

            <x-tssg.toggle-switch name="is_1099" :model="$model" label="1099 contractor"
                hint="Reported on a 1099 at year end. Needs the tax ID below." />

            @include('admin.modules.vendors.partials.vendor-tax-id')

            <x-tssg.field :model="$model" name="account_number" label="Account number"
                hint="Your account with this vendor. Printed on nothing." />

        </x-tssg.section>

    @endif

    <x-tssg.section title="Also known as" hint="Names a receipt, card or bank statement uses for this vendor. Books learns them as you confirm.">
        @include('admin.modules.vendors.partials.vendor-aliases')
    </x-tssg.section>

    <x-tssg.section title="Notes">
        <x-tssg.textarea :model="$model" name="notes" label="Notes" :rows="4"
            placeholder="Anything worth remembering about this vendor" />
    </x-tssg.section>

    <x-tssg.attachments-section :model="$model"
        title="Attachments"
        hint="A W-9, a contract. Staff only; nothing here reaches a client." />

@endsection

@section('sidebar')

    @include('admin.modules.vendors.partials.vendor-balance-panel')

    <x-tssg.sidebar-panel title="Actions" layout="actions" id="tssg-vendor-actions-panel">
        <div class="tssg-action-tier">
            <div class="tssg-action-item">
                <button type="button"
                        class="tssg-send-btn tssg-btn-primary tssg-vendor-pay-btn"
                        data-vendor-id="{{ $model->id }}"
                        @if(!$canPay) disabled @endif>
                    <span class="dashicons dashicons-money-alt"></span>
                    Record payment
                </button>
                <span class="field-hint">{{ $canPay ? $payHelp : $payHint }}</span>
            </div>
            @if($mailOffered)
                <div class="tssg-action-item">
                    <button type="button"
                            class="tssg-send-btn tssg-btn-secondary tssg-vendor-email-btn"
                            data-vendor-name="{{ $model->displayTitle() }}"
                            data-vendor-email="{{ $model->email }}">
                        <span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
                        Send Email
                    </button>
                    <span class="field-hint">Opens an email to the address above, from your mailbox.</span>
                </div>
            @endif
        </div>
        <div class="tssg-action-tier">
            @if($canArchive)
                <div class="tssg-action-item">
                    <button type="button"
                            class="tssg-send-btn tssg-btn-danger tssg-vendor-archive-btn"
                            data-vendor-id="{{ $model->id }}">
                        <span class="dashicons dashicons-archive"></span>
                        Archive
                    </button>
                    <span class="field-hint">Takes the vendor out of every picker and off the live list. Bills, payments and history stay.</span>
                </div>
            @elseif($canRestore)
                <div class="tssg-action-item">
                    <button type="button"
                            class="tssg-send-btn tssg-btn-primary tssg-vendor-restore-btn"
                            data-vendor-id="{{ $model->id }}">
                        <span class="dashicons dashicons-undo"></span>
                        Restore
                    </button>
                    <span class="field-hint">Puts the vendor back on the live list and in the pickers.</span>
                </div>
            @else
                <span class="field-hint">Name the vendor to archive it later.</span>
            @endif
        </div>
    </x-tssg.sidebar-panel>

    @unless($isDraft || $isStaff)
        <x-tssg.correspondence :record="$model" />
    @endunless

    @include('admin.modules.vendors.partials.vendor-open-bills')

    @include('admin.modules.vendors.partials.vendor-recent-payments')

    @if(!$isStaff)
        @include('admin.modules.vendors.partials.vendor-recent-expenses')
    @endif

    <x-tssg.activity-panel
        :activity="$activity"
        :model-class="$modelClass"
        :model-id="(int) $model->id" />

@endsection

@section('overlays')
    @if($isDraft)
        @include('admin.modules.vendors.partials.vendor-unnamed-modal')
    @endif
    @if($canArchive)
        @include('admin.modules.vendors.partials.vendor-archive-modal')
    @endif
    @if($canPay)
        @include('admin.modules.expenses.partials.payment-modal')
    @endif
    @if($canVoid)
        @include('admin.modules.expenses.partials.void-modal')
    @endif
@endsection
