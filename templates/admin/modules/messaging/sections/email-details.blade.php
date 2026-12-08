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
        triggers. Use <code>{fields}</code> to insert
        dynamic data that gets replaced at send time.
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

    {{-- Body HTML with tabbed editor --}}
    <div class="tssg-message-editor-wrap"
         data-category="{{ $model->category ?? '' }}">
        <div class="tssg-editor-header">
            <label class="field-label">
                <strong>Body</strong>
            </label>

            <div class="tssg-editor-tabs">
                <button type="button"
                        class="tssg-editor-tab is-active"
                        data-tab="raw">
                    Raw HTML
                </button>
                <button type="button"
                        class="tssg-editor-tab"
                        data-tab="preview">
                    Preview
                </button>
            </div>
        </div>

        {{-- Raw tab --}}
        <div class="tssg-editor-pane is-active"
             data-pane="raw">

            <div class="tssg-editor-toolbar">
                <x-tssg.merge-tag-picker
                    :tags="$mergeTags"
                    target="body_html"
                />
            </div>

            <x-tssg.textarea
                :model="$model"
                name="body_html"
                label=""
                placeholder="Write your email body here.
Use {tags} for dynamic content."
                :rows="12"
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
            </x-tssg.textarea>

            {{-- Tag context warning (populated by merge-tag-insert.js) --}}
            <div class="tssg-tag-context-warn"
                 id="tssg-tag-context-warn"
                 hidden>
            </div>
        </div>

        {{-- Preview tab --}}
        <div class="tssg-editor-pane"
             data-pane="preview"
             hidden>

            <div class="tssg-email-preview"
                 id="tssg-email-preview">
                <p class="tssg-preview-empty">
                    No content to preview yet.
                </p>
            </div>
        </div>
    </div>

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
