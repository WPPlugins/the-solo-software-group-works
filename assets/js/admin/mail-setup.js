// assets/js/admin/mail-setup.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Mail setup's own steps (MAIL.md, Part 5), on core's wizard shell.
 * On screen it is Set up automatic email (decision 58); the code keeps
 * Mail setup. wizard.js drives the rail, the panels and Next; this
 * file owns every press that is a request of its own.
 *
 * The Domain step shows the domain as text with Change, which opens
 * the field in its place with Look up and Cancel (decision 62). The
 * field wears an @ before it, and an @ typed or pasted into it is
 * dropped with whatever stands before it, since the domain is what an
 * address ends in. Look up answers who handles the domain's email;
 * the answer is marked for a moment and the line under it says it was
 * looked up just now, and, for the same domain, whether the answer is
 * the one it was.
 *
 * On the Mailbox step, where Create is offered, the ways to a mailbox
 * are a choice (decision 65): Let Works make it, the make form
 * (mail-create.js, paid), or Connect one you have, the connect form.
 * Only the form of the way chosen shows; with no choice drawn the
 * connect form stands alone.
 *
 * Connect is a walk. The page asks which servers are worth trying
 * for the address (tssg_mailbox_servers) and signs in to each in
 * turn (tssg_mailbox_connect), one request a server, so no request
 * waits on more than one server and the line over the button can
 * name the one being tried. The walk stops at a connection and at a
 * refused password. A server that answers with a certificate in
 * another name is kept in mind and offered once every server has
 * been tried, for the person to confirm. Where nothing connects the
 * server fields open with what was tried.
 *
 * The password is sent as the hex of its bytes, since every read of
 * a request is a sanitized one and a password has to arrive as it
 * was typed. It is read from its field when a walk starts, held for
 * that walk alone, and the field is emptied once a mailbox connects.
 *
 * A press that changes what a step shows is answered with the parts
 * to redraw, drawn by the server from the same partials the page
 * used. paint() puts each back by the name the page keeps it under
 * (data-mail-body). Words that come from a mail server are set as
 * text, never as markup.
 *
 * Create and this file talk by events on the step's root, as the
 * move page's scripts do: tssg:mail-connected when either has
 * connected a mailbox, and tssg:mail-connect-with to hand the connect
 * form an address the host already has. The ways (data-mail-ways) are
 * put away once a mailbox is connected, and Change mailbox brings
 * them back with Keep under them, the way back to the mailbox as it
 * was. A connect tells the page the mailbox changed
 * (tssg:mail-changed), and the checkup runs again (mail-checkup.js).
 * window.TSSGMailSetup lends Create the password's encoding.
 *
 * Requires: jQuery, TSSGAjax, TSSGWizard (wizard.js).
 */

