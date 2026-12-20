<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/contact-block.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="contact-block {{ $isPrimary ? 'is-primary' : '' }}"
     id="{{ $blockId }}"
     data-contact-id="{{ $contact->id }}"
     data-is-primary="{{ $isPrimary ? '1' : '0' }}">

    {{-- Header. A click anywhere but its buttons opens or folds the
         block; from a keyboard the label is that control, and says
         whether the block is open (contact-block.js). --}}
    <div class="contact-block__header" data-toggle="{{ $blockId }}-body">

        <div class="contact-block__header-left">
            <button type="button"
                    class="contact-block__star {{ $isPrimary ? 'is-active' : '' }}"
                    data-contact-id="{{ $contact->id }}"
                    title="{{ $isPrimary ? 'Primary contact' : 'Set as primary contact' }}">
                <span class="dashicons {{ $isPrimary ? 'dashicons-star-filled' : 'dashicons-star-empty' }}"></span>
            </button>

            <span class="contact-block__chevron {{ $collapsed ? '' : 'is-open' }}"
                  aria-hidden="true">
                <span class="dashicons dashicons-arrow-right-alt2"></span>
            </span>
            <span class="contact-block__label"
                  role="button"
                  tabindex="0"
                  aria-expanded="{{ $collapsed ? 'false' : 'true' }}"
                  aria-controls="{{ $blockId }}-body">{{ $label }}</span>
        </div>

        <div class="contact-block__header-right">
            @if($canDelete)
                <button type="button"
                        class="contact-block__delete"
                        data-contact-id="{{ $contact->id }}"
                        title="Remove contact">
                    <span class="dashicons dashicons-trash"></span>
                </button>
            @endif
        </div>
    </div>

    {{-- Collapsible body --}}
    <div class="contact-block__body {{ $collapsed ? 'is-collapsed' : '' }}"
         id="{{ $blockId }}-body">

        @if($isPrimary)
            <p class="field-hint contact-block__primary-hint">
                Proposals, invoices, and reminders are sent to the primary contact's
                email and phone.
            </p>
        @endif

        <div class="contact-block__fields">

            {{-- Name row --}}
            <div class="form-row">
                <div class="form-col">
                    <div class="field">
                        <label class="field-label">First Name</label>
                        <input type="text"
                               data-contact-field="first_name"
                               data-contact-id="{{ $contact->id }}"
                               value="{{ $contact->first_name ?? '' }}"
                               placeholder="Jane"
                               class="widefat autosave-field">
                    </div>
                </div>
                <div class="form-col">
                    <div class="field">
                        <label class="field-label">Last Name</label>
                        <input type="text"
                               data-contact-field="last_name"
                               data-contact-id="{{ $contact->id }}"
                               value="{{ $contact->last_name ?? '' }}"
                               placeholder="Doe"
                               class="widefat autosave-field">
                    </div>
                </div>
            </div>

            {{-- Title --}}
            <div class="field">
                <label class="field-label">Title</label>
                <input type="text"
                       data-contact-field="title"
                       data-contact-id="{{ $contact->id }}"
                       value="{{ $contact->title ?? '' }}"
                       placeholder="Office Manager"
                       class="widefat autosave-field">
            </div>

            {{-- Email + status --}}
            <div class="field-with-status" data-status-type="email" data-contact-id="{{ $contact->id }}">
                <div class="field">
                    <label class="field-label">Email</label>
                    <input type="email"
                           data-contact-field="email"
                           data-contact-id="{{ $contact->id }}"
                           value="{{ $contact->email ?? '' }}"
                           placeholder="jane@company.com"
                           class="widefat autosave-field">
                </div>
                <x-tssg.contact-status channel="email"
                    :record="$contact"
                    :is-draft="!$hasIdentity()"
                    :contact-id="$contact->id" />
                <x-tssg.record-send-email :record="$contact" variant="envelope" />
                <x-tssg.contact-status channel="marketing"
                    :record="$contact"
                    :is-draft="!$hasIdentity()"
                    :contact-id="$contact->id" />
            </div>

            {{-- Phone + status --}}
            <div class="field-with-status" data-status-type="phone" data-contact-id="{{ $contact->id }}">
                <div class="field">
                    <label class="field-label">Phone</label>
                    <input type="tel"
                           data-contact-field="phone"
                           data-contact-id="{{ $contact->id }}"
                           value="{{ $contact->phone ?? '' }}"
                           placeholder="(555) 123-4567"
                           data-format="phone"
                           class="widefat autosave-field">
                </div>
                <x-tssg.contact-status channel="sms"
                    :record="$contact"
                    :is-draft="!$hasIdentity()"
                    :contact-id="$contact->id" />
            </div>

            {{-- Fax (toggle) --}}
            <div class="field-toggle-wrap {{ ($contact->fax ?? '') !== '' ? 'is-open' : '' }}">
                <a href="#" class="field-toggle-link"><x-tssg.icon name="plus" />Add Fax</a>
                <div class="field-toggle-field">
                    <div class="field">
                        <label class="field-label">Fax</label>
                        <input type="tel"
                               data-contact-field="fax"
                               data-contact-id="{{ $contact->id }}"
                               value="{{ $contact->fax ?? '' }}"
                               placeholder="(555) 123-4568"
                               data-format="phone"
                               class="widefat autosave-field">
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
