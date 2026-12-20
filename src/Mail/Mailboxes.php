<?php
// src/Mail/Mailboxes.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the
// exception is caught by the AJAX dispatch envelope and returned as JSON;
// it is never written into HTML.

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Mail\Hosts\HostMailboxes;
use TSSG\Works\Mail\Transports\SendResult;
use TSSG\Works\Mail\Transports\SmtpTransport;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Model\MailActivityLog;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Repository\MailboxMemberRepository;
use TSSG\Works\Repository\MailboxRepository;
use TSSG\Works\Repository\MessageLogRepository;
use TSSG\Works\Repository\MessageQueueRepository;
use TSSG\Works\Service\EmailService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Settings\UserSettingKeys;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Reauth;
use TSSG\Works\Utils\TypedSecret;

/**
 * The business's mailboxes (MAIL.md, Part 4): which are connected,
 * whose each is and who may open it, which one automatic mail leaves
 * through and which one replies to it land in, how much a mailbox may
 * still send this hour, and whether its server is to be left alone
 * for now. The one writer of a mailbox's row, of who is on it and of
 * the settings that name the automatic and the main mailbox, so every
 * rule about a row is here and a handler only asks.
 *
 * A mailbox is shared, with members, or personal, one person's work
 * email. A Works Admin manages both and reads a personal one only by
 * taking it over, which asks for their password again, is logged and
 * is shown to its holder. What a site does with more than one
 * mailbox is Mail's paid feature (Part 22): members, a main mailbox,
 * a work email and take over all answer with the lock's own sentence
 * without it (locked()), and a new password is changed at the host
 * and typed back.
 *
 * Nothing here answers with a password but newPassword(), once, to
 * the one person who may hold it. A row is handed to a page as
 * describe() gives it.
 */
final class Mailboxes
{
    /** The ports a mailbox's server takes mail on: TLS from the first byte, and STARTTLS. */
    public const SEND_PORTS = [465, 587];

    /**
     * How long reading leaves a mailbox at an outside provider between
     * visits, in minutes (MailSync). Each visit is a sign-in the
     * provider counts, and one a minute around the clock is far more
     * than a mail app makes: ten minutes is a desk mail app's usual
     * pace. A mailbox on the site's own host is read every minute.
     */
    public const READ_ELSEWHERE_EVERY = 10;

    /** How reading a mailbox stands, as describe() says it. */
    public const READING_STARTING   = 'starting';
    public const READING_READS      = 'reads';
    public const READING_PAUSED     = 'paused';
    public const READING_SENDS_ONLY = 'sends_only';

    /** The longest signature a mailbox keeps, in characters. */
    public const SIGNATURE_MOST = 2000;

    /**
     * How a mailbox is given a new password (passwordWay()): in one
     * press, where the web host's panel sets it; typed, where the
     * person changes it at the host's own page and types it back;
     * or elsewhere, at an outside provider's own account page.
     */
    public const PASSWORD_PRESS     = 'press';
    public const PASSWORD_TYPED     = 'typed';
    public const PASSWORD_ELSEWHERE = 'elsewhere';

    /** A mailbox that was disconnected while a page still showed it. */
    /**
     * What a kept failure says between its sentence and the server's
     * own words, and the reply code a row kept before 3.1.1 opens on
     * where it kept the words alone (failureParts()).
     */
    public const SAID          = ' The server said: ';
    private const SIGN_IN_CODE = '535';

    private const GONE = 'That mailbox is no longer connected. Reload the page.';

    /** A person who holds no Works role can be given no mailbox. */
    private const NO_ROLE = 'A mailbox is for someone with a Works role. Give this person one on the Team tab first.';

    /** The automatic mailbox as this request read it; false until it has. */
    private static Mailbox|null|false $automatic = false;

    /** The main mailbox as this request read it; false until it has. */
    private static Mailbox|null|false $main = false;

    /** @var array<int, Mailbox[]> a person's id => the mailboxes open to them, as this request read them */
    private static array $open = [];

    /** @var array<int, list<int>> a mailbox's id => the mailboxes its hour is counted with, as this request read them */
    private static array $counted = [];

    // -- Reading

    /** @return Mailbox[] the connected mailboxes, oldest first */
    public static function all(): array
    {
        return (new MailboxRepository())->connected();
    }

    /** A connected mailbox by id, or null: a disconnected one is in the trash and is not answered. */
    public static function find(int $id): ?Mailbox
    {
        $mailbox = $id > 0 ? Mailbox::find($id) : null;

        return $mailbox instanceof Mailbox && !$mailbox->isDeleted() ? $mailbox : null;
    }

    /**
     * The mailbox automatic mail leaves through, or null where none
     * is chosen. Read once a request: a queue run asks before every
     * send, and the mark a failed send leaves is on this same object,
     * so the sends after it see the rest without a second read.
     */
    public static function automatic(): ?Mailbox
    {
        if (self::$automatic === false) {
            $mailbox = self::find(Settings::int(SettingKeys::MAIL_AUTOMATIC_MAILBOX, 0));

            self::$automatic = $mailbox !== null && $mailbox->hasPassword() ? $mailbox : null;
        }

        return self::$automatic;
    }

    /**
     * The connected mailboxes Settings > Mail lists, described: every
     * one but the mailbox automatic mail leaves through, which the tab
     * draws by itself on top (MAIL.md, decision 54). With no default,
     * every connected mailbox. The page draws the list from it and so
     * does the answer to every action on a mailbox.
     *
     * @return list<array<string, mixed>>
     */
    public static function others(): array
    {
        $automatic = self::automatic();
        $others    = array_filter(
            self::all(),
            static fn (Mailbox $mailbox): bool => $automatic === null || (int) $mailbox->id !== (int) $automatic->id
        );

        return array_values(array_map([self::class, 'describe'], $others));
    }

    /** The automatic mailbox described, for the top of Settings > Mail, or null where there is none. */
    public static function automaticDescribed(): ?array
    {
        $mailbox = self::automatic();

        return $mailbox === null ? null : self::describe($mailbox);
    }

    /**
     * A mailbox as a page may hold it: where it is, whether Works made
     * it at the host, how it stands, with why it was not reached and
     * the server's own words apart (failureParts()), what the business
     * calls it, whose it is (whose()), whether it is the main one, its
     * signature and who keeps the copy of what a person sent, the line
     * its last take over left (takeOverLine()) and, for the Works
     * Admin who took it over, when that ends, and how reading it
     * stands (reading()). Never its password.
     *
     * @return array{id: int, address: string, name: string, source: string, made: bool, server: string, status: string,
     *         error: string, error_words: string, automatic: bool, main: bool, kind: string, whose: string, holder_id: int,
     *         needs_holder: bool, signature: string, sent_copy: string, opened: string, open_until: string,
     *         reading: string, reading_note: string, reading_words: string, reading_retry: bool}
     */
    public static function describe(Mailbox $mailbox): array
    {
        $main    = self::main();
        $failure = self::failureParts($mailbox->hasError() ? (string) ($mailbox->last_error ?? '') : '', (string) $mailbox->smtp_host);

        return [
            'id'           => (int) $mailbox->id,
            'address'      => (string) $mailbox->address,
            'name'         => $mailbox->name(),
            'source'       => (string) $mailbox->source,
            'made'         => $mailbox->madeByWorks(),
            'server'       => (string) $mailbox->smtp_host . ':' . (int) $mailbox->smtp_port,
            'status'       => (string) $mailbox->status,
            'error'        => $failure['sentence'],
            'error_words'  => $failure['words'],
            'automatic'    => (int) $mailbox->id === Settings::int(SettingKeys::MAIL_AUTOMATIC_MAILBOX, 0),
            'main'         => $main !== null && (int) $main->id === (int) $mailbox->id,
            'kind'         => $mailbox->isPersonal() ? Mailbox::KIND_PERSONAL : Mailbox::KIND_SHARED,
            'whose'        => self::whose($mailbox),
            'holder_id'    => $mailbox->holderId(),
            'needs_holder' => $mailbox->needsHolder(),
            'signature'    => (string) ($mailbox->signature ?? ''),
            'sent_copy'    => $mailbox->appendsSent() ? Mailbox::SENT_APPEND : Mailbox::SENT_SERVER,
            'opened'       => self::takeOverLine($mailbox),
            'open_until'   => $mailbox->takenOverUntil(get_current_user_id()),
        ] + self::reading($mailbox);
    }

    /**
     * Whose a mailbox is, as its row in the list says it: Shared, its
     * holder's name, or that it waits for one.
     */
    public static function whose(Mailbox $mailbox): string
    {
        if ($mailbox->isShared()) {
            return 'Shared';
        }

        if ($mailbox->needsHolder()) {
            return 'Needs a new holder';
        }

        return UserSettings::displayName($mailbox->holderId()) ?: 'A teammate';
    }

