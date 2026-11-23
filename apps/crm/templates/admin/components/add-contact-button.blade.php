<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/add-contact-button.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@if($canAdd)
    <div class="add-contact-wrap">
        <a href="#"
           class="add-contact-link"
           data-client-id="{{ $clientId }}"
           id="add-contact-btn">
            <x-tssg.icon name="plus" />Add Contact
        </a>
    </div>

    {{-- Hidden template for JS contact block injection.
         JS clones the content and replaces placeholders:
           __CONTACT_ID__  → real DB contact ID
           __BLOCK_ID__    → contact-block-{id}
    --}}
    <template id="contact-block-template">
        <div class="contact-block"
             id="__BLOCK_ID__"
             data-contact-id="__CONTACT_ID__"
             data-is-primary="0">

            <div class="contact-block__header" data-toggle="__BLOCK_ID__-body">
                <div class="contact-block__header-left">
                    <button type="button"
                            class="contact-block__star"
                            data-contact-id="__CONTACT_ID__"
                            title="Set as primary contact">
                        <span class="dashicons dashicons-star-empty"></span>
                    </button>
                    <span class="contact-block__chevron is-open" aria-hidden="true">
                        <span class="dashicons dashicons-arrow-right-alt2"></span>
                    </span>
                    <span class="contact-block__label"
                          role="button"
                          tabindex="0"
                          aria-expanded="true"
                          aria-controls="__BLOCK_ID__-body">Contact</span>
                </div>
                <div class="contact-block__header-right">
                    <button type="button"
                            class="contact-block__delete"
                            data-contact-id="__CONTACT_ID__"
                            title="Remove contact">
                        <span class="dashicons dashicons-trash"></span>
                    </button>
                </div>
            </div>

            <div class="contact-block__body" id="__BLOCK_ID__-body">
                <div class="contact-block__fields">

                    {{-- Name row --}}
                    <div class="form-row">
                        <div class="form-col">
                            <div class="field">
                                <label class="field-label">First Name</label>
                                <input type="text"
                                       data-contact-field="first_name"
                                       data-contact-id="__CONTACT_ID__"
                                       placeholder="Jane"
                                       class="widefat autosave-field">
                            </div>
                        </div>
                        <div class="form-col">
                            <div class="field">
                                <label class="field-label">Last Name</label>
                                <input type="text"
                                       data-contact-field="last_name"
                                       data-contact-id="__CONTACT_ID__"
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
                               data-contact-id="__CONTACT_ID__"
                               placeholder="Office Manager"
                               class="widefat autosave-field">
                    </div>

                    {{-- Email + status --}}
                    <div class="field-with-status"
                         data-status-type="email"
                         data-contact-id="__CONTACT_ID__">
                        <div class="field">
                            <label class="field-label">Email</label>
                            <input type="email"
                                   data-contact-field="email"
                                   data-contact-id="__CONTACT_ID__"
                                   placeholder="jane@company.com"
                                   class="widefat autosave-field">
                        </div>
                    </div>

                    {{-- Phone + status --}}
                    <div class="field-with-status"
                         data-status-type="phone"
                         data-contact-id="__CONTACT_ID__">
                        <div class="field">
                            <label class="field-label">Phone</label>
                            <input type="tel"
                                   data-contact-field="phone"
                                   data-contact-id="__CONTACT_ID__"
                                   placeholder="(555) 123-4567"
                                   data-format="phone"
                                   class="widefat autosave-field">
                        </div>
                    </div>

                    {{-- Fax (toggle) --}}
                    <div class="field-toggle-wrap">
                        <a href="#" class="field-toggle-link"><x-tssg.icon name="plus" />Add Fax</a>
                        <div class="field-toggle-field">
                            <div class="field">
                                <label class="field-label">Fax</label>
                                <input type="tel"
                                       data-contact-field="fax"
                                       data-contact-id="__CONTACT_ID__"
                                       placeholder="(555) 123-4568"
                                       data-format="phone"
                                       class="widefat autosave-field">
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </template>
@endif
