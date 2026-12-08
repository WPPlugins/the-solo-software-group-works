<?php
// src/Mail/Mailboxes.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Mail\Transports\SendResult;
use TSSG\Works\Mail\Transports\SmtpTransport;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Repository\MailboxRepository;
use TSSG\Works\Repository\MessageLogRepository;
use TSSG\Works\Repository\MessageQueueRepository;
use TSSG\Works\Service\EmailService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\Log;

/**
 * The business's mailboxes (MAIL.md, Part 4): which are connected,
 * which one automatic mail leaves through, how much it may still send
 * this hour, and whether its server is to be left alone for now. The
 * one writer of a mailbox's row and of the setting that names the
 * automatic mailbox, so every rule about a row is here and a handler
 * only asks.
 *
 * Nothing here answers with a password. A row is handed to a page as
 * describe() gives it.
 */
final class Mailboxes
{
    /** What one mailbox may send in an hour until the business sets its own figure. */
    public const HOURLY_LIMIT = 100;

    /** The ports a mailbox's server takes mail on: TLS from the first byte, and STARTTLS. */
    public const SEND_PORTS = [465, 587];

    /** The longest password a page may send, in bytes. */
    private const PASSWORD_BYTES = 1024;

    /** The automatic mailbox as this request read it; false until it has. */
    private static Mailbox|null|false $automatic = false;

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
     * it at the host, how it stands and the server's last words, never
     * its password.
     *
     * @return array{id: int, address: string, source: string, made: bool, server: string, status: string, error: string, automatic: bool}
     */
    public static function describe(Mailbox $mailbox): array
    {
        return [
            'id'        => (int) $mailbox->id,
            'address'   => (string) $mailbox->address,
            'source'    => (string) $mailbox->source,
            'made'      => $mailbox->madeByWorks(),
            'server'    => (string) $mailbox->smtp_host . ':' . (int) $mailbox->smtp_port,
            'status'    => (string) $mailbox->status,
            'error'     => $mailbox->hasError() ? (string) ($mailbox->last_error ?? '') : '',
            'automatic' => (int) $mailbox->id === Settings::int(SettingKeys::MAIL_AUTOMATIC_MAILBOX, 0),
        ];
    }

    // -- Pacing

    /**
     * How many more emails the mailbox may send this hour (MAIL.md,
     * Pacing). What it sent is the Messages log's own rows for it in
     * the last hour, one a recipient; nothing else keeps a tally.
     */
    public static function roomThisHour(Mailbox $mailbox): int
    {
        $since = wp_date('Y-m-d H:i:s', time() - HOUR_IN_SECONDS);
        $sent  = (new MessageLogRepository())->countForMailbox((int) $mailbox->id, $since);

        return max(0, self::hourlyLimit($mailbox) - $sent);
    }

    /**
     * What the mailbox may send in an hour: the business's own
     * figure, or its provider's where that is lower, since a provider
     * that is sent more than it allows stops taking mail for a day.
     */
    public static function hourlyLimit(Mailbox $mailbox): int
    {
        $limit = max(1, Settings::int(SettingKeys::MAIL_HOURLY_LIMIT, self::HOURLY_LIMIT));
        $cap   = ServerPresets::hourlyCap($mailbox);

        return $cap > 0 ? min($limit, $cap) : $limit;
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
     * How many queued emails the hourly limit is holding back right
     * now: every email in the queue whose time has come, while the
     * automatic mailbox has no room. 0 with no automatic mailbox, and
     * 0 with room, when whatever is due leaves in the worker's next
     * run. The Queue tab says the figure over its list.
     */
    public static function heldThisHour(): int
    {
        $mailbox = self::automatic();

        if ($mailbox === null || self::roomThisHour($mailbox) > 0) {
            return 0;
        }

        return (new MessageQueueRepository())->countDueEmails();
    }

    // -- The automatic mailbox

    public static function chooseAutomatic(Mailbox $mailbox): bool
    {
        self::$automatic = false;

        return Settings::set(SettingKeys::MAIL_AUTOMATIC_MAILBOX, (int) $mailbox->id);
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
     * not the address), source and host_adapter.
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

        if ($mailbox === null) {
            $mailbox             = $draft;
            $mailbox->created_by = get_current_user_id() ?: null;
        } else {
            foreach ($fields as $column => $value) {
                $mailbox->$column = $value;
            }

            $mailbox->keepPassword($password);
        }

        if (($mailbox->isDeleted() && !$mailbox->restore()) || !$mailbox->save()) {
            return self::notConnected('The mailbox signed in, and Works could not save it. Try again.');
        }

        SmtpTransport::forget($mailbox);
        self::$automatic = false;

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
     * A password as a page sends it: the bytes of what was typed,
     * written as hex, since every read of a request is a sanitized one
     * and a password has to reach its server exactly as it was typed.
     * Null where it did not arrive whole.
     */
    public static function passwordOf(string $hex): ?string
    {
        $hex = strtolower($hex);

        return preg_match('/^([0-9a-f]{2}){1,' . self::PASSWORD_BYTES . '}$/', $hex) === 1 ? (string) hex2bin($hex) : null;
    }

    /**
     * Sends one email from a mailbox to an address, by the mailbox's
     * own server and no other road, and says how it went: Mail
     * setup's Test. It is composed as automatic mail is, so what
     * arrives shows the sender, the Reply-To and the footer a client
     * will see. A resting mailbox is tried all the same, since the
     * person asking has usually just mended it.
     *
     * @return array{success: bool, error: ?string, detail: string}
     */
    public static function test(Mailbox $mailbox, string $to): array
    {
        if (!is_email($to)) {
            return ['success' => false, 'error' => 'That is not an email address.', 'detail' => ''];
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
            'success' => $result->isSent(),
            'error'   => $result->isSent() ? null : self::plainly($result, $mailbox),
            'detail'  => $result->words,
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
            $result->signInRefused           => $server . ' refused the password. Check it and try again.',
            $result->certificateNames !== [] => $server . ' answers with a security certificate in another name, '
                . $result->certificateNames[0] . '.',
            $result->certificateFailed       => 'Works could not verify the security certificate of ' . $server
                . ' on port ' . (int) $mailbox->smtp_port . ', so it did not connect. The certificate may have'
                . ' expired or changed, or its issuer may be one this site\'s server does not trust.',
            $result->isUnreachable()         => 'Works could not reach ' . $server . ' on port ' . (int) $mailbox->smtp_port . '.',
            $result->addressRefused          => $server . ' would not take an email for that address. Check the address.',
            $result->isRefused()             => $server . ' refused the email.',
            default                          => $server . ' said to try again later. Try again in a few minutes.',
        };
    }

    // -- Marks a send leaves

    /**
     * What a send through a mailbox says of the mailbox itself. A
     * server that could not be reached or signed in to starts the
     * rest (Mailbox::isResting()): its words are kept, the sends that
     * follow go by the site's mailer, and no page waits on a dead
     * server twice. A send that went through ends it. A refused or
     * put-off email says nothing of the mailbox.
     */
    public static function note(Mailbox $mailbox, SendResult $result): void
    {
        if ($result->isUnreachable()) {
            $mailbox->status     = Mailbox::STATUS_ERROR;
            $mailbox->last_error = $result->words;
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
     * mailer until another is chosen. Nothing changes at the host;
     * the mailbox and its mail stay where they are.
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

        SmtpTransport::forget($mailbox);
        self::$automatic = false;

        return true;
    }
}