    /**
     * Every connected mailbox described, for the Mailboxes page: the
     * default first, then the main one, then the rest as they were
     * connected (MAIL.md, Part 10).
     *
     * @return list<array<string, mixed>>
     */
    public static function listed(): array
    {
        $rows  = array_map([self::class, 'describe'], self::all());
        $place = static fn (array $row): array => [!$row['automatic'], !$row['main'], $row['id']];

        usort($rows, static fn (array $a, array $b): int => $place($a) <=> $place($b));

        return $rows;
    }

    /**
     * The figures of the Mail tab's Mailboxes card: how many are
     * connected, how many of them are shared and how many the team's
     * own, and the addresses of any Works could not reach, to send
     * through or to read.
     *
     * @return array{connected: int, shared: int, personal: int, unreachable: list<string>}
     */
    public static function tally(): array
    {
        $tally = ['connected' => 0, 'shared' => 0, 'personal' => 0, 'unreachable' => []];

        foreach (self::all() as $mailbox) {
            $tally['connected']++;
            $tally[$mailbox->isPersonal() ? 'personal' : 'shared']++;

            if ($mailbox->hasError() || (string) ($mailbox->sync_error ?? '') !== '') {
                $tally['unreachable'][] = (string) $mailbox->address;
            }
        }

        return $tally;
    }

    /** A person's name as a sentence about a mailbox says it, or a teammate where their account says none. */
    private static function nameOf(int $userId): string
    {
        return ($userId > 0 ? UserSettings::displayName($userId) : '') ?: 'a teammate';
    }

    /**
     * How reading a mailbox stands, for its card (MAIL.md, Part 27):
     * what MailSync last wrote on the row, as a state and the
     * sentence under it. The state is '' where this site reads no
     * mailbox, and then nothing is drawn. Otherwise it is starting
     * until the first visit, reads after a visit that read (with the
     * pace of a mailbox at an outside provider, pace()), paused
     * where a visit failed within an hour of one that read, and
     * sends_only where none has read for longer, or ever: the mailbox
     * keeps sending, and the sentence says why it is not read.
     * reading_words are the server's own, where it gave any, which the
     * line draws under the sentence. reading_retry says a person may
     * ask for another try now.
     *
     * @return array{reading: string, reading_note: string, reading_words: string, reading_retry: bool}
     */
    private static function reading(Mailbox $mailbox): array
    {
        if (!Access::available(Access::FEATURE_MAIL)) {
            return ['reading' => '', 'reading_note' => '', 'reading_words' => '', 'reading_retry' => false];
        }

        $why  = (string) ($mailbox->sync_error ?? '');
        $read = (string) ($mailbox->last_synced_at ?? '');
        $now  = current_datetime();

        if ($why === '') {
            return [
                'reading'       => $read === '' ? self::READING_STARTING : self::READING_READS,
                'reading_note'  => $read === ''
                    ? 'Works starts reading this mailbox within a few minutes.'
                    : 'Works reads this mailbox' . self::pace($mailbox) . '. Last read ' . self::whenOf($read, $now) . '.',
                'reading_words' => '',
                'reading_retry' => false,
            ];
        }

        $again  = (string) ($mailbox->sync_after ?? '');
        $recent = $read !== '' && $read > $now->modify('-1 hour')->format('Y-m-d H:i:s');
        $parts  = self::failureParts($why, (string) ($mailbox->imap_host ?? ''));

        return [
            'reading'       => $recent ? self::READING_PAUSED : self::READING_SENDS_ONLY,
            'reading_note'  => $parts['sentence'] . ' Works tries again '
                . ($again > $now->format('Y-m-d H:i:s') ? self::whenOf($again, $now) : 'within a minute') . '.',
            'reading_words' => $parts['words'],
            'reading_retry' => true,
        ];
    }

    /**
     * How often, where it is not every minute: a mailbox at an outside
     * provider says its pace, so nobody waits on a reply or a bounce
     * that the next visit has yet to find.
     */
    private static function pace(Mailbox $mailbox): string
    {
        return $mailbox->isHosted() ? '' : ' every ' . self::READ_ELSEWHERE_EVERY . ' minutes';
    }

    /** A moment a row keeps, as a sentence says it: "at 2:14 pm" today, "on 3 December at 2:14 pm" on another day. */
    private static function whenOf(string $kept, \DateTimeImmutable $now): string
    {
        $time = 'at ' . FormatUtils::date($kept, 'g:i a');

        return substr($kept, 0, 10) === $now->format('Y-m-d')
            ? $time
            : 'on ' . FormatUtils::date($kept, 'j F') . ' ' . $time;
    }

    // -- Pacing

    /**
     * How many more emails the mailbox may send this hour (MAIL.md,
     * Pacing), or null where nothing holds it. 0 while its host has
     * turned email away for the hour (HostCaps::waitingUntil()). The
     * count is the domain's (decision 100): a web host counts its cap
     * for a whole domain, so every mailbox on one shares one count
     * (countedWith()).
     */
    public static function roomThisHour(Mailbox $mailbox): ?int
    {
        if (HostCaps::waitingUntil($mailbox) > 0) {
            return 0;
        }

        $limit = self::hourlyLimit($mailbox);

        return $limit === null ? null : max(0, $limit - self::sentThisHour($mailbox));
    }

    /**
     * What the mailbox and every mailbox counted with it sent in the
     * last hour: the Messages log's own rows, one a recipient; nothing
     * else keeps a tally.
     */
    public static function sentThisHour(Mailbox $mailbox): int
    {
        $since = wp_date('Y-m-d H:i:s', time() - HOUR_IN_SECONDS);

        return (new MessageLogRepository())->countForMailboxes(self::countedWith($mailbox), $since);
    }

    /**
     * The part of each hour a send to a list leaves to every other
     * email (MAIL.md, Pacing, decision 126): a fifth of the hourly
     * limit, rounded down, so a limit under 5 keeps none and a list
     * still moves. 0 where nothing holds the mailbox.
     */
    public static function keptFromLists(Mailbox $mailbox): int
    {
        $limit = self::hourlyLimit($mailbox);

        return $limit === null ? 0 : intdiv($limit, 5);
    }

    /**
     * The mailboxes whose sends count against this one's hour: itself
     * and every other on its domain, a disconnected one included,
     * since the host counted what it sent before it was. A mailbox at
     * a provider Works knows by name keeps its own count: Google
     * counts each account by itself, whatever domain its address is
     * on, and so stands outside its domain's.
     *
     * @return list<int>
     */
    private static function countedWith(Mailbox $mailbox): array
    {
        $id = (int) $mailbox->id;

        if (isset(self::$counted[$id])) {
            return self::$counted[$id];
        }

        $ids = [$id];

        if (!$mailbox->isAtProvider()) {
            foreach ((new MailboxRepository())->atDomain($mailbox->domain()) as $other) {
                if (!$other->isAtProvider()) {
                    $ids[] = (int) $other->id;
                }
            }
        }

        $ids = array_values(array_unique($ids));

        // A mailbox with no row yet is asked once and has no id to keep by
        if ($id > 0) {
            self::$counted[$id] = $ids;
        }

        return $ids;
    }

    /**
     * What the mailbox may send in an hour (MAIL.md, Pacing, decision
     * 125), or null where nothing holds it. A number typed under
     * Settings, Mail holds. Left empty, Works stays under the host's
     * own limit (HostCaps::heldTo()): a fifth under the figure the
     * host gave when it turned an email away, else under the one its
     * help pages give, else nothing until the host says. A provider's
     * own figure holds where it is lower, whichever it is, since a
     * provider sent more than it allows stops taking mail for a day.
     * For a mailbox on the business's domain the figure is the
     * domain's, shared as roomThisHour() counts it.
     */
    public static function hourlyLimit(Mailbox $mailbox): ?int
    {
        $typed  = Settings::int(SettingKeys::MAIL_HOURLY_LIMIT, 0);
        $limits = array_filter(
            [$typed > 0 ? $typed : HostCaps::heldTo($mailbox), ServerPresets::hourlyCap($mailbox)],
            static fn (int $figure): bool => $figure > 0
        );

        return $limits === [] ? null : min($limits);
    }

    /**
     * The line under Settings > Mail's hourly limit where the
     * automatic mailbox's provider allows fewer than a business may
     * type: the figure hourlyLimit() holds the mailbox to whatever the
     * field says. '' with no mailbox, or one at no provider that
     * publishes a figure.
     */
    public static function capNote(): string
    {
        $mailbox = self::automatic();
        $cap     = $mailbox !== null ? ServerPresets::hourlyCap($mailbox) : 0;

        if ($cap < 1) {
            return '';
        }

        return $mailbox->address . ' sends no more than ' . number_format_i18n($cap)
            . ' an hour whatever is typed here: its provider takes only so many in a day,'
            . ' and stops taking mail from a mailbox that goes over.';
    }

