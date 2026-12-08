<?php
// src/Handlers/MailboxHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Mail\Discovery;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Mail\MailSetup;
use TSSG\Works\Model\Mailbox;

/**
 * A mailbox's own actions (MAIL.md, Part 21), a Works Admin's, each
 * one question of Mail\Mailboxes: the servers worth trying for an
 * address, connect, test, make default and disconnect. Mail setup's
 * steps post here and so does Settings > Mail. A Mailbox takes no
 * generic write, so this is the one way a page changes one.
 *
 * A password arrives as password_hex: the bytes of what was typed,
 * written as hex by the page. Every read of a request is a
 * sanitized one, and a password is the one value that has to reach
 * its server exactly as it was typed, angle brackets and a trailing
 * space included. Nothing here logs it or answers with it.
 *
 * A sign-in or a test the server refuses is an answer and no error.
 * The page tries a list of servers one request each and reads from
 * every answer whether to try the next, so connect() answers
 * connected false with the sentence, the server's own words and
 * what kind of refusal it was.
 */
final class MailboxHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_mailbox';
    }

    protected static function actions(): array
    {
        return [
            'tssg_mailbox_servers'    => 'servers',
            'tssg_mailbox_connect'    => 'connect',
            'tssg_mailbox_test'       => 'test',
            'tssg_mailbox_automatic'  => 'automatic',
            'tssg_mailbox_disconnect' => 'disconnect',
        ];
    }

    // -- Connecting

    /**
     * POST: address. The servers worth signing in to for it, the
     * likeliest first, for the page to try in turn. closed is the
     * sentence for an address at a provider Works cannot sign in to;
     * guide is how the password is made at a provider that gave the
     * address out, drawn for the page to show beside the field.
     */
    public static function servers(): array
    {
        $address = trim(self::requireString('address'));

        if (!is_email($address)) {
            throw new AjaxException('That is not an email address.');
        }

        $guide = MailSetup::guideForAddress($address);

        return [
            'servers' => Discovery::serversFor($address),
            'closed'  => (string) ($guide['closed'] ?? ''),
            'guide'   => $guide !== null && $guide['closed'] === ''
                ? tssg_works_render_view('admin.modules.mail.partials.mail-guide', ['guide' => $guide])
                : '',
        ];
    }

    /**
     * POST: address, password_hex, host, port; username where it is
     * not the address; tls_name, the certificate's name a Works
     * Admin has just confirmed for this server; automatic, to make
     * the mailbox the one automatic mail leaves through.
     */
    public static function connect(): array
    {
        $result = Mailboxes::connect([
            'address'   => trim(self::requireString('address')),
            'password'  => self::typedPassword(),
            'smtp_host' => self::optionalString('host'),
            'smtp_port' => self::optionalInt('port'),
            'username'  => self::optionalString('username'),
            'tls_name'  => self::optionalString('tls_name'),
        ]);

        $mailbox = $result['mailbox'];

        if ($mailbox === null) {
            return [
                'connected'       => false,
                'error'           => (string) $result['error'],
                'detail'          => $result['detail'],
                'sign_in_refused' => $result['sign_in_refused'],
                'tls_names'       => $result['tls_names'],
            ];
        }

        if (self::optionalBool('automatic')) {
            Mailboxes::chooseAutomatic($mailbox);
        }

        return ['connected' => true, 'mailbox' => Mailboxes::describe($mailbox)];
    }

    /**
     * The password as it was typed. The page sends its bytes as hex,
     * which the sanitized read leaves alone, and Mailboxes turns them
     * back.
     */
    private static function typedPassword(): string
    {
        $password = Mailboxes::passwordOf(self::requireString('password_hex'));

        if ($password === null) {
            throw new AjaxException('The password did not arrive whole. Reload the page and try again.');
        }

        return $password;
    }

    // -- A connected mailbox

    /**
     * POST: id, to. Sends one email through the mailbox and says how
     * it went. One that went is kept for Mail setup's last step.
     */
    public static function test(): array
    {
        $mailbox = self::mailbox();
        $to      = trim(self::requireString('to'));
        $result  = Mailboxes::test($mailbox, $to);

        if ($result['success']) {
            MailSetup::noteTest($mailbox, $to);
        }

        return [
            'sent'   => $result['success'],
            'to'     => $to,
            'error'  => (string) $result['error'],
            'detail' => $result['detail'],
        ];
    }

    /** POST: id. Make default: automatic mail leaves through this mailbox from here on. */
    public static function automatic(): array
    {
        $mailbox = self::mailbox();

        if (!Mailboxes::chooseAutomatic($mailbox)) {
            throw new AjaxException('The choice could not be saved. Try again.', 500);
        }

        return [
            'message' => $mailbox->address . ' is the default. Your emails leave through it.',
        ] + self::standing();
    }

    /**
     * POST: id. Works forgets the mailbox's password and stops using
     * it. Nothing changes at the host.
     */
    public static function disconnect(): array
    {
        $mailbox = self::mailbox();

        if (!Mailboxes::disconnect($mailbox)) {
            throw new AjaxException('The mailbox could not be disconnected. Try again.', 500);
        }

        return [
            'message' => $mailbox->address . ' is disconnected.',
        ] + self::standing();
    }

    /** The connected mailbox the request names, or the refusal. */
    private static function mailbox(): Mailbox
    {
        $mailbox = Mailboxes::find(self::requireInt('id'));

        if ($mailbox === null) {
            throw new AjaxException('That mailbox is no longer connected. Reload the page.', 404);
        }

        return $mailbox;
    }

    /**
     * Settings > Mail as it stands after a change: the top, drawn from
     * the partial the page drew it from, the default mailbox or the
     * way into Mail setup; the other mailboxes, from theirs; the
     * default's address, which turns the From address into the
     * backup; and the line under the hourly limit.
     *
     * @return array{top: string, others: string, automatic: string, cap_note: string}
     */
    private static function standing(): array
    {
        $default = Mailboxes::automaticDescribed();

        return [
            'top'       => tssg_works_render_view('admin.modules.mail.partials.mail-default', [
                'automatic' => $default,
                'setupUrl'  => MailSetup::url(),
                'changeUrl' => MailSetup::url('addresses'),
            ]),
            'others'    => tssg_works_render_view('admin.modules.mail.partials.mailbox-list', [
                'mailboxes' => Mailboxes::others(),
                'automatic' => $default !== null,
                'setupUrl'  => MailSetup::url(),
            ]),
            'automatic' => (string) ($default['address'] ?? ''),
            'cap_note'  => Mailboxes::capNote(),
        ];
    }
}
