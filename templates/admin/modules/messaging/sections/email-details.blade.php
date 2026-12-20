<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/messaging/sections/email-details.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Variables from AbstractNotifierEditController::afterModelLoaded()
    and EmailEditController::channelViewData():
      $model          (EmailMessage)
      $mergeTags      (array) grouped tag definitions
      $missingTags    (array) missing required tag names
      $stockTemplate  (array|null) stock template data
      $categories     (array) category options
      $slugEvent      (string|null) event description
      $channelEnabled (bool) email credentials OK
      $footerLocked   (bool) footer is mandatory on this notifier
      $footerHint     (string) what the footer does here
--}}

<x-tssg.section title="Email Notifier">

    <p class="tssg-page-description">
        Configure the content sent when this notifier
        triggers. Insert field puts in a detail such as a name or
        a total, filled in when the email is sent.
    </p>

    {{-- The writing half of the spam guide it replaced; the sending
         half is the checkup's (MAIL.md, Part 20) --}}
    <p class="tssg-page-description">
        Plain emails reach the inbox most often: few pictures, few
        links and no subject in capitals. Send Test shows how one
        arrives in a real inbox.
    </p>

    @if(!empty($missingTags))
        <div class="tssg-notice tssg-notice-warning">
            Missing required tags:
            <strong>
                {{ implode(', ', array_map(
                    fn($t) => '{' . $t . '}',
                    $missingTags
                )) }}
            </strong>
            -- stock version will be used at
            send time until these are added.
        </div>
    @endif

    {{-- Title --}}
    <x-tssg.field
        :model="$model"
        name="title"
        label="Title"
        placeholder="e.g. Invoice Sent Notification"
        :required="true"
    />

    {{-- Subject --}}
    <x-tssg.field
        :model="$model"
        name="subject"
        label="Subject Line"
        placeholder="e.g. Your invoice {invoice_number} is ready"
    />

    {{-- Body: the email editor (Write, HTML, Preview) --}}
    <x-tssg.email-editor
        :model="$model"
        :tags="$mergeTags"
        :category="(string) ($model->category ?? '')"
    >
        <x-slot:after>
            <div class="tssg-footer-toggle">
                @if($footerLocked)
                    <div class="field">
                        <label><strong>Include email footer</strong></label>
                        <span class="field-value-display">Always on</span>
                        <span class="field-hint">{{ $footerHint }}</span>
                    </div>
                @else
                    <x-tssg.checkbox
                        :model="$model"
                        name="include_footer"
                        label="Include email footer"
                        :hint="$footerHint"
                    />
                @endif
            </div>
        </x-slot:after>
    </x-tssg.email-editor>

    @include('admin.modules.messaging.partials.merge-tag-overlays')

    {{-- Trigger activation --}}
    <x-tssg.trigger-active
        :model="$model"
        :slug-event="$slugEvent ?? null"
        :channel-enabled="$channelEnabled ?? true"
    />

    {{-- Category --}}
    @if($model->isSystem())
        <div class="field">
            <label><strong>Category</strong></label>
            <span class="field-value-display">
                {{ $model::categoryLabel((string) ($model->category ?? '')) }}
            </span>
        </div>
    @else
        <x-tssg.select
            :model="$model"
            name="category"
            label="Category"
            header="Select Category"
            :options="$categories"
            :creatable="true"
            hint="Organize notifiers for easy filtering"
        />
    @endif

</x-tssg.section>