    /**
     * How many queued emails the hour is holding back right now, and
     * why, for the line the Queue tab says over its list: 'waiting'
     * while the host has turned email away for the hour, 'limit' while
     * the automatic mailbox has sent its hour's limit, when every
     * email whose time has come waits, and 'lists' while it has room
     * left only in the part of the hour a list leaves to every other
     * email, when a list's emails wait and the rest go. No emails with
     * no automatic mailbox, with nothing holding it, or while a list
     * still has room, when whatever is due leaves in the worker's next
     * run.
     *
     * @return array{emails: int, why: string}
     */
    public static function heldThisHour(): array
    {
        $mailbox = self::automatic();
        $room    = $mailbox !== null ? self::roomThisHour($mailbox) : null;

        if ($mailbox === null || $room === null || $room > self::keptFromLists($mailbox)) {
            return ['emails' => 0, 'why' => ''];
        }

        if ($room > 0) {
            return ['emails' => (new MessageQueueRepository())->countDueEmails(true), 'why' => 'lists'];
        }

        return [
            'emails' => (new MessageQueueRepository())->countDueEmails(),
            'why'    => HostCaps::waitingUntil($mailbox) > 0 ? 'waiting' : 'limit',
        ];
    }

    // -- The automatic mailbox

    /**
     * Make default. Automatic mail is the whole business's, so it
     * leaves through a shared mailbox and never through one person's
     * work email (automaticRefusal()).
     */
    public static function chooseAutomatic(Mailbox $mailbox): bool
    {
        if (self::automaticRefusal($mailbox) !== null) {
            return false;
        }

        self::$automatic = false;

        return Settings::set(SettingKeys::MAIL_AUTOMATIC_MAILBOX, (int) $mailbox->id);
    }

    /** Why a mailbox cannot be the default, as the sentence a person reads, or null where it can. */
    public static function automaticRefusal(Mailbox $mailbox): ?string
    {
        if ($mailbox->isDeleted()) {
            return self::GONE;
        }

        if ($mailbox->isPersonal()) {
            return $mailbox->address . ' is ' . self::possessive($mailbox) . ' work email, and automatic email is the whole'
                . ' business\'s. Make a shared mailbox the default.';
        }

        return null;
    }

    // -- The main mailbox

    /**
     * The shared mailbox replies to automatic email land in, or null
     * while none is named (MAIL.md, decisions 46 and 95). Nothing
     * names one but a Works Admin's Make main, so a site that updates
     * keeps the Reply-To it had. Read once a request: every send asks.
     */
    public static function main(): ?Mailbox
    {
        if (self::$main === false) {
            $mailbox = Access::available(Access::FEATURE_MAIL)
                ? self::find(Settings::int(SettingKeys::MAIL_MAIN_MAILBOX, 0))
                : null;

            self::$main = $mailbox !== null && $mailbox->isShared() && $mailbox->hasPassword() ? $mailbox : null;
        }

        return self::$main;
    }

    /** Why a mailbox cannot be the main one, as the sentence a person reads, or null where it can. */
    public static function mainRefusal(Mailbox $mailbox): ?string
    {
        if ($mailbox->isDeleted()) {
            return self::GONE;
        }

        if ($mailbox->isPersonal()) {
            return $mailbox->address . ' is ' . self::possessive($mailbox) . ' work email. Replies to automatic email are the'
                . ' whole business\'s to answer, so the main mailbox is a shared one.';
        }

        return self::locked();
    }

    /** Make main: replies to automatic email land in this mailbox from here on. */
    public static function makeMain(Mailbox $mailbox): bool
    {
        if (self::mainRefusal($mailbox) !== null || !Settings::set(SettingKeys::MAIL_MAIN_MAILBOX, (int) $mailbox->id)) {
            return false;
        }

        self::forgetRead();
        ActivityLog::recordAdmin($mailbox, MailActivityLog::ACTION_MAIN_NAMED, 'Made ' . $mailbox->address . ' the main mailbox.');

        return true;
    }

    /** No main mailbox: replies to automatic email go where they went before one was named. */
    public static function noMain(): bool
    {
        $mailbox = self::main();

        if (!Settings::delete(SettingKeys::MAIL_MAIN_MAILBOX)) {
            return false;
        }

        self::forgetRead();

        if ($mailbox !== null) {
            ActivityLog::recordAdmin($mailbox, MailActivityLog::ACTION_MAIN_CLEARED, $mailbox->address . ' is no longer the main mailbox.');
        }

        return true;
    }

    // -- Who may open what

    /**
     * Every mailbox a person may read and send as (MAIL.md, Part 4,
     * Who may open what): their own work email first, then the shared
     * ones they are on, or all of them for a Works Admin, the main
     * one leading, then any they have taken over while that lasts.
     * The Mail page's mailbox picker, the email modal's From and the
     * envelope all read this one list. Read once a request for a
     * person.
     *
     * @return Mailbox[]
     */
    public static function openTo(int $userId): array
    {
        if (isset(self::$open[$userId])) {
            return self::$open[$userId];
        }

        if (!Access::isFieldUser($userId)) {
            return self::$open[$userId] = [];
        }

        $main  = self::main();
        $own   = [];
        $first = [];
        $rest  = [];
        $taken = [];

        foreach (self::all() as $mailbox) {
            if (!$mailbox->canActOn('view', $userId)) {
                continue;
            }

            if ($mailbox->isPersonal()) {
                if ($mailbox->holderId() === $userId) {
                    $own[] = $mailbox;
                } else {
                    $taken[] = $mailbox;
                }
            } elseif ($main !== null && (int) $main->id === (int) $mailbox->id) {
                $first[] = $mailbox;
            } else {
                $rest[] = $mailbox;
            }
        }

        return self::$open[$userId] = array_merge($own, $first, $rest, $taken);
    }

    /** Whether a person may open any mailbox at all: the envelope is drawn for those who can. */
    public static function holds(int $userId): bool
    {
        return self::openTo($userId) !== [];
    }

    // -- Members of a shared mailbox

    /**
     * Who is on a shared mailbox, the first added first. A Works
     * Admin opens every shared mailbox and is on none.
     *
     * @return list<array{id: int, name: string, role: string}>
     */
    public static function members(Mailbox $mailbox): array
    {
        if ($mailbox->isPersonal()) {
            return [];
        }

        $members = [];

        foreach ((new MailboxMemberRepository())->userIdsOf((int) $mailbox->id) as $userId) {
            $members[] = [
                'id'   => $userId,
                'name' => UserSettings::displayName($userId) ?: 'A teammate',
                'role' => Access::tierLabelFor($userId),
            ];
        }

        return $members;
    }

    /**
     * Who can still be put on a shared mailbox, id => name: everyone
     * with a Works role who is neither on it nor a Works Admin.
     *
     * @return array<int, string>
     */
    public static function memberOptions(Mailbox $mailbox): array
    {
        $on = (new MailboxMemberRepository())->userIdsOf((int) $mailbox->id);

        return array_filter(
            UserSettings::fieldUserOptions(),
            static fn (int $userId): bool => !in_array($userId, $on, true) && !user_can($userId, Access::CAP_ADMIN),
            ARRAY_FILTER_USE_KEY
        );
    }

    /** Why a person cannot be put on a mailbox, as the sentence a person reads, or null where they can. */
    public static function memberRefusal(Mailbox $mailbox, int $userId): ?string
    {
        if ($mailbox->isDeleted()) {
            return self::GONE;
        }

        if ($mailbox->isPersonal()) {
            return $mailbox->address . ' is ' . self::possessive($mailbox) . ' work email, and a work email has one person.'
                . ' Members are for a shared mailbox.';
        }

        if (!Access::isFieldUser($userId)) {
            return self::NO_ROLE;
        }

        if (user_can($userId, Access::CAP_ADMIN)) {
            return self::nameOf($userId) . ' is a Works Admin, and a Works Admin opens every shared mailbox already.';
        }

        return self::locked();
    }

    /** Puts a person on a shared mailbox, at any Works role. */
    public static function addMember(Mailbox $mailbox, int $userId): bool
    {
        $repo = new MailboxMemberRepository();

        if (self::memberRefusal($mailbox, $userId) !== null) {
            return false;
        }

        if ($repo->isMember((int) $mailbox->id, $userId)) {
            return true;
        }

        if (!$repo->add((int) $mailbox->id, $userId, get_current_user_id())) {
            return false;
        }

        self::forgetRead();
        ActivityLog::recordAdmin($mailbox, MailActivityLog::ACTION_MEMBER_ADDED, 'Added ' . self::nameOf($userId) . ' to ' . $mailbox->address . '.');

        return true;
    }

