<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/item/item-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The item page (CRM_V2.md, section 12). Every field autosaves
    through model-save.js against Item::editableFields(). A new item
    is a draft until it has a name: the warning shows once a detail
    has been saved without one (item.js), and a name another live
    item holds is refused under the Name field. The sidebar's panels
    after Activity are other apps' (Books draws the account an item
    posts to), added by the layout.

    Variables from ItemEditController::afterModelLoaded():
      $isDraft, $hasDetails, $kindOptions, $rateBasisOptions,
      $lastUsed, $activity
--}}

@extends('admin.layouts.admin-edit')

@section('title', $isDraft ? 'New Item' : 'Edit Item')

@section('edit-hint')
    <x-tssg.page-hint text="Something you sell. Pick it on a line of an invoice, a proposal or a preset and the line starts from what is here. The line stays yours to change." />
    <div class="tssg-notice tssg-notice-warning"
         id="tssg-item-unnamed"
         data-draft="{{ $isDraft ? '1' : '0' }}"
         @if(!($isDraft && $hasDetails)) hidden @endif>
        <p>This item isn't in the Library until it has a name. Unnamed items are discarded after {{ \TSSG\Works\Settings\Settings::draftWindow() }}.</p>
    </div>
@endsection

@section('main-content')

    <x-tssg.section title="Item" hint="The name is what the picker shows and what a line picked from this item is titled.">

        <x-tssg.field :model="$model" name="name" label="Name" placeholder="e.g. Lawn Mowing" :required="true" />

        <x-tssg.textarea :model="$model" name="description" label="Description"
            :rows="3"
            placeholder="What a line picked from this item says under its title" />

        <x-tssg.segmented-toggle :model="$model" name="kind" label="Kind"
            :options="$kindOptions"
            :allow-clear="false" />

    </x-tssg.section>

    <x-tssg.section title="Price" hint="Where a line picked from this item starts. Changing it here moves no line already written.">

        <div class="form-row">
            <div class="form-col">
                <x-tssg.amount-field :model="$model" name="default_rate" fixed="flat" label="Rate"
                    hint="Leave it empty for something priced on the day." />
            </div>
            <div class="form-col">
                <x-tssg.field :model="$model" name="unit" label="Unit" placeholder="hour, visit, sq ft"
                    hint="What the rate is for. It reads beside the rate; a line has no unit of its own." />
            </div>
        </div>

        <x-tssg.segmented-toggle :model="$model" name="rate_basis" label="Rate basis"
            :options="$rateBasisOptions"
            :allow-clear="false"
            hint="How the rate bills on a service plan. Flat everywhere else." />

        <x-tssg.toggle-switch name="taxable" :model="$model" label="Taxable"
            hint="Whether a line picked from this item starts taxable. The line's own switch decides." />

    </x-tssg.section>

    <x-tssg.section title="Availability">

        <x-tssg.toggle-switch name="active" :model="$model" label="Active"
            hint="An inactive item leaves the picker. Lines that already name it stay as they are." />

    </x-tssg.section>

@endsection

@section('sidebar')

    {{-- Drawn for a draft too, hidden: core's model-save.js shows a
         tssg-draft-gate on the save that gives the item its name. --}}
    <div class="tssg-draft-gate" @if($isDraft) hidden @endif>
        <x-tssg.sidebar-panel title="Info">
            <div class="tssg-info-grid">
                <x-tssg.info-item label="Last used" :value="$lastUsed" />
                <x-tssg.info-item label="Created" :value="$model->created_at" type="date" />
            </div>
        </x-tssg.sidebar-panel>
    </div>

    <x-tssg.activity-panel
        :activity="$activity"
        :model-class="$modelClass"
        :model-id="(int) $model->id" />

@endsection
