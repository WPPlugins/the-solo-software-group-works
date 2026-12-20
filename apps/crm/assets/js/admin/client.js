// assets/js/admin/client.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Client edit page UI -- residential + commercial.
 *
 * Sections:
 *   - Sidebar Send Email and Send Text (gated by the address, its
 *     bounce mark, the phone and SMS consent, each menu delegated
 *     to TSSGNotifierDropdown)
 *   - Create proposal nav dropdown
 *   - Recipient state sync (server-computed gating attributes)
 *   - Resend verification / opt-in, and Try again beside a
 *     bounced address
 *   - Field toggle (fax, DBA)
 *   - Related companies (search, add, remove)
 *   - Status pills on email/phone field save
 *   - Title auto-update sync into sidebar
 *   - Draft notice (what the client still needs)
 *
 * Gating attributes come from the server when available:
 * client field saves and contact mutations return
 * recipient_state, the authoritative deliverability snapshot
 * after commercial routing (primary contact with company
 * fallbacks). The local attr updates in the pill builders
 * remain as a fallback for paths with no response payload.
 *
 * A draft client's page says what the client still needs before it
 * is one (ClientDraftNotice). The notice is hidden until a save
 * leaves the client a draft, is rewritten as the name and contact
 * fields are saved, and goes on the save that completes the client.
 * Which fields hold something is counted from saves that landed,
 * never from what a field shows, so an email the server refused
 * does not read as a way to reach the client.
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGModal, TSSGNotifierDropdown
 */