    /** Takes a person off a shared mailbox. True where they are off it afterwards. */
    public static function removeMember(Mailbox $mailbox, int $userId): bool
    {
        $repo = new MailboxMemberRepository();

        if (!$repo->isMember((int) $mailbox->id, $userId)) {
            return true;
        }

        if (!$repo->remove((int) $mailbox->id, $userId)) {
            return false;
        }

        self::forgetRead();
        ActivityLog::recordAdmin($mailbox, MailActivityLog::ACTION_MEMBER_REMOVED, 'Removed ' . self::nameOf($userId) . ' from ' . $mailbox->address . '.');

        return true;
    }

    // -- Take over

    /** Why a person cannot take a mailbox over, as the sentence they read, or null where they can. */
    public static function takeOverRefusal(Mailbox $mailbox, int $userId): ?string
    {
        if ($mailbox->isDeleted()) {
            return self::GONE;
        }

        if (!user_can($userId, Access::CAP_ADMIN)) {
            return 'Only a Works Admin takes a mailbox over.';
        }

        if ($mailbox->isShared()) {
            return $mailbox->address . ' is a shared mailbox, which a Works Admin opens already.';
        }

        if ($mailbox->holderId() === $userId) {
            return $mailbox->address . ' is your own work email.';
        }

        return self::locked();
    }

    /**
     * Take over (MAIL.md, Part 4, decision 99): a Works Admin opens a
     * person's work email for Mailbox::TAKE_OVER_MINUTES, after
     * typing their own password again. The row keeps who and when,
     * which the holder is shown (takeOverLine()), and the activity
     * log keeps every one. When the time is up the mailbox closes to
     * them by itself (Mailbox::isTakenOverBy()), and opening it again
     * is another take over.
     *
     * @throws AjaxException with the refusal's sentence, or Reauth's own where the password is asked for
     */
    public static function takeOver(Mailbox $mailbox): void
    {
        $by      = get_current_user_id();
        $refusal = self::takeOverRefusal($mailbox, $by);

        if ($refusal !== null) {
            throw new AjaxException($refusal, 403);
        }

        Reauth::demand();

        $at = current_time('mysql');

        if (!(new MailboxRepository())->keepTakeOver((int) $mailbox->id, $by, $at)) {
            throw new AjaxException('The take over could not be saved. Try again.', 500);
        }

        $mailbox->opened_by = $by;
        $mailbox->opened_at = $at;

        self::forgetRead();
        ActivityLog::recordAdmin(
            $mailbox,
            MailActivityLog::ACTION_TAKEN_OVER,
            'Took over ' . $mailbox->address . ', ' . self::possessive($mailbox) . ' work email, for '
                . Mailbox::TAKE_OVER_MINUTES . ' minutes.'
        );
    }

    /**
     * The line a personal mailbox's holder sees of its last take
     * over, "Opened by Dana on 3 December", or '' where there was
     * none.
     */
    public static function takeOverLine(Mailbox $mailbox): string
    {
        $at = (string) ($mailbox->opened_at ?? '');

        if ($at === '' || !$mailbox->isPersonal()) {
            return '';
        }

        $by = (int) ($mailbox->opened_by ?? 0);

        return 'Opened by ' . ($by > 0 ? self::nameOf($by) : 'a Works Admin') . ' on ' . FormatUtils::date($at, 'j F');
    }

    // -- Reassign

    /** Why a mailbox cannot be handed to a person, as the sentence a person reads, or null where it can. */
    public static function reassignRefusal(Mailbox $mailbox, int $userId): ?string
    {
        if ($mailbox->isDeleted()) {
            return self::GONE;
        }

        if (!Access::isFieldUser($userId)) {
            return self::NO_ROLE;
        }

        if ($mailbox->holderId() === $userId) {
            return $mailbox->address . ' is ' . self::nameOf($userId) . '\'s already.';
        }

        return self::businessWide($mailbox) ?? self::locked();
    }

    /**
     * Reassign (MAIL.md, Part 4): hands a mailbox to a person as
     * their work email, when someone leaves or a shared mailbox turns
     * out to be one person's. It changes who reads a mailbox, so it
     * asks for the Works Admin's password as a take over does, and
     * any take over ends with it.
     *
     * The person it is taken from stops sending as it: where it was
     * the address their emails carried, that is cleared. The person
     * it is handed to takes it as that address where they had no
     * work email before, as Set up work email would have made it.
     * Members go, since a work email has one person.
     *
     * @throws AjaxException Reauth's own, where the password is asked for
     */
    public static function reassign(Mailbox $mailbox, int $userId): bool
    {
        if (self::reassignRefusal($mailbox, $userId) !== null) {
            return false;
        }

        Reauth::demand();

        $repo  = new MailboxRepository();
        $from  = $mailbox->holderId();
        $first = $repo->heldBy($userId) === [];

        if (!$repo->keepHolder((int) $mailbox->id, Mailbox::KIND_PERSONAL, $userId)) {
            return false;
        }

        if ($mailbox->isShared()) {
            (new MailboxMemberRepository())->removeMailbox((int) $mailbox->id);
        }

        $mailbox->kind      = Mailbox::KIND_PERSONAL;
        $mailbox->user_id   = $userId;
        $mailbox->opened_by = null;
        $mailbox->opened_at = null;

        self::releaseReplyAddress($from, (string) $mailbox->address);

        if ($first) {
            UserSettings::set(UserSettingKeys::USER_EMAIL, (string) $mailbox->address, $userId);
        }

        self::forgetRead();
        ActivityLog::recordAdmin(
            $mailbox,
            MailActivityLog::ACTION_REASSIGNED,
            'Handed ' . $mailbox->address . ($from > 0 ? ' from ' . self::nameOf($from) : '') . ' to ' . self::nameOf($userId) . '.'
        );

        return true;
    }

    /**
     * A personal mailbox whose holder is gone (MAIL.md, Part 4): it
     * waits for a new one, nothing deleted, and where it was the
     * address the person's emails carried, that is cleared. A row in
     * the trash is released too, so connecting the address again
     * does not bring it back as theirs.
     */
    public static function release(Mailbox $mailbox): bool
    {
        $from = $mailbox->holderId();

        if ($from === 0 || !(new MailboxRepository())->keepHolder((int) $mailbox->id, Mailbox::KIND_PERSONAL, null)) {
            return false;
        }

        $mailbox->user_id   = null;
        $mailbox->opened_by = null;
        $mailbox->opened_at = null;

        self::releaseReplyAddress($from, (string) $mailbox->address);
        self::forgetRead();

        if (!$mailbox->isDeleted()) {
            ActivityLog::recordAdmin(
                $mailbox,
                MailActivityLog::ACTION_HOLDER_LEFT,
                self::nameOf($from) . ' no longer holds ' . $mailbox->address . ', which waits for a new holder.'
            );
        }

        return true;
    }

    /** Clears the address a person's emails carry where it is this mailbox's: they no longer send as it. */
    private static function releaseReplyAddress(int $userId, string $address): void
    {
        if ($userId > 0 && strcasecmp(UserSettings::emailOverride($userId), $address) === 0) {
            UserSettings::delete(UserSettingKeys::USER_EMAIL, $userId);
        }
    }

    /**
     * Why a mailbox the whole business uses stays shared, or null
     * where it is neither the default nor the main one.
     */
    private static function businessWide(Mailbox $mailbox): ?string
    {
        if ($mailbox->isPersonal()) {
            return null;
        }

        if ((int) $mailbox->id === Settings::int(SettingKeys::MAIL_AUTOMATIC_MAILBOX, 0)) {
            return $mailbox->address . ' is the default mailbox, which every automatic email leaves through, so it stays'
                . ' shared. Make another mailbox the default first.';
        }

        if ((int) $mailbox->id === Settings::int(SettingKeys::MAIL_MAIN_MAILBOX, 0)) {
            return $mailbox->address . ' is the main mailbox, where replies to automatic email land, so it stays shared.'
                . ' Make another mailbox the main one first.';
        }

        return null;
    }

    // -- A mailbox's own settings

