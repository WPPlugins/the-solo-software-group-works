// assets/js/admin/mailboxes.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The business's mailboxes wherever a page draws them (MAIL.md, Parts
 * 10 and 20). Every press is a request to MailboxHandler, and every
 * answer that changes what a page shows carries the part drawn again
 * by the server, which is put back whole: which mailbox is the default
 * or the main one, and what each row offers, are never worked out here.
 *
 * Handles:
 *   - Settings > Mail: the default on top and, below it, the other
 *     mailboxes (free edition) or the Mailboxes card (paid), with Make
 *     default (tssg_mailbox_automatic) and Disconnect
 *     (tssg_mailbox_disconnect), each answering the top and the part
 *     below as they stand. The top carries the sender's fields, the
 *     Backup From address under the Reply-To while a mailbox is the
 *     default and the From address over it while none is, so they come
 *     back with it. So does the line under the hourly limit. Where the
 *     default changed, the checkup
 *     was read against the one before (tssg:mail-changed,
 *     mail-checkup.js). Reading's Try again posts tssg_mailbox_read
 *     (MailReadingHandler), which answers the same way.
 *   - the new-teammate option, on the Mailboxes card and the wizard's
 *     Your team step (tssg_mailbox_teammates)
 *   - the Mailboxes list: a row's Make default, Make main and
 *     Disconnect, posted from=mailboxes, which answers the rows; the
 *     search, which narrows the rows in place; and Add a mailbox
 *     pressed as the page loads where the address ends in #set-up (the
 *     Mail page's Add a mailbox)
 *   - a mailbox's page: its fields, saved as they change
 *     (tssg_mailbox_save); members (tssg_mailbox_member); Reassign and
 *     Take over, behind the WordPress password (TSSGReauth.guard()),
 *     a take over going on to the Mail page with the mailbox open; and
 *     the sidebar's Make default, Make main, Change password and
 *     Disconnect
 *   - phone setup (x-tssg.mail-phone-setup): New password for a phone,
 *     shown once and gone with Done, and a password typed back
 *   - each person's email (partials.team-email): Add their email
 *     (tssg_mailbox_add_email) and Change password (tssg_mailbox_cut_off)
 *   - the Set up work email sheet: Make a new one (tssg_mailbox_work),
 *     or one the host already has or one elsewhere, whose servers are
 *     tried one request each (tssg_mailbox_servers, tssg_mailbox_connect)
 *     as Mail setup tries them. A certificate in another name is
 *     confirmed by the Works Admin (tssg_mailbox_confirm for a mailbox
 *     just made). The row it was opened from is drawn again.
 *
 * Requires: jQuery, TSSGAjax, TSSGModal, TSSGToast, TSSGReauth,
 * TSSGSheet, TSSGSave where loaded. Nonces come from the global
 * tssgNonces map.
 */

