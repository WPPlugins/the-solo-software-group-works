<?php
// src/Handlers/MailboxHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\MailboxesListController;
use TSSG\Works\Controllers\Admin\SettingsController;
use TSSG\Works\Mail\AutoClean;
use TSSG\Works\Mail\Discovery;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Mail\MailSetup;
use TSSG\Works\Mail\TeamMail;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Reauth;
use TSSG\Works\Utils\TypedSecret;

/**
 * A mailbox's own actions (MAIL.md, Part 21), each one question of
 * Mail\Mailboxes or, for a person's work email, of Mail\TeamMail: the
 * servers worth trying for an address, connect, test, make default
 * and disconnect; what a mailbox's page sets, its members, the main
 * mailbox, reassign and take over; the password for a phone; and, for
 * the Team tab, Set up work email, Add their email and the mailbox
 * each new teammate gets. A Mailbox takes no generic write, so this
 * is the one way a page changes one.
 *
 * A Works Admin's, but for three a person does for a mailbox of their
 * own (capability()): its phone setup, a new password for it, and a
 * password typed back. Mail\Mailboxes says whose each mailbox is, so
 * a holder is given their own and nobody else's.
 *
 * Take over, reassign, a new password and Change password ask for
 * the WordPress password again (Utils\Reauth): the answer then
 * carries reauth, and the page asks and sends the request again.
 *
 * A password arrives as password_hex: the bytes of what was typed,
 * written as hex by the page. Every read of a request is a
 * sanitized one, and a password is the one value that has to reach
 * its server exactly as it was typed, angle brackets and a trailing
 * space included. Nothing here logs one. One answer carries one: a
 * new password for a phone, once, to the one person who may hold it.
 *
 * A sign-in, a test or a password the server or the host refuses is
 * an answer and no error. The page tries a list of servers one
 * request each and reads from every answer whether to try the next,
 * so connect() answers connected false with the sentence, the
 * server's own words and what kind of refusal it was. A refusal
 * about who may is an error, with its sentence.
 */
final class MailboxHandler extends AbstractAjaxHandler
{
    /** What a person does for a mailbox of their own. Every other action is a Works Admin's. */
    private const OWN_ACTIONS = ['tssg_mailbox_phone', 'tssg_mailbox_password', 'tssg_mailbox_typed'];

    protected static function nonceAction(): string
    {
        return 'tssg_mailbox';
    }

    /**
     * Per-action tier, failing closed: the three a holder does for
     * their own mailbox are the field tier's, and anything else,
     * known or not, is a Works Admin's. The action is read the way
     * dispatch() routed it.
     */
    protected static function capability(): string
    {
        return in_array(self::dispatchedAction(), self::OWN_ACTIONS, true) ? Access::CAP_FIELD : Access::CAP_ADMIN;
    }