    /**
     * What a Works Admin sets on a mailbox's own page: any of name,
     * what the business calls it; signature, as plain lines; and
     * sent_copy, who keeps the copy of an email a person sent. Each
     * is cleaned here: the row takes no generic write.
     *
     * @param array{name?: string, signature?: string, sent_copy?: string} $changes
     */
    public static function update(Mailbox $mailbox, array $changes): bool
    {
        $columns = [];

        if (array_key_exists('name', $changes)) {
            $columns['display_name'] = mb_substr(sanitize_text_field((string) $changes['name']), 0, 255);
        }

        if (array_key_exists('signature', $changes)) {
            $columns['signature'] = mb_substr(trim(wp_strip_all_tags((string) $changes['signature'])), 0, self::SIGNATURE_MOST);
        }

        if (in_array($changes['sent_copy'] ?? '', [Mailbox::SENT_APPEND, Mailbox::SENT_SERVER], true)) {
            $columns['sent_copy'] = (string) $changes['sent_copy'];
        }

        // Auto-clean is the paid edition's, and the only setting that
        // deletes from a server, so a change to it is logged.
        $cleanWas = (int) ($mailbox->auto_clean_months ?? 0);

        if (array_key_exists('auto_clean_months', $changes) && class_exists(AutoClean::class)
            && in_array((int) $changes['auto_clean_months'], AutoClean::MONTHS, true)) {
            $columns['auto_clean_months'] = (string) (int) $changes['auto_clean_months'];
        }

        if ($mailbox->isDeleted() || !(new MailboxRepository())->keepProfile((int) $mailbox->id, $columns)) {
            return false;
        }

        foreach ($columns as $column => $value) {
            $mailbox->$column = $value === '' ? null : $value;
        }

        if (isset($columns['auto_clean_months']) && (int) $columns['auto_clean_months'] !== $cleanWas) {
            ActivityLog::recordAdmin($mailbox, MailActivityLog::ACTION_AUTO_CLEAN_SET, AutoClean::sentence($mailbox));
        }

        return true;
    }

    /**
     * Marks a shared mailbox as one an app takes the mail of (MAIL.md,
     * Part 11, A mailbox an app consumes), by the key the app lists in
     * mailConsumers(): Books' receipts@ is 'af.receipts'. One mailbox
     * holds a key at a time, so marking one clears the key from any
     * other. Null clears the mailbox's mark. False for a key no app
     * of this build lists, or a mailbox that is no shared one.
     */
    public static function consume(Mailbox $mailbox, ?string $key): bool
    {
        $key  = $key !== null && $key !== '' ? $key : null;
        $repo = new MailboxRepository();

        if ($mailbox->isDeleted() || ($key !== null && (!isset(Seams::consumers()[$key]) || !$mailbox->isShared()))) {
            return false;
        }

        if ($key !== null) {
            foreach (self::all() as $other) {
                if ((int) $other->id !== (int) $mailbox->id && (string) ($other->consumer ?? '') === $key) {
                    $repo->keepConsumer((int) $other->id, null);
                }
            }
        }

        if (!$repo->keepConsumer((int) $mailbox->id, $key)) {
            return false;
        }

        $mailbox->consumer = $key;

        return true;
    }

    /**
     * What an email written as the mailbox ends with, as plain lines:
     * the mailbox's own signature where it has one, else the writer's
     * sign-off from My Profile. {sender_name} in either is the
     * writer's name, by the rule every email's is (MergeTags): what
     * they set on My Profile, then the business's. Plain text, which
     * whoever prints it escapes.
     */
    public static function signatureOf(Mailbox $mailbox, int $userId): string
    {
        $own  = trim((string) ($mailbox->signature ?? ''));
        $text = $own !== '' ? $own : UserSettings::signoff($userId > 0 ? $userId : null);
        $name = ($userId > 0 ? UserSettings::displayNameOverride($userId) : '')
            ?: Settings::companyName()
            ?: Settings::siteTitle();

        return str_replace('{sender_name}', $name, $text);
    }

    // -- A password for a phone

    /**
     * How a mailbox is given a new password (MAIL.md, Part 5, Phone
     * setup): one press where the web host's panel sets it, typed
     * back where the person changes it at the host's own page, and
     * elsewhere for a mailbox at an outside provider, which is an
     * account a mail app already knows.
     */
    public static function passwordWay(Mailbox $mailbox): string
    {
        if ($mailbox->isAtProvider()) {
            return self::PASSWORD_ELSEWHERE;
        }

        return class_exists(HostMailboxes::class)
            && Access::available(Access::FEATURE_MAIL)
            && HostMailboxes::has((string) $mailbox->address)
                ? self::PASSWORD_PRESS
                : self::PASSWORD_TYPED;
    }

    /**
     * What a phone is given to add the mailbox: its servers, ports
     * and username, how a new password is come by, and the sentence
     * the screen says before one is set. No password.
     *
     * @return array{address: string, username: string, incoming: array{host: string, port: int, security: string},
     *         outgoing: array{host: string, port: int, security: string}, way: string, note: string}
     */
    public static function phoneSetup(Mailbox $mailbox): array
    {
        $way = self::passwordWay($mailbox);

        return [
            'address'  => (string) $mailbox->address,
            'username' => (string) $mailbox->username,
            // Where reading found the mailbox, or the usual place until it has
            'incoming' => [
                'host'     => (string) ($mailbox->imap_host ?: $mailbox->smtp_host),
                'port'     => (int) ($mailbox->imap_port ?: 993),
                'security' => (string) ($mailbox->imap_security ?: Mailbox::SECURITY_IMPLICIT),
            ],
            'outgoing' => [
                'host'     => (string) $mailbox->smtp_host,
                'port'     => (int) $mailbox->smtp_port,
                'security' => (string) $mailbox->smtp_security,
            ],
            'way'      => $way,
            'note'     => match ($way) {
                self::PASSWORD_PRESS => 'A new password signs out every phone and mail app that has the old one.',
                self::PASSWORD_TYPED => 'Change the password at your web host, then type the new one here so Works keeps'
                    . ' reading the mailbox. Every phone and mail app that has the old one is signed out.',
                default              => 'This mailbox is at an outside provider, so it is already an account a mail app'
                    . ' knows. Its password is changed there.',
            },
        ];
    }

    /**
     * Why a person is not given a mailbox's password, as the sentence
     * they read, or null where they are (Part 5, Who may): the holder
     * of a personal mailbox, for their own, and a Works Admin for a
     * shared one, who hands it to whoever should have it. A Works
     * Admin is never given a person's: they change it, which signs
     * every device out, or take the mailbox over.
     */
    public static function passwordRefusal(Mailbox $mailbox, int $userId): ?string
    {
        if ($mailbox->isDeleted() || $userId <= 0) {
            return self::GONE;
        }

        if ($mailbox->needsHolder()) {
            return $mailbox->address . ' waits for a new holder. Hand it to someone first, and its password is theirs to set.';
        }

        if ($mailbox->isPersonal()) {
            return $mailbox->holderId() === $userId
                ? null
                : 'The password of ' . $mailbox->address . ' is ' . self::possessive($mailbox) . ' own. A Works Admin can'
                    . ' change it, which signs out every device, or take the mailbox over.';
        }

        return user_can($userId, Access::CAP_ADMIN)
            ? null
            : 'A Works Admin sets the password of a shared mailbox and hands it to whoever should have it.';
    }

    /**
     * New password for a phone (decision 41): a random one, set at
     * the host, kept encrypted and answered here once. It is written
     * to no log and to no row but the mailbox's own, encrypted, and
     * nothing can read it back: another press makes another. It asks
     * for the person's own password first (Reauth).
     *
     * Where no password was set, error says why in a sentence and
     * detail holds the host's own words.
     *
     * @return array{password: ?string, error: string, detail: string}
     * @throws AjaxException Reauth's own, where the password is asked for
     */
    public static function newPassword(Mailbox $mailbox): array
    {
        $refusal = self::passwordRefusal($mailbox, get_current_user_id()) ?? self::hostRefusal($mailbox);

        // One press is Mail's paid feature, as Create is. Without it
        // the password is changed at the host and typed back.
        if ($refusal === null && !Access::available(Access::FEATURE_MAIL)) {
            $refusal = self::typedInstead($mailbox);
        }

        if ($refusal !== null) {
            return self::noPassword($refusal);
        }

        Reauth::demand();

        $made = self::renewPassword($mailbox);

        if ($made['password'] !== null) {
            ActivityLog::recordAdmin(
                $mailbox,
                MailActivityLog::ACTION_PASSWORD_SET,
                'Set a new password for ' . $mailbox->address . ', shown once. Every device that had the old one is signed out.'
            );
        }

        return $made;
    }