(function (window, $) {
    'use strict';

    var Ajax = window.TSSGAjax;

    // -- Shared

    function toast(message) {
        if (window.TSSGToast && message) window.TSSGToast.show({ message: message });
    }

    function guarded(fn) {
        return window.TSSGReauth ? window.TSSGReauth.guard(fn) : fn();
    }

    function say($el, text) {
        $el.text(text || '').prop('hidden', !text);
    }

    function alertOf(title, res, fallback) {
        if (window.TSSGModal) window.TSSGModal.alert({ title: title, message: Ajax.message(res, fallback) });
    }

    /**
     * The green dot that says a change was kept, as every setting's
     * autosave says it: beside the field's label where it has one,
     * otherwise in the status spot the group carries.
     */
    function saved($field) {
        if (window.TSSGSave && $field.attr('id') && $('label[for="' + $field.attr('id') + '"]').length) {
            window.TSSGSave.showSavedFlash($field);
            return;
        }

        var $dot = $('<span class="save-dot is-visible" aria-hidden="true"></span>');

        $field.find('.save-dot').remove();
        $field.append($dot);

        setTimeout(function () {
            $dot.removeClass('is-visible').addClass('is-fading');
            setTimeout(function () { $dot.remove(); }, 300);
        }, 1500);
    }

    /**
     * Disconnect, asked first, for the top of the Mail tab, a row of a
     * list or a mailbox's page. Works forgets the password, and the
     * mailbox stays at the host. Only the default's question says where
     * the emails go next: the others leave the default as it was.
     */
    function disconnect($mailbox, extra) {
        var address = String($mailbox.data('address') || 'this mailbox');
        var after   = $mailbox.is('[data-mail-default]')
            ? ' Emails go by this website\'s own mailer until another mailbox is the default.'
            : '';

        return Ajax.confirmPost(
            {
                title:        'Disconnect ' + address + '?',
                message:      'Works forgets its password and stops sending through it. Nothing changes at your host: the mailbox and its mail stay where they are.' + after,
                confirmLabel: 'Disconnect',
                confirmClass: 'tssg-modal-btn-warning'
            },
            'tssg_mailbox_disconnect',
            $.extend({ id: $mailbox.data('mailbox') }, extra || {})
        );
    }

    /**
     * Change password: asked first, then behind the WordPress password.
     * A new password nobody is shown signs every phone out, and Works
     * keeps reading the mailbox.
     */
    function cutOff($button, id, address) {
        Ajax.confirmThen(
            {
                title:        'Change the password of ' + address + '?',
                message:      'Works sets a new password and shows it to nobody. Every phone and mail app that has the old one is signed out. Works goes on reading the mailbox.',
                confirmLabel: 'Change password',
                confirmClass: 'tssg-modal-btn-warning'
            },
            function () {
                Ajax.withBusy($button, 'Changing...', function () {
                    return guarded(function () {
                        return Ajax.post('tssg_mailbox_cut_off', { id: id }, { silentFail: true });
                    }).done(function (data) {
                        if (data.changed) {
                            toast(data.message);
                        } else if (window.TSSGModal) {
                            window.TSSGModal.alert({ title: 'Not changed', message: String(data.error || '') });
                        }
                    }).fail(function (res, status) {
                        if (status !== 'cancelled') alertOf('Not changed', res, 'The password could not be changed. Try again.');
                    });
                });
            }
        );
    }

    // -- Settings > Mail

    (function () {
        // The tab around the two parts this redraws, which stays put.
        var $tab = $('#tssg-mail-default').parent();
        if (!$tab.length) return;

        /**
         * The top comes back whole, the sender's fields with it, the
         * From address where the default puts it (MAIL.md, decision
         * 190); the settings save's listeners are delegated, so the
         * fields drawn again save as the first did.
         */
        function redraw(data) {
            var automatic = String(data.automatic || '');
            var capNote   = String(data.cap_note || '');
            var before    = String($('#tssg-mail-default').attr('data-address') || '');

            $('#tssg-mail-default').replaceWith(data.top);
            $('#tssg-mail-mailboxes').replaceWith(data.others);

            $('[data-mail-cap-note]').text(capNote).prop('hidden', capNote === '');

            if (automatic !== before) $(document).trigger('tssg:mail-changed');

            toast(data.message);
        }

        // The default's section, or a row of the list.
        function mailboxOf(control) {
            return $(control).closest('[data-mailbox]');
        }

        $tab.on('click', '[data-mailbox-automatic]', function () {
            var $button = $(this);

            Ajax.withBusy($button, 'Saving...', function () {
                return Ajax.post('tssg_mailbox_automatic', { id: mailboxOf($button).data('mailbox') }).done(redraw);
            });
        });

        // The try is made while the person waits, so the button says so.
        $tab.on('click', '[data-mailbox-read]', function () {
            var $button = $(this);

            Ajax.withBusy($button, 'Trying...', function () {
                return Ajax.post('tssg_mailbox_read', { id: mailboxOf($button).data('mailbox') }).done(redraw);
            });
        });

        $tab.on('click', '[data-mailbox-disconnect]', function () {
            disconnect(mailboxOf(this)).done(redraw);
        });
    }());

    // -- Work email for new teammates

    // The roles ticked and the pattern are one setting, saved whole.
    $(document).on('change', '[data-mail-teammates-role], [data-mail-teammates-pattern]', function () {
        var $option = $(this).closest('[data-mail-teammates]');
        var roles   = $option.find('[data-mail-teammates-role]:checked').map(function () { return this.value; }).get();
        var pattern = String($option.find('[data-mail-teammates-pattern]:checked').val() || 'first');

        Ajax.post('tssg_mailbox_teammates', { roles: roles, pattern: pattern }).done(function () {
            saved($option.find('[data-mail-teammates-status]'));
        });
    });

    // -- The Mailboxes list

    (function () {
        var $page = $('[data-mailboxes-page]');
        if (!$page.length) return;

        var $search = $page.find('#tssg-mailboxes-search');

        /**
         * The search narrows the rows in place (MAIL.md, decision 191):
         * the list is one page, read whole, so every word typed has to
         * be in a row's data-search, its address, name and whose. The
         * count over the list and the line that says nothing matched
         * follow, and the clear button and Escape empty the box, as on
         * every list.
         */
        function narrow() {
            var term  = String($search.val() || '').trim();
            var words = term.toLowerCase().split(/\s+/).filter(Boolean);
            var $rows = $page.find('[data-mailboxes-rows] tr[data-search]');
            var shown = 0;

            $rows.each(function () {
                var hay   = String($(this).attr('data-search') || '');
                var match = words.every(function (word) { return hay.indexOf(word) !== -1; });

                $(this).prop('hidden', !match);
                if (match) shown++;
            });

            var total = $rows.length;
            var $count = $page.find('#results-count');

            $count.empty().append('Showing ', $('<strong>').text(shown), ' of ', $('<strong>').text(total), ' mailboxes');
            if (words.length) $count.append(document.createTextNode(' for "' + term + '"'));

            var none = total > 0 && shown === 0;
            $page.find('.tssg-list-table-wrapper').prop('hidden', none);
            $page.find('[data-mailboxes-no-match]').text(none ? 'No mailbox matches "' + term + '".' : '').prop('hidden', !none);

            var $wrap  = $search.closest('.search-input-wrapper');
            var $clear = $wrap.find('.search-clear-icon');

            if (term !== '' && !$clear.length) {
                $wrap.append('<button type="button" class="search-clear-icon" title="Clear search (ESC)">&times;</button>');
            } else if (term === '') {
                $clear.remove();
            }
        }

        function clearSearch() {
            $search.val('');
            narrow();
            $search.trigger('focus');
        }

        $search.on('input', narrow);
        $search.on('keydown', function (event) {
            if (event.key === 'Escape' && $search.val() !== '') {
                event.preventDefault();
                clearSearch();
            }
        });
        $page.on('click', '.tssg-mailboxes-search .search-clear-icon', clearSearch);

        // A browser that kept the box's words across a reload.
        if ($search.length && $search.val() !== '') narrow();

        function rows(data) {
            if (typeof data.rows === 'string') $page.find('[data-mailboxes-rows]').html(data.rows);
            if (typeof data.hint === 'string') $page.find('[data-mailboxes-hint]').html(data.hint);
            if ($search.length) narrow();
            toast(data.message);
        }

        function rowOf(control) {
            return $(control).closest('[data-mailbox]');
        }

        $page.on('click', '[data-mailbox-automatic], [data-mailbox-main]', function () {
            var $button = $(this);
            var action  = $button.is('[data-mailbox-main]') ? 'tssg_mailbox_main' : 'tssg_mailbox_automatic';

            Ajax.withBusy($button, 'Saving...', function () {
                return Ajax.post(action, { id: rowOf($button).data('mailbox'), from: 'mailboxes' }).done(rows);
            });
        });

        $page.on('click', '[data-mailbox-disconnect]', function () {
            disconnect(rowOf(this), { from: 'mailboxes' }).done(rows);
        });

        $page.on('click', '[data-mailbox-read]', function () {
            var $button = $(this);

            Ajax.withBusy($button, 'Trying...', function () {
                return Ajax.post('tssg_mailbox_read', { id: rowOf($button).data('mailbox') }).done(function () {
                    window.location.reload();
                });
            });
        });
    }());

    // -- A mailbox's page

    (function () {
        var $page = $('[data-mailbox-page]');
        if (!$page.length) return;

        var $side   = $('[data-mailbox-side]');
        var id      = $page.data('mailbox');
        var address = String($page.data('address') || '');

        // A field saves once a person leaves it changed, the way a
        // setting does.
        $page.on('change', '[data-mailbox-field]', function () {
            var $field = $(this);
            var data   = { id: id };

            data[$field.data('mailbox-field')] = $field.val();

            Ajax.post('tssg_mailbox_save', data).done(function () { saved($field); });
        });

        $page.on('change', '[data-mailbox-sent-copy]', function () {
            Ajax.post('tssg_mailbox_save', { id: id, sent_copy: this.value }).done(function () {
                saved($page.find('[data-mailbox-sent-copy-status]'));
            });
        });

        $page.on('click', '[data-mailbox-read]', function () {
            var $button = $(this);

            Ajax.withBusy($button, 'Trying...', function () {
                return Ajax.post('tssg_mailbox_read', { id: id }).done(function () { window.location.reload(); });
            });
        });

        // -- Members

        function members(data) {
            if (typeof data.list === 'string') $page.find('[data-mailbox-members]').html(data.list);
            toast(data.message);
        }

        $page.on('click', '[data-mailbox-member-add]', function () {
            var $button = $(this);
            var userId  = String($page.find('[data-mailbox-member-pick]').val() || '');

            if (userId === '') return;

            Ajax.withBusy($button, 'Adding...', function () {
                return Ajax.post('tssg_mailbox_member', { id: id, user_id: userId, on: 1 }).done(members);
            });
        });

        $page.on('click', '[data-mailbox-member-remove]', function () {
            var $button = $(this);
            var userId  = $button.closest('[data-user-id]').data('user-id');

            Ajax.withBusy($button, 'Removing...', function () {
                return Ajax.post('tssg_mailbox_member', { id: id, user_id: userId, on: 0 }).done(members);
            });
        });

        // -- Whose it is

        // Both change who reads the mailbox, so both ask for the
        // password again. Reassign draws the page afresh; Take over goes
        // on to the Mail page with the mailbox open.
        $page.on('click', '[data-mailbox-reassign]', function () {
            var $button = $(this);
            var userId  = String($page.find('[data-mailbox-reassign-to]').val() || '');

            if (userId === '') return;

            Ajax.withBusy($button, 'Reassigning...', function () {
                return guarded(function () {
                    return Ajax.post('tssg_mailbox_reassign', { id: id, user_id: userId }, { silentFail: true });
                }).done(function () {
                    window.location.reload();
                }).fail(function (res, status) {
                    if (status !== 'cancelled') alertOf('Not reassigned', res, 'The mailbox could not be reassigned. Try again.');
                });
            });
        });

        $page.on('click', '[data-mailbox-take-over]', function () {
            var $button = $(this);

            Ajax.withBusy($button, 'Opening...', function () {
                return guarded(function () {
                    return Ajax.post('tssg_mailbox_take_over', { id: id }, { silentFail: true });
                }).done(function () {
                    window.location.href = String($page.data('mail-url'));
                }).fail(function (res, status) {
                    if (status !== 'cancelled') alertOf('Not opened', res, 'The mailbox could not be opened. Try again.');
                });
            });
        });

        // -- The sidebar

        $side.on('click', '[data-mailbox-automatic], [data-mailbox-main]', function () {
            var $button = $(this);
            var action  = $button.is('[data-mailbox-main]') ? 'tssg_mailbox_main' : 'tssg_mailbox_automatic';

            Ajax.withBusy($button, 'Saving...', function () {
                return Ajax.post(action, { id: id }).done(function () { window.location.reload(); });
            });
        });

        $side.on('click', '[data-mailbox-cut-off]', function () {
            cutOff($(this), id, address);
        });

        $side.on('click', '[data-mailbox-disconnect]', function () {
            disconnect($side).done(function () {
                window.location.href = String($page.data('list-url'));
            });
        });
    }());

    // -- Phone setup

    // The one place a phone's password is ever drawn: here, until Done.
    $(document).on('click', '[data-phone-new]', function () {
        var $button = $(this);
        var $setup  = $button.closest('[data-phone-setup]');
        var $shown  = $setup.find('[data-phone-shown]');
        var $error  = $setup.find('[data-phone-error]');

        say($error, '');

        Ajax.withBusy($button, 'Setting...', function () {
            return guarded(function () {
                return Ajax.post('tssg_mailbox_password', { id: $setup.data('mailbox') }, { silentFail: true });
            }).done(function (data) {
                if (!data.set) {
                    say($error, String(data.error || '') + (data.detail ? ' Your host said: ' + data.detail : ''));
                    return;
                }

                $shown.find('[data-phone-shown-value]').val(String(data.password));
                $shown.find('[data-phone-shown-line]').text(String(data.message || ''));
                $shown.prop('hidden', false);
                $shown.find('[data-phone-shown-value]').trigger('focus').trigger('select');
            }).fail(function (res, status) {
                if (status !== 'cancelled') say($error, Ajax.message(res, 'No password was set. Try again.'));
            });
        });
    });

    $(document).on('click', '[data-phone-done]', function () {
        var $shown = $(this).closest('[data-phone-shown]');

        $shown.find('[data-phone-shown-value]').val('');
        $shown.find('[data-phone-shown-line]').text('');
        $shown.prop('hidden', true);
    });

    $(document).on('click', '[data-phone-typed-save]', function () {
        var $button = $(this);
        var $setup  = $button.closest('[data-phone-setup]');
        var $field  = $setup.find('[data-phone-typed-value]');
        var $error  = $setup.find('[data-phone-error]');
        var typed   = String($field.val() || '');

        if (typed === '') return;

        say($error, '');

        Ajax.withBusy($button, 'Checking...', function () {
            return Ajax.post('tssg_mailbox_typed', { id: $setup.data('mailbox'), password_hex: Ajax.hexOf(typed) }).done(function (data) {
                $field.val('');

                if (!data.kept) {
                    say($error, String(data.error || '') + (data.detail ? ' Your host said: ' + data.detail : ''));
                    return;
                }

                toast(data.message);
            });
        });
    });

    // -- Each person's email

    function cellOf(userId) {
        return $('[data-team-mail][data-user-id="' + userId + '"]');
    }

    // A person's email, drawn again where an answer brought it: on the
    // Team tab and the wizard's Your team step alike.
    function redrawCell(data) {
        if (!data || !data.person || !data.person.user_id || typeof data.cell !== 'string') return;

        cellOf(data.person.user_id).replaceWith(data.cell);
    }

    $(document).on('click', '[data-team-add-email]', function () {
        var $form = $(this).closest('[data-team-mail]').find('[data-team-add-form]');

        $form.prop('hidden', false).find('[data-team-add-value]').trigger('focus');
    });

    $(document).on('click', '[data-team-add-save]', function () {
        var $button = $(this);
        var $cell   = $button.closest('[data-team-mail]');
        var $status = $cell.find('[data-team-mail-status]');
        var address = String($cell.find('[data-team-add-value]').val() || '').trim();

        if (address === '') return;

        Ajax.withBusy($button, 'Saving...', function () {
            return Ajax.post('tssg_mailbox_add_email', { user_id: $cell.data('user-id'), address: address }, { silentFail: true })
                .done(function (data) {
                    redrawCell(data);
                    toast(data.message);
                })
                .fail(function (res) {
                    $status.removeClass('is-success').addClass('is-error').text(Ajax.message(res, 'The address could not be saved. Try again.')).css('display', '');
                });
        });
    });

    $(document).on('click', '[data-team-cut-off]', function () {
        var $button = $(this);

        cutOff($button, $button.data('mailbox'), String($button.data('address') || 'this mailbox'));
    });

    $(document).on('keydown', '[data-team-add-value]', function (event) {
        if (event.key !== 'Enter') return;

        event.preventDefault();
        $(this).closest('[data-team-mail]').find('[data-team-add-save]').trigger('click');
    });

    // -- The Set up work email sheet

    (function () {
        var $form = $('[data-mailbox-setup]');
        if (!$form.length) return;

        var SHEET   = 'tssg-mailbox-setup';
        var $for    = $form.find('[data-mailbox-setup-for]');
        var $go     = $form.find('[data-mailbox-setup-go]');
        var $status = $form.find('[data-mailbox-setup-status]');
        var $error  = $form.find('[data-mailbox-setup-error]');
        var $detail = $form.find('[data-mailbox-setup-detail]');
        var $done   = $form.find('[data-mailbox-setup-done]');
        var $holds  = $form.find('[data-mailbox-setup-holds]');
        var $conf   = $form.find('[data-mailbox-setup-confirm]');
        var walking = false;
        var offered = null;   // the server whose certificate is in another name, for That name is right

        function way() {
            return String($form.find('[data-mailbox-way]:checked').val() || 'host');
        }

        function shared() {
            return String($for.val()) === '0';
        }

        function chosenName() {
            return $for.find('option:selected').text();
        }

        function clear() {
            say($status, '');
            say($error, '');
            say($detail, '');
            $done.prop('hidden', true);
            $conf.prop('hidden', true);
            offered = null;
        }

        function refused(error, detail) {
            say($status, '');
            say($error, error);
            say($detail, detail ? 'Your host said: ' + detail : '');
        }

        // The panels, the button and the lines under it follow the way
        // and For: what the press does, and what follows it for the
        // person chosen. One who has a work email is handed another
        // with Reassign, so the press waits.
        function sync() {
            var $person = $for.find('option:selected');
            var holds   = String($person.data('holds') || '');

            $form.find('[data-mailbox-way-panel]').each(function () {
                $(this).prop('hidden', $(this).data('mailbox-way-panel') !== way());
            });

            $go.text(way() === 'make' ? 'Make the mailbox' : 'Connect').prop('disabled', holds !== '');
            $form.find('[data-mailbox-setup-follows]').text(String($person.data('follows') || ''));
            say($holds, holds !== '' ? chosenName() + ' already has a work email, ' + holds + '. A mailbox is handed to a teammate with Reassign, on its page.' : '');

            if (window.TSSGSheet) window.TSSGSheet.title(SHEET, shared() ? 'Set up a shared mailbox' : 'Set up work email');
        }

        function suggest() {
            $form.find('[data-mailbox-setup-name]').val(String($for.find('option:selected').data('suggested') || ''));
        }

        $form.on('change', '[data-mailbox-way]', function () {
            clear();
            sync();
        });

        $for.on('change', function () {
            suggest();
            clear();
            sync();
        });

        // Opened from a person's row (data-for), at a way (data-way),
        // with an address chosen (data-address); or from Add a mailbox,
        // for the business.
        $(document).on('click', '[data-mailbox-setup-open]', function () {
            var $opener = $(this);
            var userId  = String($opener.data('for') || '0');
            var wanted  = String($opener.data('way') || '');
            var address = String($opener.data('address') || '');
            var $way    = $form.find('[data-mailbox-way][value="' + wanted + '"]');
            var $host   = $form.find('[data-mailbox-setup-host]');

            if ($for.find('option[value="' + userId + '"]').length) $for.val(userId);
            if ($way.length) $way.prop('checked', true);

            suggest();
            $form.find('input[type="password"]').val('');

            if (address !== '' && ($host.is('input') || $host.find('option[value="' + address + '"]').length)) {
                $host.val(address);
            }

            clear();
            sync();

            if (window.TSSGSheet) window.TSSGSheet.open(SHEET);
        });

        // What a press made or connected: said in the sheet, and the
        // row it was opened from drawn again. The Mailboxes page draws
        // itself afresh, since its list has a mailbox more.
        function finished(data, message) {
            say($status, '');
            $done.find('p').text(message);
            $done.prop('hidden', false);
            $go.prop('disabled', true);

            if (data && data.person && data.person.state === 'work') {
                $for.find('option:selected').data('holds', String(data.person.address || ''));
            }

            redrawCell(data);

            if ($('[data-mailboxes-page]').length) {
                setTimeout(function () { window.location.reload(); }, 1200);
            }
        }

        // -- Make a new one

        function offer(server, name, extra) {
            offered = $.extend({ server: server, name: name }, extra);

            say($status, '');
            $conf.find('[data-mailbox-setup-confirm-text]').text(server.host + ' answers with a security certificate in another name, ' + name + '. Is that your host\'s?');
            $conf.prop('hidden', false);
        }

        function made(data) {
            if (data.connected) {
                finished(data, String(data.message || 'The mailbox is made.'));
                return;
            }

            if (data.tls) {
                offer({ host: data.tls.host, port: data.tls.port }, data.tls.name, { address: data.address, made: true });
                return;
            }

            // The host already has the address: it is connected with its
            // own password, under the second way, with it chosen.
            if (data.exists && $form.find('[data-mailbox-way][value="host"]').length) {
                $form.find('[data-mailbox-way][value="host"]').prop('checked', true);
                sync();
                $form.find('[data-mailbox-setup-host]').val(String(data.address));
            }

            refused(String(data.error || 'The mailbox was not made.'), String(data.detail || ''));
        }

        function make() {
            var name = String($form.find('[data-mailbox-setup-name]').val() || '').trim().replace(/@.*$/, '');

            if (name === '') {
                say($error, 'Type a name for the mailbox, like sam.');
                return;
            }

            Ajax.withBusy($go, 'Making...', function () {
                say($status, 'Making ' + name + '@' + $form.data('domain') + ' at your host...');

                return Ajax.post('tssg_mailbox_work', { user_id: $for.val(), name: name }, { silentFail: true })
                    .done(made)
                    .fail(function (res) { refused(Ajax.message(res, 'The mailbox was not made. Try again.'), ''); });
            });
        }

        // -- Connect one, at the host or elsewhere

        /**
         * Sign in to one server, as the person's work email or the
         * business's. The answer goes to after(), or null where the
         * request itself failed and its message is on the sheet.
         */
        function signIn(address, hex, server, tlsName, after) {
            var data = {
                address:      address,
                password_hex: hex,
                host:         server.host,
                port:         server.port,
                username:     server.username || '',
                tls_name:     tlsName || ''
            };

            if (shared()) {
                data.kind = 'shared';
            } else {
                data['for'] = $for.val();
            }

            say($status, 'Trying ' + server.host + ' on port ' + server.port + '...');

            Ajax.post('tssg_mailbox_connect', data, { silentFail: true })
                .done(function (answer) { after(answer); })
                .fail(function (res) {
                    refused(Ajax.message(res, 'This website could not be reached. Try again.'), '');
                    after(null);
                });
        }

        function connected(data, address) {
            finished(data, address + (shared() ? ' is connected, shared.' : ' is connected as ' + chosenName() + '\'s work email.'));
        }

        // Each server in turn, until one lets Works in or plainly will
        // not take the password, which no other server is then asked.
        function walk(address, hex, servers, over) {
            var tried = [];
            var index = 0;

            function next() {
                if (index >= servers.length) {
                    if (offered !== null) {
                        offer(offered.server, offered.name, offered);
                    } else if (tried.length === 1) {
                        refused(tried[0].error, tried[0].detail);
                    } else {
                        refused('Works could not connect to a server for this address. Check the address and its password.', '');
                    }

                    over.resolve();
                    return;
                }

                var server = servers[index++];

                signIn(address, hex, server, '', function (answer) {
                    if (answer === null) {
                        over.resolve();
                        return;
                    }

                    if (answer.connected) {
                        connected(answer, address);
                        over.resolve();
                        return;
                    }

                    if (answer.sign_in_refused) {
                        refused(String(answer.error || ''), String(answer.detail || ''));
                        over.resolve();
                        return;
                    }

                    if ((answer.tls_names || []).length && offered === null) {
                        offered = { server: server, name: answer.tls_names[0], address: address, hex: hex };
                    } else {
                        tried.push({ error: String(answer.error || ''), detail: String(answer.detail || '') });
                    }

                    next();
                });
            }

            next();
        }

        function connect() {
            var host     = way() === 'host';
            var address  = String($form.find(host ? '[data-mailbox-setup-host]' : '[data-mailbox-setup-address]').val() || '').trim();
            var password = String($form.find('[data-mailbox-setup-password="' + (host ? 'host' : 'elsewhere') + '"]').val() || '');
            var over     = $.Deferred();

            if (address === '' || password === '') {
                say($error, 'Type the mailbox\'s address and its password.');
                return;
            }

            walking = true;
            over.always(function () { walking = false; });

            Ajax.withBusy($go, 'Connecting...', function () {
                var hex = Ajax.hexOf(password);

                say($status, 'Finding the server for ' + address + '...');

                Ajax.post('tssg_mailbox_servers', { address: address }, { silentFail: true })
                    .done(function (data) {
                        if (data.closed) {
                            refused(String(data.closed), '');
                            over.resolve();
                            return;
                        }

                        if (!(data.servers || []).length) {
                            refused('Works could not find the server for this address. Mail setup can take its outgoing server typed in.', '');
                            over.resolve();
                            return;
                        }

                        walk(address, hex, data.servers, over);
                    })
                    .fail(function (res) {
                        refused(Ajax.message(res, 'This website could not be reached. Try again.'), '');
                        over.resolve();
                    });

                return over.promise();
            });
        }

        $go.on('click', function () {
            if (walking) return;

            clear();

            if (way() === 'make') {
                make();
            } else {
                connect();
            }
        });

        // That name is right: a mailbox Works has just made is signed in
        // to on the server confirmed; one being connected is tried there
        // again under the name.
        $conf.on('click', '[data-mailbox-setup-confirm-go]', function () {
            var $button = $(this);
            var chosen  = offered;

            if (chosen === null) return;

            $conf.prop('hidden', true);

            if (chosen.made) {
                Ajax.withBusy($button, 'Connecting...', function () {
                    return Ajax.post('tssg_mailbox_confirm', {
                        user_id:  $for.val(),
                        address:  chosen.address,
                        host:     chosen.server.host,
                        port:     chosen.server.port,
                        tls_name: chosen.name
                    }, { silentFail: true }).done(made).fail(function (res) {
                        refused(Ajax.message(res, 'The mailbox was not connected. Try again.'), '');
                    });
                });

                return;
            }

            var over = $.Deferred();

            Ajax.withBusy($button, 'Connecting...', function () {
                signIn(chosen.address, chosen.hex, chosen.server, chosen.name, function (answer) {
                    if (answer && answer.connected) {
                        connected(answer, chosen.address);
                    } else if (answer) {
                        refused(String(answer.error || ''), String(answer.detail || ''));
                    }

                    over.resolve();
                });

                return over.promise();
            });
        });

        $form.on('keydown', 'input', function (event) {
            if (event.key !== 'Enter') return;

            event.preventDefault();
            $go.trigger('click');
        });

        sync();

        // Add a mailbox, from the Mail page's gear (MAIL.md, decision
        // 152): the list's own Add a mailbox, pressed once as the page loads.
        // The address drops the ask first, so a reload does not ask again.
        $(function () {
            var $open = $('[data-mailboxes-page] [data-mailbox-setup-open]').first();

            if (window.location.hash !== '#set-up' || !$open.length) return;

            window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
            $open.trigger('click');
        });
    }());

}(window, jQuery));