jQuery(function ($) {
    'use strict';

    var $sendWrap = $('#tssg-client-send-wrap');

    /**
     * SMS consent is ordered, so a text notifier is gated by rank
     * rather than by a flag: written satisfies express, express
     * does not satisfy written. Each option carries the tier its
     * own notifier needs, so a promotional text is hidden from a
     * client on service consent instead of being offered and then
     * refused by the server.
     */
    var TIER_RANK = { none: 0, express: 1, written: 2 };

    function tierRank(tier) {
        return TIER_RANK[tier] || 0;
    }

    // SIDEBAR -- Send Email and Send Text
    // ==============================================================

    // Each is one channel's menu (core's MAIL.md, decision 209), so a
    // notifier picked opens the send on that channel's step. Write a
    // new email is no notifier: it closes the menu and crm-mail.js
    // opens the email modal on the client.
    if ($sendWrap.length) {
        $.each(['email', 'text'], function (i, channel) {
            var $wrap = $('#tssg-client-' + channel + '-wrap');

            if (!$wrap.length || !$('#tssg-client-' + channel + '-dropdown').length) return;

            TSSGNotifierDropdown.init({
                wrap:      $wrap,
                btn:       $('#tssg-client-' + channel + '-btn'),
                dropdown:  $('#tssg-client-' + channel + '-dropdown'),
                search:    $('#tssg-client-' + channel + '-search'),
                list:      $('#tssg-client-' + channel + '-list'),
                optionSel: '[data-notifier-id]',
                channel:   channel,
                gate:      refreshSendMenus,
                buildPayload: function () {
                    return {
                        model_class: $('#model-class').val(),
                        model_id:    $('#model-id').val(),
                    };
                },
            });
        });

        refreshSendMenus();
    }

    // The line under a send button that says why, by its key; shown
    // where `on` holds, hidden otherwise.
    function why(key, on, text) {
        var $line = $('[data-send-why="' + key + '"]');

        if (on && text !== undefined) $line.text(text);
        $line.prop('hidden', !on);
    }

    /**
     * What each send button offers now, and the one line under it
     * that says why it is closed or what to know first. Read from
     * the panel's attributes, which every save that changes the
     * client's address, phone or consent rewrites
     * (applyRecipientState), so the buttons follow the page.
     *
     * Verification is a deliverability signal, not consent: an
     * address nobody has confirmed still takes mail, so it keeps
     * Send Email open with a caution under it. A bounced address
     * closes it: core refuses every email to it until Try again
     * clears the mark.
     */
    function refreshSendMenus() {
        var name = $sendWrap.attr('data-client-name') || 'This client';

        $sendWrap.find('[data-send-name]').text(name);

        // Email
        var hasEmail = $sendWrap.attr('data-has-email') === '1';
        var bounced  = String($sendWrap.attr('data-email-bounced') || '');
        var emailOk  = hasEmail && bounced === '';
        var $emailBtn = $('#tssg-client-email-btn');

        $('#tssg-client-email-list [data-notifier-id]').each(function () {
            $(this).data('gated', !emailOk).toggle(emailOk);
        });

        if (!$('[data-send-why="email-empty"]').length) {
            $emailBtn.prop('disabled', !emailOk);
        }

        why('email-none', !hasEmail);
        why('email-bounced', hasEmail && bounced !== '', bounced);
        why('email-unverified', emailOk && $sendWrap.attr('data-email-verified') !== '1');

        // Text
        var $textGroup = $('#tssg-client-text-group');

        if (!$textGroup.length || $textGroup.attr('data-texting-connected') !== '1') return;

        var $options = $('#tssg-client-text-list [data-notifier-id]');
        var hasPhone = $sendWrap.attr('data-has-phone') === '1';
        var held     = tierRank($sendWrap.attr('data-sms-tier'));
        var open     = 0;
        var byTier   = 0;

        $options.each(function () {
            var $opt = $(this);
            var ok   = hasPhone && held >= tierRank($opt.attr('data-notifier-tier'));

            if (!ok && hasPhone && held > 0) byTier++;

            $opt.data('gated', !ok).toggle(ok);
            if (ok) open++;
        });

        if ($options.length) {
            $('#tssg-client-text-btn').prop('disabled', open === 0);
        }

        why('text-nophone', $options.length > 0 && !hasPhone);
        why('text-noconsent', $options.length > 0 && hasPhone && held === 0);
        why('text-service', byTier > 0);
    }

    // RECIPIENT STATE -- Authoritative gating sync
    // ==============================================================

    function applyRecipientState(state) {
        if (!state || !$sendWrap.length) return;

        $sendWrap.attr('data-has-email',      state.has_email ? '1' : '0')
                 .attr('data-email-bounced',  state.email_bounced || '')
                 .attr('data-email-verified', state.email_verified ? '1' : '0')
                 .attr('data-has-phone',      state.has_phone ? '1' : '0')
                 .attr('data-sms-tier',       state.sms_consent_tier || 'none')
                 .attr('data-client-name',    state.client_name || 'this client');

        refreshSendMenus();
    }

    $(document).on('tssg:client-recipient-state', function (e, state) {
        applyRecipientState(state);
    });

    // DRAFT -- What the client still needs
    // ==============================================================

    var $draft = $('#tssg-client-draft');

    if ($draft.length && String($draft.data('draft')) === '1') {
        watchDraft();
    }

    function watchDraft() {
        var CONTACT_FIELDS = ['email', 'phone'];

        var $draftNeeds = $('#tssg-client-draft-needs');
        var phrases     = $draft.data('phrases') || {};
        var nameFields  = String($draft.data('name-fields') || '').split(' ');
        var hasContacts = parseInt($draft.data('contacts'), 10) > 0;
        var isDraft     = true;
        var held        = {};

        $.each(String($draft.data('held') || '').split(' '), function (i, field) {
            if (field) held[field] = true;
        });

        function holdsAny(fields) {
            return $.grep(fields, function (field) { return held[field] === true; }).length > 0;
        }

        function needs() {
            var list = [];

            if (!holdsAny(nameFields)) list.push('name');
            if (!holdsAny(CONTACT_FIELDS) && !hasContacts) list.push('contact');

            return list;
        }

        // A draft that needs nothing is promoted by the save that
        // got it there, so an empty list leaves the notice as it is
        // for the answer that follows.
        function showNeeds() {
            var list = needs();
            if (!list.length) return;

            $draftNeeds.text($.map(list, function (need) { return phrases[need]; }).join(' and '));
            $draft.prop('hidden', false);
        }

        // The Send panel is gated on the draft too. Core reveals it
        // on a save of the client's own that completes it; a contact
        // that completes it answers with client_draft, which core
        // does not read, so the panel is shown here either way.
        function settle() {
            isDraft = false;
            $draft.prop('hidden', true);
            $('.tssg-draft-gate[hidden]').prop('hidden', false);
        }

        function applyDraftState(state) {
            if (!isDraft || !state) return;

            hasContacts = state.contacts > 0;

            if (state.draft === false) {
                settle();
            } else {
                showNeeds();
            }
        }

        $(document).on('tssg:client-draft', function (e, state) {
            applyDraftState(state);
        });

        $(document).on('tssg:field-saved', function (e, data) {
            if (!isDraft || !data || !data.$field || !data.$field.length) return;

            var res   = data.responseData || {};
            var field = data.$field.data('field');

            // What the record holds where the save changed what was
            // typed (stored), else what was typed.
            if (field && ($.inArray(field, nameFields) !== -1 || $.inArray(field, CONTACT_FIELDS) !== -1)) {
                var kept = typeof res.stored === 'string' ? res.stored : String(data.value == null ? '' : data.value);
                held[field] = kept.trim() !== '';
            }

            if (res.client_draft) {
                applyDraftState(res.client_draft);
            } else if (res.is_draft === false) {
                settle();
            } else {
                showNeeds();
            }
        });
    }

    // SIDEBAR -- Create proposal nav dropdown
    // ==============================================================

    var $proposalBtn  = $('#tssg-create-proposal-btn');
    var $proposalDrop = $('#tssg-create-proposal-dropdown');

    if ($proposalBtn.length) {
        $proposalBtn.on('click', function (e) {
            e.stopPropagation();
            var willOpen = $proposalDrop.prop('hidden');
            $proposalDrop.prop('hidden', !willOpen);
            $proposalBtn.attr('aria-expanded', willOpen ? 'true' : 'false');
        });

        $(document).on('click', function (e) {
            if ($proposalDrop.prop('hidden')) return;
            if ($(e.target).closest('#tssg-create-proposal-dropdown').length) return;
            $proposalDrop.prop('hidden', true);
            $proposalBtn.attr('aria-expanded', 'false');
        });
    }

    // STATUS -- Update verification/consent on field save
    // ==============================================================

    $(document).on('tssg:field-saved', function (e, data) {
        if (!data || !data.$field || !data.$field.length) return;

        var field = data.field;
        var value = data.value;
        var $el   = data.$field;
        var res   = data.responseData || {};

        applyStatusHtml($el, res.status_html);
        updateSendFlags(field, $el.data('contact-field'), value);

        if (res.title !== undefined && $sendWrap.length) {
            $sendWrap.attr('data-client-name', res.title || 'this client');
        }

        if (res.recipient_state) {
            applyRecipientState(res.recipient_state);
        }

        if (res.sent_message) {
            TSSGToast.show({ message: res.sent_message });
        }
    });

    // Fallback: catch clears that the save event misses
    $(document).on('blur', '[data-field="email"], [data-field="phone"]', function () {
        var $el   = $(this);
        var field = $el.data('field');
        var value = String($el.val() || '').trim();

        if (value !== '') return;

        var $wrap = $el.closest('.field-with-status');
        if (!$wrap.length) return;

        $wrap.find('.contact-status').remove();

        if (!$sendWrap.length) return;

        if (field === 'email') {
            $sendWrap.attr('data-has-email', '0').attr('data-email-verified', '0');
        }
        if (field === 'phone') {
            $sendWrap.attr('data-has-phone', '0');
        }

        refreshSendMenus();
    });

    $(document).on('blur', '[data-contact-field="email"], [data-contact-field="phone"]', function () {
        var value = String($(this).val() || '').trim();
        if (value !== '') return;
        $(this).closest('.field-with-status').find('.contact-status').remove();
    });

    // -- Status rows

    // The order an address's rows stand in under its field.
    var ROW_ORDER = ['email', 'envelope', 'marketing', 'sms'];

    /**
     * Swap in the rows the server rendered for this save.
     *
     * The rows come from the ContactStatus component so the labels,
     * classes, and the send-versus-resend rule live in exactly one
     * place. An empty string means the channel no longer applies,
     * e.g. the address was cleared, so the row is removed. The field's
     * groups are found before any row is swapped, since the element
     * pressed may be inside the first row replaced (Try again).
     */
    function applyStatusHtml($el, statusHtml) {
        if (!statusHtml) return;

        var wraps = {
            email: $el.closest('.field-with-status[data-status-type="email"]'),
            phone: $el.closest('.field-with-status[data-status-type="phone"]')
        };

        $.each(statusHtml, function (channel, html) {
            var $wrap = wraps[channel === 'sms' ? 'phone' : 'email'];
            if (!$wrap.length) return;

            var $existing = $wrap.find('.contact-status[data-channel="' + channel + '"]');

            if (!html) {
                $existing.remove();
                return;
            }

            if ($existing.length) {
                $existing.replaceWith(html);
            } else {
                placeRow($wrap, channel, html);
            }
        });
    }

    /**
     * A row new to its field goes after the rows that come before it,
     * so an envelope that arrives stands under the email row and not
     * after the marketing row.
     */
    function placeRow($wrap, channel, html) {
        var at = ROW_ORDER.indexOf(channel);
        var $after = $();
        var $before = $();

        $wrap.find('.contact-status').each(function () {
            var i = ROW_ORDER.indexOf(String($(this).attr('data-channel') || ''));
            if (i > -1 && i < at) $after = $(this);
            if (i > at && !$before.length) $before = $(this);
        });

        if ($after.length) {
            $after.after(html);
        } else if ($before.length) {
            $before.before(html);
        } else {
            $wrap.append(html);
        }
    }

    /**
     * Send-panel gating reads presence, not verification state, so it
     * can settle from the field value without waiting on the server.
     */
    function updateSendFlags(field, contactField, value) {
        if (contactField || !$sendWrap.length) return;

        var hasValue = String(value == null ? '' : value).trim() !== '' ? '1' : '0';

        if (field === 'email') {
            $sendWrap.attr('data-has-email', hasValue)
                     .attr('data-email-verified', '0');
        }
        if (field === 'phone') {
            $sendWrap.attr('data-has-phone', hasValue);
        }

        refreshSendMenus();
    }

    // RESEND -- Email verification, SMS opt-in, Try again
    // ==============================================================

    $(document).on('click', '.status-action', function (e) {
        e.preventDefault();
        var $link = $(this);
        var type  = $link.data('resend-type');

        var confirmTypes = {
            sms_optin: {
                title:   'Send Opt-In Request',
                message: 'Send a service text opt-in request email to this'
                       + ' recipient? They will get a personalized link to'
                       + ' confirm consent for appointment, invoice, and'
                       + ' service messages.',
            },
            sms_marketing_optin: {
                title:   'Send Promo Opt-In Request',
                message: 'Send a promotional text opt-in request email to this'
                       + ' recipient? They already get service texts. This asks'
                       + ' separately for offers and news, which needs its own'
                       + ' written consent.',
            },
            marketing_optin: {
                title:   'Send Marketing Opt-In Request',
                message: 'Send a marketing opt-in confirmation email to this client?'
                       + ' They will get a personalized link to confirm their subscription.',
            },
        };

        var c = confirmTypes[type];
        if (c) {
            TSSGAjax.confirmThen({
                title:        c.title,
                message:      c.message,
                confirmLabel: 'Send',
                confirmClass: 'tssg-modal-btn-primary',
            }, function () { doResend($link); });
            return;
        }

        doResend($link);
    });

    function doResend($link) {
        var type       = $link.data('resend-type');
        var contactId  = $link.data('contact-id') || null;
        var modelId    = $('#model-id').val();
        var modelClass = $('#model-class').val();
        if (!modelId || !modelClass || !type) return;

        var origText = $link.text();
        window.TSSGAjax.busyLabel($link, 'Working...').css('pointer-events', 'none');

        var payload = { model_class: modelClass, model_id: modelId, type: type };
        if (contactId) payload.contact_id = contactId;

        TSSGAjax.post('tssg_resend_verification', payload, { silentFail: true })
            .done(function (res) {
                // Try again sends nothing. The rows the server
                // answers say what the address is with its mark gone.
                if (res && res.status_html) {
                    applyStatusHtml($link, res.status_html);
                    applyRecipientState(res.recipient_state);
                    TSSGToast.show({ message: res.message });
                    return;
                }

                $link.text('Sent!').addClass('resend-sent');

                if (res && res.sent_message) {
                    TSSGToast.show({ message: res.sent_message });
                }

                setTimeout(function () { restoreLink($link, origText); }, 3000);
            })
            .fail(function (res) {
                $link.text('Failed').addClass('resend-failed');
                if (res) {
                    TSSGModal.alert({
                        title:   'Action Failed',
                        message: TSSGAjax.message(res, 'Failed'),
                    });
                }
                setTimeout(function () { restoreLink($link, origText); }, 3000);
            });
    }

    function restoreLink($link, text) {
        $link.text(text)
            .removeClass('resend-sent resend-failed')
            .css('pointer-events', '');
    }

    // FIELD TOGGLE -- Reveal optional fields (fax, DBA)
    // ==============================================================

    $(document).on('click', '.field-toggle-link', function (e) {
        e.preventDefault();
        var $wrap = $(this).closest('.field-toggle-wrap');
        $wrap.addClass('is-open');
        $wrap.find('input').focus();
    });

    // RELATED COMPANIES -- Search, add, remove
    // ==============================================================

    var $form        = $('#related-company-form');
    var $searchInput = $('#related-company-search');
    var $results     = $('#related-company-results');
    var $typeSelect  = $('#related-company-type');
    var $addBtn      = $('#related-company-add-btn');
    var $cancelBtn   = $('#related-company-cancel-btn');
    var $list        = $('#related-companies-list');
    var $toggleLink  = $('#add-related-company-btn');
    var $emptyMsg    = $('#related-empty-msg');

    var selectedCompany = null;
    var searchTimer     = null;

    if ($toggleLink.length) {
        $toggleLink.on('click', function (e) {
            e.preventDefault();
            $form.slideDown(150);
            $toggleLink.hide();
            $searchInput.focus();
        });

        $cancelBtn.on('click', resetForm);

        $searchInput.on('input', function () {
            var term = String($(this).val() || '').trim();
            clearTimeout(searchTimer);

            if (term.length < 2) {
                $results.prop('hidden', true).empty();
                clearSelection();
                return;
            }

            searchTimer = setTimeout(function () {
                TSSGAjax.post('tssg_company_relation', {
                    action_type: 'search',
                    term:        term,
                    exclude_id:  $('#model-id').val(),
                }, { silentFail: true }).done(function (d) {
                    var items = d.results || [];
                    $results.empty();

                    if (!items.length) {
                        $results.append(
                            $('<div class="related-search-empty">No companies found</div>')
                        );
                        $results.prop('hidden', false);
                        return;
                    }

                    items.forEach(function (item) {
                        $results.append(
                            $('<div class="related-search-item"></div>')
                                .attr('data-id', item.id)
                                .text(item.title)
                        );
                    });
                    $results.prop('hidden', false);
                });
            }, 300);
        });

        $(document).on('click', '.related-search-item', function () {
            var $item = $(this);
            selectedCompany = { id: $item.data('id'), title: $item.text() };
            $searchInput.val(selectedCompany.title);
            $results.prop('hidden', true).empty();
            $addBtn.prop('disabled', false);
        });

        $(document).on('click', function (e) {
            if (!$(e.target).closest('.related-company-search-wrap').length) {
                $results.prop('hidden', true);
            }
        });

        $addBtn.on('click', function () {
            if (!selectedCompany) return;
            window.TSSGAjax.busyLabel($addBtn.prop('disabled', true), 'Adding...');

            TSSGAjax.post('tssg_company_relation', {
                action_type:       'add',
                client_id:         $('#model-id').val(),
                related_client_id: selectedCompany.id,
                relation_type:     $typeSelect.val(),
            }, {
                errorFallback: 'Failed to add relationship.',
            }).done(function (d) {
                var editUrl = TSSGAjax.ajaxUrl().replace(
                    'admin-ajax.php',
                    'admin.php?page=tssg-client-commercial&id=' + d.related_client_id
                );

                $emptyMsg.remove();

                var $row = $('<div class="related-company-row"></div>')
                    .attr('data-relation-id', d.relation_id);
                $row.append(
                    $('<a class="related-company-name"></a>')
                        .attr('href', editUrl).text(d.related_title)
                );
                $row.append(
                    $('<span class="related-company-type"></span>').text(d.type_label)
                );
                $row.append(
                    $('<button type="button" class="related-company-remove"></button>')
                        .attr('data-relation-id', d.relation_id)
                        .attr('title', 'Remove relationship')
                        .append('<span class="dashicons dashicons-no-alt"></span>')
                );

                $list.append($row);
                resetForm();
            }).always(function () {
                $addBtn.text('Add');
            });
        });

        $(document).on('click', '.related-company-remove', function () {
            var $btn       = $(this);
            var relationId = $btn.data('relation-id');
            var $row       = $btn.closest('.related-company-row');

            $row.fadeOut(150, function () {
                $row.remove();
                if (!$list.find('.related-company-row').length) {
                    $list.append(
                        $('<p class="related-company-empty" id="related-empty-msg">No related companies yet</p>')
                    );
                }
            });

            TSSGAjax.post('tssg_company_relation', {
                action_type: 'remove',
                relation_id: relationId,
            }, { silentFail: true });
        });
    }

    function resetForm() {
        selectedCompany = null;
        $searchInput.val('');
        $results.prop('hidden', true).empty();
        $typeSelect.val('parent');
        $addBtn.prop('disabled', true).text('Add');
        $form.slideUp(150, function () { $toggleLink.show(); });
    }

    function clearSelection() {
        selectedCompany = null;
        $addBtn.prop('disabled', true);
    }
});