    /**
     * Change password (Part 5): the same new password with nobody
     * shown it, which is how a Works Admin signs every device out of
     * a mailbox when a phone is lost or a person leaves. Null where
     * it changed, else the sentence that says why not.
     *
     * It asks nothing of who presses and nothing of the site's plan:
     * a person who has left is cut off whoever took their role away
     * and whatever the license says (TeamMail::departed()). The
     * handler that offers the press holds it to a Works Admin.
     */
    public static function changePassword(Mailbox $mailbox): ?string
    {
        if ($mailbox->isDeleted()) {
            return self::GONE;
        }

        $made = self::renewPassword($mailbox);

        if ($made['password'] === null) {
            return $made['error'];
        }

        ActivityLog::recordAdmin(
            $mailbox,
            MailActivityLog::ACTION_PASSWORD_CHANGED,
            'Changed the password of ' . $mailbox->address . '. Every device that had the old one is signed out.'
        );

        return null;
    }

    /**
     * A password typed back (Part 5): where the host gives Works no
     * way to set one, the person changes it at the host's own page
     * and types the new one here. Works signs in with it on the
     * mailbox's own server and keeps it only where that server lets
     * it in, as connecting does. Whoever types a mailbox's password
     * already has it, so this is its holder's and a Works Admin's,
     * who changes it at the host when a phone is lost.
     *
     * @return array{success: bool, error: ?string, detail: string}
     */
    public static function takePassword(Mailbox $mailbox, #[\SensitiveParameter] string $password): array
    {
        $by = get_current_user_id();

        if ($mailbox->isDeleted()) {
            return ['success' => false, 'error' => self::GONE, 'detail' => ''];
        }

        if ($by <= 0 || ($mailbox->holderId() !== $by && !user_can($by, Access::CAP_ADMIN))) {
            return [
                'success' => false,
                'error'   => 'The password of ' . $mailbox->address . ' is typed by whoever holds the mailbox, or by a Works Admin.',
                'detail'  => '',
            ];
        }

        if ($password === '') {
            return ['success' => false, 'error' => 'Type the new password of ' . $mailbox->address . '.', 'detail' => ''];
        }

        $signedIn = SmtpTransport::for(self::withPassword($mailbox, $password))->signIn();

        if (!$signedIn->isSent()) {
            return ['success' => false, 'error' => self::plainly($signedIn, $mailbox), 'detail' => $signedIn->words];
        }

        if (!self::keepPassword($mailbox, $password)) {
            return ['success' => false, 'error' => 'The password signed in, and Works could not save it. Try again.', 'detail' => ''];
        }

        ActivityLog::recordAdmin(
            $mailbox,
            MailActivityLog::ACTION_PASSWORD_CHANGED,
            'Took a new password typed for ' . $mailbox->address . '.'
        );

        return ['success' => true, 'error' => null, 'detail' => ''];
    }

    /**
     * Sets a new random password at the host and keeps it. Where the
     * host's answer was lost on the way back, the new password is
     * tried on the mailbox's own server, which says whether it took.
     *
     * @return array{password: ?string, error: string, detail: string}
     */
    private static function renewPassword(Mailbox $mailbox): array
    {
        $refusal = self::hostRefusal($mailbox);

        if ($refusal !== null) {
            return self::noPassword($refusal);
        }

        $made = HostMailboxes::renew((string) $mailbox->address);

        if ($made['password'] === null) {
            return self::noPassword($made['error'], $made['detail']);
        }

        if (!$made['sure'] && !SmtpTransport::for(self::withPassword($mailbox, $made['password']))->signIn()->isSent()) {
            return self::noPassword($made['error'], $made['detail']);
        }

        if (!self::keepPassword($mailbox, $made['password'])) {
            return self::noPassword('The password of ' . $mailbox->address . ' changed at your web host, and Works could not'
                . ' save it. Press again to set another.');
        }

        return ['password' => $made['password'], 'error' => '', 'detail' => ''];
    }

    /**
     * Why the web host is not asked to set a mailbox's password, said
     * without asking it, or null where it is: a mailbox at an outside
     * provider is that provider's, and an edition without Create has
     * no panel to ask. Whether the panel knows the mailbox is its own
     * answer (HostMailboxes::renew()).
     */
    private static function hostRefusal(Mailbox $mailbox): ?string
    {
        if ($mailbox->isAtProvider()) {
            return $mailbox->address . ' is at an outside provider, and its password is changed there. Works never sets one.';
        }

        return class_exists(HostMailboxes::class) ? null : self::typedInstead($mailbox);
    }

    /** The sentence for a mailbox whose password Works does not set: it is changed at the host and typed back. */
    private static function typedInstead(Mailbox $mailbox): string
    {
        return 'Works cannot set the password of ' . $mailbox->address . ' at your web host. Change it there, then type'
            . ' the new one here.';
    }

    /**
     * Keeps a mailbox's new password, encrypted, by a write of its
     * own: the mailbox is in working order with it, so a send's rest
     * and a rest of reading both end, and the kept connection, which
     * signed in with the old one, is dropped.
     */
    private static function keepPassword(Mailbox $mailbox, #[\SensitiveParameter] string $password): bool
    {
        $mailbox->keepPassword($password);

        if (!(new MailboxRepository())->keepPassword((int) $mailbox->id, (string) $mailbox->password)) {
            return false;
        }

        $mailbox->status     = Mailbox::STATUS_ACTIVE;
        $mailbox->last_error = null;
        $mailbox->sync_error = null;
        $mailbox->sync_after = null;

        SmtpTransport::forget($mailbox);
        self::forgetRead();

        return true;
    }

    /**
     * A mailbox with no row that signs in as this one does, with
     * another password: a new password is tried on it, so a refusal
     * leaves the connected mailbox exactly as it was.
     */
    private static function withPassword(Mailbox $mailbox, #[\SensitiveParameter] string $password): Mailbox
    {
        $draft = new Mailbox([
            'address'       => (string) $mailbox->address,
            'smtp_host'     => (string) $mailbox->smtp_host,
            'smtp_port'     => (int) $mailbox->smtp_port,
            'smtp_security' => (string) $mailbox->smtp_security,
            'tls_name'      => $mailbox->tls_name,
            'username'      => (string) $mailbox->username,
        ]);

        $draft->keepPassword($password);

        return $draft;
    }

    /** @return array{password: null, error: string, detail: string} */
    private static function noPassword(string $error, string $detail = ''): array
    {
        return ['password' => null, 'error' => $error, 'detail' => $detail];
    }

    // -- What every rule above shares

    /**
     * The lock's sentence where this site's plan keeps one mailbox,
     * as a locked page says it, or null where Mail's paid feature is
     * here and licensed.
     */
    public static function locked(): ?string
    {
        if (Access::available(Access::FEATURE_MAIL)) {
            return null;
        }

        return Access::featureTitle(Access::FEATURE_MAIL) . ' is a ' . ucfirst(Access::featureTier(Access::FEATURE_MAIL)) . ' feature.';
    }

    /** Whose a personal mailbox is, as a sentence says it: "Sam Rivera's", or "a teammate's" while it waits for one. */
    private static function possessive(Mailbox $mailbox): string
    {
        return self::nameOf($mailbox->holderId()) . '\'s';
    }

    /** What this request read of the mailboxes is read again: a row, a member or a setting changed. */
    private static function forgetRead(): void
    {
        self::$automatic = false;
        self::$main      = false;
        self::$open      = [];
        self::$counted   = [];
    }

    // -- Connecting

    /**
     * Connects a mailbox (MAIL.md, Part 5): signs in to it with what
     * was typed and keeps the row only where the server let Works in,
     * so no row ever holds a password that does not work. An address
     * has one live row. Connecting it again writes the new settings
     * over the old, and a row the address left in the trash is taken
     * back, so the Messages log names one mailbox for it.
     *
     * $settings holds address and password as typed, with smtp_host
     * and smtp_port as Discovery, a preset or the person gave them.
     * Where they apply it also holds tls_name (the name a Works Admin
     * confirmed for the server's certificate), username (where it is
     * not the address), source and host_adapter, and whose the
     * mailbox is: kind, shared or personal, with user_id, the holder
     * of a personal one. With no kind a new mailbox is shared and
     * one connected again stays whose it was (whoseAsked()); a kind
     * that would take a mailbox from its holder is refused before
     * the sign-in (whoseRefusal()).
     *
     * The answer's error is the sentence a person reads and detail
     * the server's own words. sign_in_refused says the server was
     * there and refused the password, so the caller tries no other
     * server and spends no second guess on this one. tls_names holds
     * the names on the server's certificate, where the one thing
     * wrong is that it is a valid certificate in another name: a
     * Works Admin is shown the first, and connecting again with it as
     * tls_name holds the server to it from then on (Part 17, The
     * server's name).
     *
     * Without Mail's paid feature a site sends through one mailbox:
     * the one connected disconnects any other and is chosen for
     * automatic mail.
     *
     * @param array<string, mixed> $settings
     * @return array{success: bool, error: ?string, detail: string, sign_in_refused: bool, tls_names: list<string>, mailbox: ?Mailbox}
     */
    public static function connect(array $settings): array
    {
        $address  = trim((string) ($settings['address'] ?? ''));
        $password = (string) ($settings['password'] ?? '');
        $host     = strtolower(trim((string) ($settings['smtp_host'] ?? '')));
        $port     = (int) ($settings['smtp_port'] ?? 0);
        $tlsName  = strtolower(trim((string) ($settings['tls_name'] ?? '')));

        if (!is_email($address)) {
            return self::notConnected('That is not an email address.');
        }

        if ($password === '') {
            return self::notConnected('Type the password of ' . $address . '.');
        }

        $refusal = self::serverRefusal($host, $port);
        if ($refusal !== null) {
            return self::notConnected($refusal);
        }

        if ($tlsName !== '' && !self::isCertificateName($tlsName)) {
            return self::notConnected($tlsName . ' is not a server name.');
        }

        $whose = self::whoseAsked($settings, $address);
        if (is_string($whose)) {
            return self::notConnected($whose);
        }

        $fields = [
            'address'       => $address,
            'source'        => ($settings['source'] ?? '') === Mailbox::SOURCE_HOST ? Mailbox::SOURCE_HOST : Mailbox::SOURCE_EXTERNAL,
            'host_adapter'  => sanitize_key((string) ($settings['host_adapter'] ?? '')) ?: null,
            'smtp_host'     => $host,
            'smtp_port'     => $port,
            'smtp_security' => $port === 587 ? Mailbox::SECURITY_STARTTLS : Mailbox::SECURITY_IMPLICIT,
            'tls_name'      => $tlsName !== '' ? $tlsName : null,
            'username'      => trim((string) ($settings['username'] ?? '')) ?: $address,
            // A mailbox that signs in is in working order, whatever
            // its row said before
            'status'        => Mailbox::STATUS_ACTIVE,
            'last_error'    => null,
            // Its server or its password may be new, so where it is
            // read is looked for again and any rest of reading is over
            'imap_host'     => null,
            'imap_port'     => null,
            'imap_security' => null,
            'sync_error'    => null,
            'sync_after'    => null,
        ];

        // The sign-in is made on a mailbox with no row, so a refusal
        // leaves a connected mailbox exactly as it was
        $draft = new Mailbox($fields);
        $draft->keepPassword($password);

        $signedIn = SmtpTransport::for($draft)->signIn(true);
        if (!$signedIn->isSent()) {
            return self::notConnected(
                self::plainly($signedIn, $draft),
                $signedIn->words,
                $signedIn->signInRefused,
                $signedIn->certificateNames
            );
        }

        $repo    = new MailboxRepository();
        $mailbox = $repo->connectedAt($address) ?? $repo->disconnectedAt($address);
        $habit   = ServerPresets::keepsSent($host) ? Mailbox::SENT_SERVER : Mailbox::SENT_APPEND;
        $shared  = false;

        if ($mailbox === null) {
            $mailbox             = $draft;
            $mailbox->created_by = get_current_user_id() ?: null;
            $mailbox->sent_copy  = $habit;
        } else {
            $shared = $mailbox->isShared();

            // Who keeps the Sent copy is the provider's habit, read
            // again only where the mailbox moved to another server:
            // on the same one, what its page was set to stands
            if ((string) $mailbox->smtp_host !== $host) {
                $mailbox->sent_copy = $habit;
            }

            foreach ($fields as $column => $value) {
                $mailbox->$column = $value;
            }

            $mailbox->keepPassword($password);

            // A mailbox taken back from the trash was not read while
            // it lay there. Reading starts again today, and what
            // arrived in between is not gone back for.
            if ($mailbox->isDeleted()) {
                $mailbox->read_since     = null;
                $mailbox->last_synced_at = null;
            }
        }

        $before = $mailbox->holderId();

        if ($whose !== null) {
            // A take over was of the holder there was
            if ($before !== $whose['user_id']) {
                $mailbox->opened_by = null;
                $mailbox->opened_at = null;
            }

            $mailbox->kind    = $whose['kind'];
            $mailbox->user_id = $whose['user_id'] ?: null;
        }

        if (($mailbox->isDeleted() && !$mailbox->restore()) || !$mailbox->save()) {
            return self::notConnected('The mailbox signed in, and Works could not save it. Try again.');
        }

        // A work email has one person, so who was on it while it was
        // shared goes with the change, and whoever held it before
        // stops sending as it
        if ($shared && $mailbox->isPersonal()) {
            (new MailboxMemberRepository())->removeMailbox((int) $mailbox->id);
        }

        if ($before !== $mailbox->holderId()) {
            self::releaseReplyAddress($before, $address);
        }

        SmtpTransport::forget($mailbox);
        self::forgetRead();

        // Without Mail's paid feature a site sends through one mailbox
        // (Part 22), so the one connected takes the place of any other
        if (!Access::available(Access::FEATURE_MAIL)) {
            foreach ($repo->connected() as $other) {
                if ((int) $other->id !== (int) $mailbox->id) {
                    self::disconnect($other);
                }
            }

            self::chooseAutomatic($mailbox);
        }

        return [
            'success'         => true,
            'error'           => null,
            'detail'          => '',
            'sign_in_refused' => false,
            'tls_names'       => [],
            'mailbox'         => $mailbox,
        ];
    }

    /**
     * Whose a mailbox being connected is to be, from what the caller
     * said: null where it said nothing, so a new mailbox is shared
     * and one connected again stays whose it was; the kind and the
     * holder where it did; or the sentence that says why not. A work
     * email is for someone with a Works role, and the default and the
     * main mailbox stay shared (businessWide()). Without Mail's paid
     * feature the one mailbox a site sends through is the business's.
     *
     * @param array<string, mixed> $settings
     * @return array{kind: string, user_id: int}|string|null
     */
    private static function whoseAsked(array $settings, string $address): array|string|null
    {
        $kind   = (string) ($settings['kind'] ?? '');
        $holder = (int) ($settings['user_id'] ?? 0);

        if (!Access::available(Access::FEATURE_MAIL)) {
            return ['kind' => Mailbox::KIND_SHARED, 'user_id' => 0];
        }

        if ($kind === '') {
            return null;
        }

        $refusal = self::whoseRefusal($address, $kind, $holder);
        if ($refusal !== null) {
            return $refusal;
        }

        return $kind === Mailbox::KIND_PERSONAL
            ? ['kind' => Mailbox::KIND_PERSONAL, 'user_id' => $holder]
            : ['kind' => Mailbox::KIND_SHARED, 'user_id' => 0];
    }

    /**
     * Why an address cannot be connected as $kind, as the sentence a
     * person reads, or null where it can: shared, or personal with
     * $userId its holder. A work email is for someone with a Works
     * role. The default and the main mailbox stay shared
     * (businessWide()). And connecting never takes a mailbox from the
     * person who holds it, to make it shared or to make it another
     * person's: that is Reassign, which asks for a password and is
     * logged. Whoever makes a mailbox at the host asks this first,
     * so none is made that could not then be kept.
     */
    public static function whoseRefusal(string $address, string $kind, int $userId = 0): ?string
    {
        if ($kind === '' || !Access::available(Access::FEATURE_MAIL)) {
            return null;
        }

        $connected = (new MailboxRepository())->connectedAt($address);
        $held      = $connected !== null && $connected->holderId() > 0;

        if ($kind !== Mailbox::KIND_PERSONAL) {
            return $held
                ? $address . ' is ' . self::possessive($connected) . ' work email, so it is not connected as a shared'
                    . ' mailbox. Reassign or disconnect it from its own page first.'
                : null;
        }

        if (!Access::isFieldUser($userId)) {
            return self::NO_ROLE;
        }

        if ($held && $connected->holderId() !== $userId) {
            return $address . ' is ' . self::possessive($connected) . ' work email. Reassign it from its own page.';
        }

        return $connected !== null ? self::businessWide($connected) : null;
    }

    /**
     * A password as a page sends it: the bytes of what was typed,
     * written as hex, since every read of a request is a sanitized one
     * and a password has to reach its server exactly as it was typed.
     * Null where it did not arrive whole. The decoding is
     * Utils\TypedSecret's, which the WordPress password asked for
     * again travels by too.
     */
    public static function passwordOf(string $hex): ?string
    {
        return TypedSecret::fromHex($hex);
    }

    /**
     * Sends one email from a mailbox to an address, by the mailbox's
     * own server and no other road, and says how it went: Mail
     * setup's Test. It is composed as automatic mail is, so what
     * arrives shows the sender, the Reply-To and the footer a client
     * will see. A resting mailbox is tried all the same, since the
     * person asking has usually just mended it. internet_id is the
     * Message-ID the email left under, which is how the checkup's
     * round trip finds it where it arrived.
     *
     * @return array{success: bool, error: ?string, detail: string, internet_id: string}
     */
    public static function test(Mailbox $mailbox, string $to): array
    {
        if (!is_email($to)) {
            return ['success' => false, 'error' => 'That is not an email address.', 'detail' => '', 'internet_id' => ''];
        }

        $address = (string) $mailbox->address;
        $result  = EmailService::sendThrough(
            $mailbox,
            $to,
            'Test email from ' . $address,
            '<p>This is a test from ' . esc_html(Settings::companyName() ?: Settings::siteTitle()) . '.</p>'
                . '<p>It left through ' . esc_html($address) . ', so that mailbox is set up to send.</p>'
        );

        self::note($mailbox, $result);

        return [
            'success'     => $result->isSent(),
            'error'       => $result->isSent() ? null : self::plainly($result, $mailbox),
            'detail'      => $result->words,
            'internet_id' => $result->internetId,
        ];
    }

    /**
     * Why Works will not connect to a server, as the sentence a
     * person reads, or null where it will (MAIL.md, Part 17, The
     * threats): a server name, a mail port, and no address inside a
     * private network but this machine's own, so a typed name cannot
     * send the site calling around its host's network. The address
     * rule is ClientResolver::publicIpv4()'s, with the one exception.
     */
    public static function serverRefusal(string $host, int $port): ?string
    {
        if (!self::isServerName($host)) {
            return ($host === '' ? 'The server' : $host) . ' is not a server name. It reads like mail.example.com.';
        }

        if (!in_array($port, self::SEND_PORTS, true)) {
            return 'Works sends on port 465 or 587. Port ' . $port . ' is neither.';
        }

        return self::addressRefusal($host);
    }

    /**
     * The same rule for where a server's name leads, whatever the
     * port: the name answers, and at no address inside a private
     * network but this machine's own. MailSync holds every name it
     * tries for reading to it.
     */
    public static function addressRefusal(string $host): ?string
    {
        $addresses = gethostbynamel($host) ?: [];
        if ($addresses === []) {
            return 'No server answers to the name ' . $host . '. Check its spelling.';
        }

        $own   = gethostbynamel((string) gethostname()) ?: [];
        $flags = FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;

        foreach ($addresses as $ip) {
            $public = filter_var($ip, FILTER_VALIDATE_IP, $flags) !== false;

            if (!$public && !str_starts_with($ip, '127.') && !in_array($ip, $own, true)) {
                return $host . ' is inside a private network, and Works does not connect there.';
            }
        }

        return null;
    }

    /** Whether a string is a name a server or a domain can go by: lower case, dotted, and no address. */
    public static function isServerName(string $host): bool
    {
        return strlen($host) <= 253
            && filter_var($host, FILTER_VALIDATE_IP) === false
            && preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $host) === 1;
    }

    /**
     * Whether a string is a name as a certificate writes one: a
     * server's, or every server under a domain as "*.example.com".
     */
    private static function isCertificateName(string $name): bool
    {
        return self::isServerName(str_starts_with($name, '*.') ? substr($name, 2) : $name);
    }

    /**
     * @param list<string> $tlsNames
     * @return array{success: bool, error: ?string, detail: string, sign_in_refused: bool, tls_names: list<string>, mailbox: ?Mailbox}
     */
    private static function notConnected(string $error, string $detail = '', bool $signInRefused = false, array $tlsNames = []): array
    {
        return [
            'success'         => false,
            'error'           => $error,
            'detail'          => $detail,
            'sign_in_refused' => $signInRefused,
            'tls_names'       => $tlsNames,
            'mailbox'         => null,
        ];
    }

    /** What went wrong with a sign-in or a send, as a person reads it. The server's own words travel beside it. */
    private static function plainly(SendResult $result, Mailbox $mailbox): string
    {
        $server = (string) $mailbox->smtp_host;

        return match (true) {
            HostCaps::said($result->words)   => 'Your host turned email from ' . $mailbox->domain() . ' away for the hour.',
            $result->signInRefused           => $server . ' refused the password. Check it and try again.',
            $result->certificateNames !== [] => $server . ' answers with a security certificate in another name, '
                . $result->certificateNames[0] . '.',
            $result->certificateFailed       => 'Works could not verify the security certificate of ' . $server
                . ' on port ' . (int) $mailbox->smtp_port . ', so it did not connect. The certificate may have'
                . ' expired or changed, or its issuer may be one this site\'s server does not trust.',
            $result->isUnreachable()         => 'Works could not reach ' . $server . ' on port ' . (int) $mailbox->smtp_port . '.',
            $result->addressRefused          => $server . ' would not take an email for that address. Check the address.',
            $result->isRefused()             => $server . ' refused the email.',
            default                          => $server . ' said to try again later.',
        };
    }

    /**
     * What went wrong with a send through a mailbox, as a row keeps
     * it: the sentence a person reads first (plainly()), then the
     * server's own words. A mailbox's row and an email's both keep
     * it, so neither shows a bare "535 5.7.8" (Grok's receipts of
     * 3.1.0-rc.1 and 3.1.1-rc.1).
     */
    public static function failure(SendResult $result, Mailbox $mailbox): string
    {
        $words = trim((string) $result->words);

        return self::plainly($result, $mailbox) . ($words !== '' ? self::SAID . $words : '');
    }

    /**
     * A failure a row keeps, as the sentence and the server's words a
     * page draws apart (partials.mail-server-words). A row kept before
     * 3.1.1 may hold the server's words alone, which open on its reply
     * code, and reads as a row kept now would.
     *
     * @return array{sentence: string, words: string}
     */
    public static function failureParts(string $kept, string $server): array
    {
        $kept = trim($kept);

        if (str_contains($kept, self::SAID)) {
            [$sentence, $words] = explode(self::SAID, $kept, 2);

            return ['sentence' => $sentence, 'words' => $words];
        }

        if (preg_match('/^[45]\d\d[\s-]/', $kept) === 1) {
            return [
                'sentence' => str_starts_with($kept, self::SIGN_IN_CODE)
                    ? $server . ' refused the password. Check it and try again.'
                    : 'Works could not send through ' . $server . ' the last time it tried.',
                'words'    => $kept,
            ];
        }

        return ['sentence' => $kept, 'words' => ''];
    }

    // -- Marks a send leaves

    /**
     * What a send through a mailbox says of the mailbox itself. A
     * server that could not be reached or signed in to starts the
     * rest (Mailbox::isResting()): its words are kept, the sends that
     * follow go by the site's mailer, and no page waits on a dead
     * server twice. A send that went through ends it. A refused or
     * put-off email says nothing of the mailbox.
     *
     * What is kept leads with what went wrong as a person reads it,
     * and the server's own words follow (failure()).
     */
    public static function note(Mailbox $mailbox, SendResult $result): void
    {
        if ($result->isUnreachable()) {
            $mailbox->status     = Mailbox::STATUS_ERROR;
            $mailbox->last_error = self::failure($result, $mailbox);
            $mailbox->save();

            Log::debug('[Mail] mailbox ' . (int) $mailbox->id . ' could not be reached and rests for ' . Mailbox::REST_MINUTES . ' minutes');

            return;
        }

        if ($result->isSent() && $mailbox->hasError()) {
            $mailbox->status     = Mailbox::STATUS_ACTIVE;
            $mailbox->last_error = null;
            $mailbox->save();
        }
    }

    // -- Disconnecting

    /**
     * Stop using a mailbox: the password Works kept is emptied, the
     * row goes to the trash, and where it was the automatic mailbox
     * that setting is cleared, so automatic mail goes by the site's
     * mailer until another is chosen. Where it was the main mailbox
     * that is cleared too, and replies to automatic email go where
     * they went before one was named. Nothing changes at the host;
     * the mailbox and its mail stay where they are, and a person
     * whose work email it was still has it in their own mail app.
     */
    public static function disconnect(Mailbox $mailbox): bool
    {
        $mailbox->keepPassword('');
        $mailbox->status     = Mailbox::STATUS_ACTIVE;
        $mailbox->last_error = null;

        if (!$mailbox->save() || !$mailbox->delete()) {
            return false;
        }

        if (Settings::int(SettingKeys::MAIL_AUTOMATIC_MAILBOX, 0) === (int) $mailbox->id) {
            Settings::delete(SettingKeys::MAIL_AUTOMATIC_MAILBOX);
        }

        if (Settings::int(SettingKeys::MAIL_MAIN_MAILBOX, 0) === (int) $mailbox->id) {
            Settings::delete(SettingKeys::MAIL_MAIN_MAILBOX);
        }

        SmtpTransport::forget($mailbox);
        self::forgetRead();

        return true;
    }
}