    protected static function actions(): array
    {
        return [
            'tssg_mailbox_servers'    => 'servers',
            'tssg_mailbox_connect'    => 'connect',
            'tssg_mailbox_test'       => 'test',
            'tssg_mailbox_automatic'  => 'automatic',
            'tssg_mailbox_disconnect' => 'disconnect',
            'tssg_mailbox_save'       => 'save',
            'tssg_mailbox_main'       => 'main',
            'tssg_mailbox_members'    => 'members',
            'tssg_mailbox_member'     => 'member',
            'tssg_mailbox_reassign'   => 'reassign',
            'tssg_mailbox_take_over'  => 'takeOver',
            'tssg_mailbox_phone'      => 'phone',
            'tssg_mailbox_password'   => 'newPassword',
            'tssg_mailbox_typed'      => 'typedBack',
            'tssg_mailbox_cut_off'    => 'cutOff',
            'tssg_mailbox_work'       => 'work',
            'tssg_mailbox_confirm'    => 'confirmWork',
            'tssg_mailbox_add_email'  => 'addEmail',
            'tssg_mailbox_teammates'  => 'teammates',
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
     * the mailbox the one automatic mail leaves through; kind,
     * shared, where the page says the mailbox is the business's; or
     * for, a person's id, to connect it as their work email (Set up
     * work email's second and third way).
     *
     * With none of the last three a new mailbox is shared and one
     * connected again stays whose it was. The answer to for carries
     * person, their Team row as it now stands.
     */
    public static function connect(): array
    {
        $for      = self::optionalInt('for');
        $default  = $for === 0 && self::optionalBool('automatic');
        $settings = [
            'address'   => trim(self::requireString('address')),
            'password'  => self::typedPassword(),
            'smtp_host' => self::optionalString('host'),
            'smtp_port' => self::optionalInt('port'),
            'username'  => self::optionalString('username'),
            'tls_name'  => self::optionalString('tls_name'),
            // The default mailbox is the whole business's
            'kind'      => $default || self::optionalKey('kind') === Mailbox::KIND_SHARED ? Mailbox::KIND_SHARED : '',
        ];

        if ($for > 0) {
            self::requireTeamMail();
        }

        $result  = $for > 0 ? TeamMail::connectFor($for, $settings) : Mailboxes::connect($settings);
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

        if ($default) {
            Mailboxes::chooseAutomatic($mailbox);
        }

        return ['connected' => true, 'mailbox' => Mailboxes::describe($mailbox)] + self::person($for);
    }

    /**
     * The password as it was typed. The page sends its bytes as hex,
     * which the sanitized read leaves alone, and Utils\TypedSecret
     * turns them back.
     */
    private static function typedPassword(): string
    {
        $password = TypedSecret::fromHex(self::requireString('password_hex'));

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
            // When it went, for the line that says so
            'at'     => FormatUtils::time(current_time('mysql')),
            'error'  => (string) $result['error'],
            'detail' => $result['detail'],
        ];
    }

    /** POST: id. Make default: automatic mail leaves through this mailbox from here on. A work email is refused. */
    public static function automatic(): array
    {
        $mailbox = self::mailbox();
        $refusal = Mailboxes::automaticRefusal($mailbox);

        if ($refusal !== null) {
            throw new AjaxException($refusal);
        }

        if (!Mailboxes::chooseAutomatic($mailbox)) {
            throw new AjaxException('The choice could not be saved. Try again.', 500);
        }

        return [
            'message' => $mailbox->address . ' is the default. Your emails leave through it.',
        ] + self::standing() + self::page();
    }

    /**
     * POST: id. Works forgets the mailbox's password and stops using
     * it. Nothing changes at the host.
     */
    public static function disconnect(): array
    {
        $mailbox = self::mailbox();
        $holder  = $mailbox->holderId();

        if (!Mailboxes::disconnect($mailbox)) {
            throw new AjaxException('The mailbox could not be disconnected. Try again.', 500);
        }

        return [
            'message' => $mailbox->address . ' is disconnected.',
        ] + self::standing() + self::person($holder) + self::page();
    }

    /**
     * POST: id; any of name, what the business calls the mailbox;
     * signature, as plain lines; sent_copy, append where Works adds
     * the copy of what a person sent to the Sent folder, server
     * where the provider keeps its own. A mailbox's page saves each
     * as it changes.
     */
    public static function save(): array
    {
        self::requireFeature(Access::FEATURE_MAIL);

        $mailbox = self::mailbox();
        $changes = [];

        if (self::hasPosted('name')) {
            $changes['name'] = self::optionalString('name');
        }

        if (self::hasPosted('signature')) {
            $changes['signature'] = self::optionalPlain('signature');
        }

        if (self::hasPosted('sent_copy')) {
            $changes['sent_copy'] = self::optionalKey('sent_copy');

            if (!in_array($changes['sent_copy'], [Mailbox::SENT_APPEND, Mailbox::SENT_SERVER], true)) {
                throw new AjaxException('Choose who keeps the copy of a sent email: Works, or the mailbox\'s provider.');
            }
        }

        // Auto-clean (MAIL.md, Part 15): the paid edition's, and one of
        // AutoClean::MONTHS, since it is what deletes from a server.
        if (self::hasPosted('auto_clean_months') && class_exists(AutoClean::class)) {
            $changes['auto_clean_months'] = self::optionalInt('auto_clean_months');

            if (!in_array($changes['auto_clean_months'], AutoClean::MONTHS, true)) {
                throw new AjaxException('Choose when auto-clean deletes old mail: Never, or after a number of months.');
            }
        }

        if ($changes === [] || !Mailboxes::update($mailbox, $changes)) {
            throw new AjaxException('The mailbox could not be saved. Try again.', 500);
        }

        $answer = ['message' => 'Saved.', 'mailbox' => Mailboxes::describe($mailbox)];

        // The line under auto-clean, drawn again as it now reads.
        if (isset($changes['auto_clean_months'])) {
            $answer['auto_clean'] = AutoClean::sentence($mailbox);
        }

        return $answer;
    }

    /**
     * POST: id, or off with no id. Make main: replies to automatic
     * email land in this shared mailbox from here on. off names
     * none, and replies go where they went before one was named.
     * The answer lists every mailbox again, since another lost the
     * mark.
     */
    public static function main(): array
    {
        self::requireFeature(Access::FEATURE_MAIL);

        if (self::optionalBool('off')) {
            if (!Mailboxes::noMain()) {
                throw new AjaxException('The choice could not be saved. Try again.', 500);
            }

            return [
                'message'   => 'No mailbox is the main one. Replies to automatic email go where they went before.',
                'mailboxes' => Mailboxes::listed(),
            ] + self::page();
        }

        $mailbox = self::mailbox();
        $refusal = Mailboxes::mainRefusal($mailbox);

        if ($refusal !== null) {
            throw new AjaxException($refusal);
        }

        if (!Mailboxes::makeMain($mailbox)) {
            throw new AjaxException('The choice could not be saved. Try again.', 500);
        }

        return [
            'message'   => $mailbox->address . ' is the main mailbox. Replies to automatic email land there.',
            'mailbox'   => Mailboxes::describe($mailbox),
            'mailboxes' => Mailboxes::listed(),
        ] + self::page();
    }

    // -- Whose it is

    /** POST: id. Who is on a shared mailbox, and who can still be put on it. */
    public static function members(): array
    {
        return self::membership(self::mailbox());
    }

    /**
     * POST: id, user_id, on. Puts a person on a shared mailbox, at
     * any Works role, or takes them off it. Taking someone off asks
     * nothing of the site's plan.
     */
    public static function member(): array
    {
        $mailbox = self::mailbox();
        $userId  = self::requireInt('user_id');
        $name    = UserSettings::displayName($userId) ?: 'A teammate';

        if (!self::optionalBool('on')) {
            if (!Mailboxes::removeMember($mailbox, $userId)) {
                throw new AjaxException('The change could not be saved. Try again.', 500);
            }

            return ['message' => $name . ' is off ' . $mailbox->address . '.'] + self::membership($mailbox);
        }

        self::requireFeature(Access::FEATURE_MAIL);

        $refusal = Mailboxes::memberRefusal($mailbox, $userId);

        if ($refusal !== null) {
            throw new AjaxException($refusal);
        }

        if (!Mailboxes::addMember($mailbox, $userId)) {
            throw new AjaxException('The change could not be saved. Try again.', 500);
        }

        return ['message' => $name . ' is on ' . $mailbox->address . '.'] + self::membership($mailbox);
    }

    /**
     * A shared mailbox's members and who can still be added, each a
     * list in the order it is drawn in.
     *
     * @return array{members: list<array{id: int, name: string, role: string}>, options: list<array{id: int, name: string}>, list: string}
     */
    private static function membership(Mailbox $mailbox): array
    {
        $options = [];

        foreach (Mailboxes::memberOptions($mailbox) as $userId => $name) {
            $options[] = ['id' => $userId, 'name' => $name];
        }

        $members = Mailboxes::members($mailbox);

        return [
            'members' => $members,
            'options' => $options,
            // The list as the mailbox's page draws it, where the build has the page
            'list'    => class_exists(MailboxesListController::class) ? tssg_works_render_view('admin.modules.mail.partials.mailbox-members', [
                'members'   => $members,
                'options'   => Mailboxes::memberOptions($mailbox),
                'mailboxId' => (int) $mailbox->id,
            ]) : '',
        ];
    }

    /**
     * POST: id, user_id. Reassign: hands the mailbox to a person as
     * their work email. Asks for the password again. The answer
     * carries person, the new holder's Team row, and previous, the
     * row of whoever held it before, where someone did.
     */
    public static function reassign(): array
    {
        self::requireFeature(Access::FEATURE_MAIL);

        $mailbox = self::mailbox();
        $userId  = self::requireInt('user_id');
        $from    = $mailbox->holderId();
        $refusal = Mailboxes::reassignRefusal($mailbox, $userId);

        if ($refusal !== null) {
            throw new AjaxException($refusal);
        }

        if (!Mailboxes::reassign($mailbox, $userId)) {
            throw new AjaxException('The mailbox could not be handed over. Try again.', 500);
        }

        return [
            'message'  => $mailbox->address . ' is ' . (UserSettings::displayName($userId) ?: 'a teammate') . '\'s work email now.',
            'mailbox'  => Mailboxes::describe($mailbox),
            'previous' => self::person($from)['person'] ?? null,
        ] + self::person($userId);
    }

    /**
     * POST: id. Take over: opens a person's work email to this Works
     * Admin for an hour. Asks for the password again, is logged, and
     * leaves the line its holder sees. until is when it closes.
     */
    public static function takeOver(): array
    {
        $mailbox = self::mailbox();

        Mailboxes::takeOver($mailbox);

        $until = FormatUtils::time($mailbox->takenOverUntil(get_current_user_id()));
        $shown = $mailbox->needsHolder() ? '' : ' ' . Mailboxes::whose($mailbox) . ' is shown that you opened it.';

        return [
            'message' => $mailbox->address . ' is open to you until ' . $until . '.' . $shown,
            'until'   => $until,
            'mailbox' => Mailboxes::describe($mailbox),
        ];
    }

    // -- A password for a phone

    /**
     * POST: id. What a phone is given to add the mailbox, for whoever
     * may open or manage it: servers, ports and username, how a new
     * password is come by, and never a password. can_set says this
     * person may press New password, and refusal why not; opened is
     * the line its last take over left, for its holder.
     */
    public static function phone(): array
    {
        $mailbox = self::ownOrManaged();
        $me      = get_current_user_id();
        $refusal = Mailboxes::passwordRefusal($mailbox, $me);

        return Mailboxes::phoneSetup($mailbox) + [
            'can_set' => $refusal === null,
            'refusal' => (string) $refusal,
            'opened'  => $mailbox->holderId() === $me ? Mailboxes::takeOverLine($mailbox) : '',
        ];
    }

    /**
     * POST: id. New password for a phone: a random one, set at the
     * host and answered here once, for a person's own work email or,
     * to a Works Admin, for a shared mailbox. Asks for the password
     * again. Where the host set none the answer is set false with
     * the sentence and the host's own words.
     */
    public static function newPassword(): array
    {
        // A mailbox this person may not open is answered as one that
        // is not there, before the refusal that names its holder
        // (SECURITY.md, SEC-159).
        $mailbox = self::ownOrManaged();
        $refusal = Mailboxes::passwordRefusal($mailbox, get_current_user_id());

        if ($refusal !== null) {
            throw new AjaxException($refusal, 403);
        }

        $made = Mailboxes::newPassword($mailbox);

        if ($made['password'] === null) {
            return ['set' => false, 'error' => $made['error'], 'detail' => $made['detail']];
        }

        return [
            'set'      => true,
            'address'  => (string) $mailbox->address,
            'password' => $made['password'],
            'message'  => 'This password is shown once. Every phone and mail app that had the old one is signed out.',
        ];
    }

    /**
     * POST: id, password_hex. A password changed at the host's own
     * page and typed back, by the mailbox's holder or a Works Admin.
     * Works keeps it only where the mailbox's server lets it in.
     */
    public static function typedBack(): array
    {
        $mailbox = self::ownOrManaged();
        $result  = Mailboxes::takePassword($mailbox, self::typedPassword());

        return [
            'kept'    => $result['success'],
            'error'   => (string) $result['error'],
            'detail'  => $result['detail'],
            'message' => $result['success'] ? 'Works has the new password of ' . $mailbox->address . '.' : '',
        ];
    }

    /**
     * POST: id. Change password: a new one nobody is shown, which
     * signs every device out of the mailbox, for a phone that is
     * lost or a person who has left. Asks for the password again. It
     * asks nothing of the site's plan, as taking access away never
     * does.
     */
    public static function cutOff(): array
    {
        $mailbox = self::mailbox();

        Reauth::demand();

        $refusal = Mailboxes::changePassword($mailbox);

        if ($refusal !== null) {
            return ['changed' => false, 'error' => $refusal];
        }

        return [
            'changed' => true,
            'message' => 'The password of ' . $mailbox->address . ' is changed. Every device that had the old one is signed out.',
        ];
    }

    // -- The Team tab

    /**
     * POST: user_id, name. Set up work email, Make a new one: the
     * part of the address before the at sign, on the business's
     * domain. With no user_id the mailbox is the business's, shared:
     * the Mailboxes page's Add a mailbox. The answer is TeamMail's, with
     * connected and, for a person, their Team cell.
     */
    public static function work(): array
    {
        self::requireTeamMail();

        $userId  = self::optionalInt('user_id');
        $address = strtolower(trim(self::requireString('name'))) . '@' . MailSetup::domain();
        $answer  = $userId > 0 ? TeamMail::setUp($userId, $address) : TeamMail::setUpShared($address);

        return ['connected' => $answer['mailbox'] !== null] + self::person($userId) + $answer;
    }

    /**
     * POST: user_id, or none for a shared mailbox; address, a mailbox
     * Works has just made; host, port and tls_name, its server and the
     * certificate name a Works Admin has just confirmed for it.
     */
    public static function confirmWork(): array
    {
        self::requireTeamMail();

        $userId  = self::optionalInt('user_id');
        $address = self::requireString('address');
        $pinned  = [
            'host'     => strtolower(trim(self::requireString('host'))),
            'port'     => self::optionalInt('port'),
            'tls_name' => strtolower(trim(self::requireString('tls_name'))),
        ];
        $answer  = $userId > 0 ? TeamMail::confirmSetUp($userId, $address, $pinned) : TeamMail::confirmShared($address, $pinned);

        return ['connected' => $answer['mailbox'] !== null] + self::person($userId) + $answer;
    }

    /**
     * POST: user_id, address. Add their email, for an account with
     * no address at all: the one the person already has, kept as
     * their WordPress account's.
     */
    public static function addEmail(): array
    {
        self::requireTeamMail();

        $userId  = self::requireInt('user_id');
        $refusal = TeamMail::addEmail($userId, trim(self::requireString('address')));

        if ($refusal !== null) {
            throw new AjaxException($refusal);
        }

        return ['message' => 'Saved.'] + self::person($userId);
    }

    /**
     * POST: roles, the roles ticked, as a list of role slugs;
     * pattern, first or first_last. A mailbox for each new teammate,
     * as the Mail tab sets it.
     */
    public static function teammates(): array
    {
        self::requireTeamMail();

        if (!TeamMail::keepOption(self::optionalKeyList('roles'), self::optionalKey('pattern'))) {
            throw new AjaxException('The choice could not be saved. Try again.', 500);
        }

        return ['message' => 'Saved.', 'roles' => TeamMail::newMemberRoles(), 'pattern' => TeamMail::pattern()];
    }

    // -- What every action shares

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
     * The mailbox the request names, where this person may open it
     * or is a Works Admin: the row's own answer, behind the field
     * tier the dispatch has checked. Anyone else is told what they
     * would be told of a mailbox that is not there.
     */
    private static function ownOrManaged(): Mailbox
    {
        $mailbox = self::mailbox();
        $me      = get_current_user_id();

        if (!$mailbox->canActOn('view', $me) && !$mailbox->canActOn('manage', $me)) {
            throw new AjaxException('That mailbox is no longer connected. Reload the page.', 404);
        }

        return $mailbox;
    }

    /**
     * Mail's paid feature, with the class that carries the Team
     * tab's part of it, or the lock's own refusal: the free edition
     * connects one mailbox and has no team.
     */
    private static function requireTeamMail(): void
    {
        self::requireFeature(Access::FEATURE_MAIL);

        if (!class_exists(TeamMail::class)) {
            throw new AjaxException(self::featureLockMessage(Access::FEATURE_MAIL), 403);
        }
    }

    /**
     * A person's Team row as it now stands, under person, and the
     * cell the Team tab and the wizard's Your team step draw from it,
     * under cell, for an answer that changed whose a mailbox is or a
     * person's address. Nothing for no person, and nothing in an
     * edition without the Team tab's part of Mail.
     *
     * @return array{person?: array<string, mixed>, cell?: string}
     */
    private static function person(int $userId): array
    {
        if ($userId <= 0 || !class_exists(TeamMail::class)) {
            return [];
        }

        $row = TeamMail::of($userId);

        return [
            'person' => $row,
            'cell'   => class_exists(TeamMail::class) ? tssg_works_render_view('admin.modules.mail.partials.team-email', ['mail' => $row]) : '',
        ];
    }

    /**
     * The Mailboxes page's rows as they stand after a change, for an
     * action posted from that page (from=mailboxes), which puts its
     * list back whole: which mailbox is the default or the main one,
     * and what each row offers, are never worked out in the browser.
     * The page's hint comes with them, since it names where replies
     * land. Nothing in an edition without the page.
     *
     * @return array{rows?: string, hint?: string}
     */
    private static function page(): array
    {
        if (self::optionalKey('from') !== 'mailboxes') {
            return [];
        }

        return class_exists(MailboxesListController::class) ? ['rows' => tssg_works_render_view('admin.modules.mail.partials.mailboxes-rows', [
            'mailboxes' => MailboxesListController::rows(),
        ]), 'hint' => tssg_works_render_view('admin.components.page-hint', [
            'text' => MailboxesListController::hint(),
            'icon' => 'info-outline',
        ])] : [];
    }

    /**
     * Settings > Mail as it stands after a change: the top, drawn from
     * the partial the page drew it from, the default mailbox or the
     * way into Mail setup with the sender's fields under it, the From
     * address where the default puts it (decision 190); the other
     * mailboxes, from theirs; the default's address; and the line
     * under the hourly limit. The checkup was
     * read against the mailbox before, so mailboxes.js has it run
     * afresh (MAIL.md, decision 66). Reading's Try again answers
     * with it too (MailReadingHandler). Where the Mailboxes pages
     * are here, others is the Mailboxes card that stands in the
     * list's place (decision 55).
     *
     * @return array{top: string, others: string, automatic: string, cap_note: string}
     */
    public static function standing(): array
    {
        $default = Mailboxes::automaticDescribed();
        $card    = class_exists(MailboxesListController::class) && MailboxesListController::cardApplies();
        $others  = $card ? self::card() : tssg_works_render_view('admin.modules.mail.partials.mailbox-list', [
            'mailboxes' => Mailboxes::others(),
            'automatic' => $default !== null,
        ]);

        return [
            'top'       => tssg_works_render_view('admin.modules.mail.partials.mail-default', [
                'automatic' => $default,
                'setupUrl'  => MailSetup::url(),
                'changeUrl' => MailSetup::url('addresses'),
                'testUrl'   => MailSetup::url('test'),
                'sender'    => SettingsController::mailSender(),
            ]),
            'others'    => $others,
            'automatic' => (string) ($default['address'] ?? ''),
            'cap_note'  => Mailboxes::capNote(),
        ];
    }

    /** The Mailboxes card, drawn where the build has the Mailboxes pages. */
    private static function card(): string
    {
        return class_exists(MailboxesListController::class) ? tssg_works_render_view('admin.modules.mail.partials.mail-mailboxes-card', MailboxesListController::card()) : '';
    }
}