(function (window, $) {
    'use strict';

    var $root = $('[data-mail-setup]');
    if (!$root.length) return;

    var Ajax = window.TSSGAjax;

    var $ways     = $root.find('[data-mail-ways]');
    var $keep     = $root.find('[data-mail-keep]');
    var $connect  = $root.find('[data-mail-connect]');
    var $address  = $connect.find('[data-mail-address]');
    var $password = $connect.find('[data-mail-password]');
    var $server   = $connect.find('[data-mail-server]');
    var $status   = $connect.find('[data-mail-connect-status]');
    var $message  = $connect.find('[data-mail-connect-message]');
    var $words    = $connect.find('[data-mail-connect-words]');
    var $tried    = $connect.find('[data-mail-connect-tried]');
    var $confirm  = $connect.find('[data-mail-confirm]');
    var $go       = $connect.find('[data-mail-connect-go]');

    // The server a person is asked to confirm a certificate's name
    // for, with that name; null while none is offered.
    var offered = null;

    // True while a walk runs, so a second press starts no second one.
    var walking = false;

    // -- Shared

    /** Put back the parts the server answered, each by its name. */
    function paint(html, only) {
        $.each(html || {}, function (name, markup) {
            if (only && only.indexOf(name) === -1) return;

            $root.find('[data-mail-body="' + name + '"]').html(markup);
        });
    }

    /** The footer and the hint follow whether a mailbox is connected and whether setup is finished. */
    function follow(data) {
        var connected = !!data.connected;
        var done      = !!data.done;

        $root.find('[data-mail-next]').prop('disabled', !connected);
        $root.find('[data-mail-next-hint]').prop('hidden', connected);
        $root.find('[data-mail-finish]').prop('disabled', !connected).prop('hidden', done);
        $root.find('[data-mail-finished]').prop('hidden', !done);
    }

    /** Ask how setup stands and redraw the named parts of it. */
    function refresh(only) {
        return Ajax.post('tssg_mail_setup_status', {}, { silentFail: true }).done(function (data) {
            paint(data.html, only);
            follow(data);
        });
    }

    function say($line, text) {
        $line.text(text || '').prop('hidden', !text);
    }

    /** The bytes of what was typed, as hex. */
    function hexOf(text) {
        var bytes = [];
        var hex   = '';
        var i;

        if (window.TextEncoder) {
            bytes = new window.TextEncoder().encode(text);
        } else {
            // The same bytes, where the browser has no encoder.
            var escaped = window.unescape(window.encodeURIComponent(text));
            for (i = 0; i < escaped.length; i++) bytes.push(escaped.charCodeAt(i));
        }

        for (i = 0; i < bytes.length; i++) {
            hex += (bytes[i] < 16 ? '0' : '') + bytes[i].toString(16);
        }

        return hex;
    }

    window.TSSGMailSetup = { hexOf: hexOf };

    // -- Domain

    var $where  = $root.find('[data-mail-where]');
    var $domain = $where.find('[data-mail-domain]');
    var $name   = $where.find('[data-mail-domain-name]');

    /** The domain setup reads, as the card shows it; '' while there is none. */
    function knownDomain() {
        return String($name.text() || '').trim();
    }

    /** The field in the domain's place, or the domain with Change; with no domain the field stays. */
    function editing(on) {
        var known = knownDomain() !== '';

        on = on || !known;

        $where.find('[data-mail-domain-view]').prop('hidden', on);
        $where.find('[data-mail-domain-edit]').prop('hidden', !on);
        $where.find('[data-mail-domain-cancel]').prop('hidden', !known);
        say($where.find('[data-mail-domain-message]'), '');

        if (on && known) {
            $domain.val(knownDomain()).trigger('focus').trigger('select');
        }
    }

    /** What the answer says, to tell an answer that changed from one that did not. */
    function answerText() {
        return String($where.find('[data-mail-found]').text() || '').replace(/\s+/g, ' ').trim();
    }

    /** Mark the answer for a moment, so a look-up that says the same is still seen to have happened. */
    function freshen() {
        var $box = $where.find('[data-mail-answer]');

        $box.removeClass('is-fresh');
        // Read a layout value so the class comes back as a new change
        void $box.get(0).offsetWidth;
        $box.addClass('is-fresh');

        window.setTimeout(function () { $box.removeClass('is-fresh'); }, 1400);
    }

    function locate() {
        var $button = $where.find('[data-mail-locate]');
        var $line   = $where.find('[data-mail-domain-message]');
        var typed   = String($domain.val() || '').trim();
        var before  = { domain: knownDomain(), answer: answerText() };

        say($line, '');

        Ajax.withBusy($button, 'Looking up...', function () {
            return Ajax.post('tssg_mail_setup_locate', { domain: typed }, { silentFail: true })
                .done(function (data) {
                    var domain = String(data.domain || '');
                    var create = !!(data.html && data.html.create);

                    // Where Create is offered the suggested address is
                    // its to make, and the connect form leaves it alone
                    var suggested = create ? '' : String(data.suggested || '');

                    paint(data.html);
                    ways();
                    nextHint(create);

                    $name.text(domain);
                    $domain.val(domain);
                    editing(false);

                    var same = domain !== '' && domain === before.domain;

                    $where.find('[data-mail-looked]')
                        .text(same
                            ? 'Looked up again just now.' + (answerText() === before.answer ? ' Same answer as before.' : '')
                            : 'Looked up just now.')
                        .prop('hidden', domain === '');

                    freshen();

                    // The suggested address follows the domain while
                    // the person has typed no address of their own.
                    if ($address.val() === String($address.attr('data-suggested') || '')) {
                        $address.val(suggested);
                    }
                    $address.attr('data-suggested', suggested);
                })
                .fail(function (res) {
                    say($line, Ajax.message(res, 'Works could not look that domain up. Try again.'));
                });
        });
    }

    $where.on('click', '[data-mail-domain-change]', function () {
        editing(true);
    });

    $where.on('click', '[data-mail-domain-cancel]', function () {
        $domain.val(knownDomain());
        editing(false);
    });

    $where.on('click', '[data-mail-locate]', locate);

    $where.on('keydown', '[data-mail-domain]', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            locate();
        } else if (event.key === 'Escape' && knownDomain() !== '') {
            event.preventDefault();
            $domain.val(knownDomain());
            editing(false);
        }
    });

    // The domain is what follows the last @: one typed or pasted goes,
    // with whatever stands before it.
    $where.on('input', '[data-mail-domain]', function () {
        var value = String($domain.val() || '');
        var at    = value.lastIndexOf('@');

        if (at !== -1) $domain.val(value.slice(at + 1));
    });

    // -- Mailbox: the ways

    /** Show the form of the way chosen; with no choice drawn, the connect form stands alone. */
    function ways() {
        var $chosen = $root.find('input[data-mail-way]:checked');
        var way     = $chosen.length ? String($chosen.val()) : 'connect';

        $root.find('[data-mail-make]').prop('hidden', way !== 'make');
        $connect.prop('hidden', way !== 'connect');
    }

    /** The hint over Next names the ways the step has. */
    function nextHint(create) {
        var $hint = $root.find('[data-mail-next-hint]');

        $hint.text(String($hint.attr(create ? 'data-make' : 'data-connect') || $hint.text()));
    }

    $root.on('change', 'input[data-mail-way]', ways);

    // A browser that puts a reloaded form back may bring the other way
    // back chosen.
    $(ways);

    // -- Mailbox: the walk

    function clearAnswer() {
        offered = null;

        say($status, '');
        refusal('', '');
        $tried.empty().prop('hidden', true);
        $confirm.prop('hidden', true);
    }

    /** One refusal: the sentence, and the server's own words under it, said to be the server's. */
    function refusal(sentence, words) {
        say($message, sentence);
        say($words, serverSaid(words));
    }

    /** A server's own words, said to be its own, or '' where it gave none. */
    function serverSaid(words) {
        return words ? 'The server said: ' + words : '';
    }

    function openServerFields(open) {
        $server.prop('hidden', !open);
        $connect.find('[data-mail-server-toggle]')
            .attr('aria-expanded', open ? 'true' : 'false')
            .text(open ? 'Let Works find the server' : 'Type the server yourself');
    }

    /** One line of what was tried: the sentence, which names the server, and the server's own words under it. */
    function triedLine(attempt) {
        var $line = $('<li>').text(attempt.error);

        if (attempt.detail) {
            $line.append($('<span class="tssg-mail-words">').text(serverSaid(attempt.detail)));
        }

        return $line;
    }

    function showTried(attempts) {
        $tried.empty();
        $.each(attempts, function (i, attempt) { $tried.append(triedLine(attempt)); });
        $tried.prop('hidden', !attempts.length);
    }

    /** A provider's own steps for the address typed stand in for the domain's guide while they show. */
    function showAddressGuide(markup) {
        var $slot = $connect.find('[data-mail-address-guide]');

        $slot.html(markup || '').prop('hidden', !markup);
        $connect.find('[data-mail-body="guide"]').prop('hidden', !!markup);
    }

    /** The ways to a mailbox, or the mailbox as it stands; Keep only while one is being changed. */
    function changing(on) {
        $ways.prop('hidden', !on);
        $keep.prop('hidden', !on);
        $root.find('[data-mail-body="mailbox"]').prop('hidden', on);
    }

    /** A mailbox is connected, by this form or by Create: redraw what shows it and put the ways to one away. */
    function connected() {
        clearAnswer();
        $password.val('');
        changing(false);
        showAddressGuide('');

        // The checkup was read against the mailbox before this one
        $(document).trigger('tssg:mail-changed');

        refresh(['mailbox', 'test', 'done'])
            .done(function () {
                var card = $root.find('[data-mail-connected]').get(0);
                if (card) card.scrollIntoView({ block: 'nearest' });
            })
            .fail(function () {
                // The mailbox is connected whatever became of the
                // redraw, and a fresh page shows it.
                window.location.reload();
            });
    }

    /**
     * Sign in to one server. The answer is handed to after() as
     * { connected, refused, names, error, detail }, or as null where
     * the request itself failed and its message is on the page.
     */
    function signIn(address, hex, server, tlsName, after) {
        say($status, 'Trying ' + server.host + ' on port ' + server.port + '...');

        Ajax.post('tssg_mailbox_connect', {
            address:      address,
            password_hex: hex,
            host:         server.host,
            port:         server.port,
            username:     server.username || '',
            tls_name:     tlsName || '',
            automatic:    1
        }, { silentFail: true })
            .done(function (data) {
                after({
                    connected: !!data.connected,
                    refused:   !!data.sign_in_refused,
                    names:     data.tls_names || [],
                    error:     String(data.error || ''),
                    detail:    String(data.detail || '')
                });
            })
            .fail(function (res) {
                say($status, '');
                say($message, Ajax.message(res, 'This website could not be reached. Try again.'));
                after(null);
            });
    }

    /**
     * Try each server in turn and call finished() when the walk is
     * over, however it ended. What is on the page by then says how.
     */
    function walk(address, hex, servers, finished) {
        var attempts = [];
        var named    = null;
        var index    = 0;

        function next() {
            if (index >= servers.length) {
                say($status, '');
                nothingConnected();
                finished();
                return;
            }

            var server = servers[index++];

            signIn(address, hex, server, '', function (answer) {
                if (answer === null) {
                    finished();
                    return;
                }

                if (answer.connected) {
                    $root.trigger('tssg:mail-connected');
                    finished();
                    return;
                }

                // The server is there and will not take the password,
                // so no other server is tried and no guess is spent.
                if (answer.refused) {
                    say($status, '');
                    refusal(answer.error, answer.detail);
                    finished();
                    return;
                }

                if (answer.names.length && named === null) {
                    named = { server: server, name: answer.names[0] };
                } else {
                    attempts.push({ error: answer.error, detail: answer.detail });
                }

                next();
            });
        }

        function nothingConnected() {
            if (named !== null) {
                offered = named;

                $confirm.find('[data-mail-confirm-text]').text(
                    named.server.host + ' answers with a security certificate in another name, ' + named.name + '.'
                );
                $confirm.prop('hidden', false);

                return;
            }

            // One server tried says its own refusal; several are
            // listed under one sentence.
            if (attempts.length === 1) {
                refusal(attempts[0].error, attempts[0].detail);
            } else {
                refusal('Works could not connect to a server for this address. Check the address, or type the outgoing server yourself.', '');
                showTried(attempts);
            }

            openServerFields(true);
        }

        next();
    }

    /** The server typed into the fields, or null while they are closed or empty. */
    function typedServer() {
        var host = String($connect.find('[data-mail-host]').val() || '').trim().toLowerCase();

        if ($server.prop('hidden') || host === '') return null;

        return {
            host:     host,
            port:     parseInt($connect.find('[data-mail-port]').val(), 10) || 465,
            username: String($connect.find('[data-mail-username]').val() || '').trim()
        };
    }

    function connect() {
        if (walking) return;

        var address  = String($address.val() || '').trim();
        var password = String($password.val() || '');
        var typed    = typedServer();

        clearAnswer();

        if (address === '' || password === '') {
            say($message, 'Type the mailbox\'s address and its password.');
            return;
        }

        var hex  = hexOf(password);
        var over = $.Deferred();

        walking = true;
        over.always(function () { walking = false; });

        Ajax.withBusy($go, 'Connecting...', function () {
            if (typed !== null) {
                walk(address, hex, [typed], over.resolve);
                return over.promise();
            }

            say($status, 'Finding the server for ' + address + '...');

            Ajax.post('tssg_mailbox_servers', { address: address }, { silentFail: true })
                .done(function (data) {
                    var servers = data.servers || [];

                    showAddressGuide(data.guide);

                    if (data.closed) {
                        say($status, '');
                        say($message, data.closed + ' A mailbox somewhere else can still send your automatic emails.');
                        over.resolve();
                        return;
                    }

                    if (!servers.length) {
                        say($status, '');
                        say($message, 'Works could not find the server for this address. Type it yourself: your host\'s email settings name it as the outgoing or SMTP server.');
                        openServerFields(true);
                        over.resolve();
                        return;
                    }

                    walk(address, hex, servers, over.resolve);
                })
                .fail(function (res) {
                    say($status, '');
                    say($message, Ajax.message(res, 'This website could not be reached. Try again.'));
                    over.resolve();
                });

            return over.promise();
        });
    }

    $connect.on('click', '[data-mail-connect-go]', connect);

    $connect.on('keydown', '[data-mail-address], [data-mail-password], [data-mail-host], [data-mail-username]', function (event) {
        if (event.key !== 'Enter') return;

        event.preventDefault();
        connect();
    });

    // Yes, connect: the same server again, held to the name its
    // certificate carries from here on.
    $connect.on('click', '[data-mail-confirm-yes]', function () {
        if (walking || offered === null) return;

        var chosen   = offered;
        var address  = String($address.val() || '').trim();
        var password = String($password.val() || '');
        var over     = $.Deferred();

        if (address === '' || password === '') {
            clearAnswer();
            say($message, 'Type the mailbox\'s address and its password.');
            return;
        }

        walking = true;
        over.always(function () { walking = false; });

        Ajax.withBusy($(this), 'Connecting...', function () {
            signIn(address, hexOf(password), chosen.server, chosen.name, function (answer) {
                if (answer !== null && answer.connected) {
                    $root.trigger('tssg:mail-connected');
                } else if (answer !== null) {
                    clearAnswer();
                    refusal(answer.error, answer.detail);
                } else {
                    $confirm.prop('hidden', true);
                    offered = null;
                }

                over.resolve();
            });

            return over.promise();
        });
    });

    // What was offered was for the address and server as they stood.
    $connect.on('input', '[data-mail-address], [data-mail-host]', function () {
        if (offered === null) return;

        offered = null;
        $confirm.prop('hidden', true);
    });

    $connect.on('change', '[data-mail-port]', function () {
        offered = null;
        $confirm.prop('hidden', true);
    });

    $connect.on('click', '[data-mail-server-toggle]', function () {
        openServerFields($server.prop('hidden'));
    });

    $root.on('tssg:mail-connected', connected);

    // An address the host already has, handed over by Create, to
    // connect with its own password under Connect one you have.
    $root.on('tssg:mail-connect-with', function (event, address) {
        clearAnswer();
        $address.val(String(address || ''));
        $password.val('');
    });

    // Change mailbox, and Keep, the way back to the mailbox as it was.
    $root.on('click', '[data-mail-change]', function () {
        var address = String($root.find('[data-mail-connected]').attr('data-address') || '');

        clearAnswer();
        $keep.find('[data-mail-keep-go]').text('Keep ' + address);
        changing(true);
        ways();
        $ways.find('input').filter(':visible').first().trigger('focus');
    });

    $root.on('click', '[data-mail-keep-go]', function () {
        clearAnswer();
        $password.val('');
        changing(false);
        $root.find('[data-mail-change]').trigger('focus');
    });

    // The line under Reply-To names where replies go while it is empty.
    $root.on('input change', '[data-autosave-key="email_reply_to"]', function () {
        $root.find('[data-mail-reply-until]').prop('hidden', String($(this).val() || '').trim() !== '');
    });

    // -- Test

    $root.on('click', '[data-mail-test-go]', function () {
        var $button = $(this);
        var $body   = $button.closest('[data-mail-body]');
        var $sent   = $body.find('[data-mail-test-sent]');
        var $line   = $body.find('[data-mail-test-message]');
        var $words  = $body.find('[data-mail-test-words]');
        var to      = String($body.find('[data-mail-test-to]').val() || '').trim();

        say($line, '');
        say($words, '');

        if (to === '') {
            say($line, 'Type the address to send the test to.');
            return;
        }

        Ajax.withBusy($button, 'Sending...', function () {
            return Ajax.post('tssg_mailbox_test', { id: $button.data('mailbox'), to: to }, { silentFail: true })
                .done(function (data) {
                    if (data.sent) {
                        say($sent, 'Sent to ' + data.to + ' at ' + data.at + '.');

                        // The last step's list names the test too, and a
                        // person may have moved on to it while this sent.
                        refresh(['done']);
                        return;
                    }

                    say($sent, '');
                    say($line, data.error);
                    say($words, serverSaid(data.detail));
                })
                .fail(function (res) {
                    say($line, Ajax.message(res, 'The test could not be sent. Try again.'));
                });
        });
    });

    $root.on('keydown', '[data-mail-test-to]', function (event) {
        if (event.key !== 'Enter') return;

        event.preventDefault();
        $(this).closest('[data-mail-body]').find('[data-mail-test-go]').trigger('click');
    });

    // -- Done

    // The steps before this one save on their own, so its list is
    // asked for afresh each time it opens.
    $(document).on('tssg:wizard-step', function (event, key) {
        if (key === 'done') refresh(['done']);
    });

    $root.on('click', '[data-mail-finish]', function () {
        var $button = $(this);

        Ajax.withBusy($button, 'Finishing...', function () {
            return Ajax.post('tssg_mail_setup_finish', {})
                .done(function (data) {
                    paint(data.html, ['done']);
                    follow(data);
                    window.scrollTo(0, 0);
                })
                .fail(function (res) {
                    // Refused for want of a mailbox: the answer names
                    // the step that connects one.
                    var step = res && res.data && res.data.step;
                    if (step) window.TSSGWizard.show(String(step));
                });
        });
    });

    // A row's way back to the step that changes it.
    $root.on('click', '[data-mail-go]', function () {
        window.TSSGWizard.show(String($(this).data('mail-go')));
    });

    // A link to one of these steps, a checkup row's Connect a mailbox
    // among them, opens the step in place, so the page keeps where it
    // leads back to.
    $root.on('click', 'a[href*="page=tssg-mail-setup"]', function (event) {
        var step = new window.URL(this.href, window.location.href).searchParams.get('step') || '';

        if (step === '' || !$root.find('[data-step-key="' + step + '"]').length) return;

        event.preventDefault();
        window.TSSGWizard.show(step);
    });

}(window, jQuery));
