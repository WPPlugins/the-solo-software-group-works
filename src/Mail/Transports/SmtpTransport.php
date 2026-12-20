<?php
// src/Mail/Transports/SmtpTransport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail\Transports;

defined('ABSPATH') || exit;

use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use TSSG\Works\Model\Mailbox;

/**
 * Signs in to a business mailbox and sends as it (MAIL.md, Part 8),
 * on the PHPMailer WordPress bundles. The instance is Works' own: no
 * other plugin's phpmailer_init hook reaches it, and the one wp_mail()
 * uses is never touched.
 *
 * The one class that opens a connection to send (Part 17). Every
 * connection is TLS, from the first byte or by STARTTLS before
 * anything else is said, at 1.2 or newer, with the certificate
 * checked against the name the mailbox pins. Nothing here can loosen
 * that, and every wait on the server is WAIT_SECONDS.
 *
 * What the server answered is read from the command it refused and
 * its code, never from a sentence: WordPress translates PHPMailer's
 * own sentences and every host words a refusal as it likes. The
 * class recorder() makes notes each refused command as it happens,
 * because PHPMailer keeps only the last error and clears it on the
 * way out.
 *
 * An email may name many people. The server answers for each of
 * them before it takes the email, so a send is sent where it took
 * the email for anyone, and the answer names each person it would
 * not take it for. PHPMailer calls that send failed, so the server's
 * own answer to the email is what is read. The To and Cc lines are
 * folded here (mailer()), the same on every PHPMailer WordPress has
 * bundled.
 *
 * One transport is kept a mailbox for the request with its
 * connection open, so a queue run signs in once. PHPMailer says
 * goodbye to the server when the request ends.
 */
final class SmtpTransport implements MailTransport
{
    /** Seconds to wait on the server for a connection or an answer. PHPMailer's own wait is five minutes. */
    private const WAIT_SECONDS = 10;

    /** The commands a sign-in is made of, as PHPMailer names them. */
    private const SIGN_IN = ['AUTH', 'User & Password', 'Username', 'Password'];

    /** The longest a server's words are kept. */
    private const WORDS_LENGTH = 500;

    /** The most names read off a certificate. A host's own can carry hundreds. */
    private const MOST_NAMES = 20;

    /** The most lines read of one answer before STARTTLS, and the longest line. */
    private const MOST_LINES  = 50;
    private const LINE_LENGTH = 1024;

    /** The length a line of an email's header keeps to where its words allow, in characters, its line ending apart (RFC 5322, 2.1.1). */
    private const HEADER_FOLD = 78;

    /** The longest the ids of a conversation are written, in characters. That header cannot be folded. */
    private const REFERENCES_LENGTH = 900;

    /** @var array<int, self> a mailbox's id => its transport */
    private static array $kept = [];

    private ?PHPMailer $mailer = null;

    /** The object recorder() made, which PHPMailer talks to the server through. */
    private ?object $server = null;

    private function __construct(private readonly Mailbox $mailbox)
    {
    }

    /**
     * A mailbox's transport, the same one for the whole request. A
     * mailbox with no row yet gets one of its own: connecting signs
     * in before the row is written.
     */
    public static function for(Mailbox $mailbox): self
    {
        $id = (int) $mailbox->id;

        if ($id === 0) {
            return new self($mailbox);
        }

        return self::$kept[$id] ??= new self($mailbox);
    }

    /** Drops a mailbox's kept transport and its connection: its row changed, or it was disconnected. */
    public static function forget(Mailbox $mailbox): void
    {
        $id = (int) $mailbox->id;

        if (isset(self::$kept[$id])) {
            self::$kept[$id]->mailer?->smtpClose();
            unset(self::$kept[$id]);
        }
    }

    // -- Sending

    public function send(OutgoingMail $mail): SendResult
    {
        $signedIn = $this->signIn();
        if (!$signedIn->isSent()) {
            return $signedIn;
        }

        // An email PHPMailer will not build is refused before any
        // server is asked, and no other road would take it either
        try {
            $this->write($mail);
            $this->mailer->preSend();
        } catch (\Throwable $e) {
            return SendResult::refused(self::clip($e->getMessage()));
        }

        $this->server->refusals = [];
        $this->server->taken    = false;

        try {
            $taken = $this->mailer->postSend();
            $said  = '';
        } catch (\Throwable $e) {
            $taken = false;
            $said  = $e->getMessage();
        }

        $refused = self::recipientsRefused($this->server->refusals);

        // PHPMailer answers no for an email the server took for some
        // of its people and not for others. Those it took it for have
        // the email, so the server's answer to the email itself decides.
        if ($taken || $this->server->taken) {
            return SendResult::sent($this->mailer->getLastMessageID(), $refused, $mail->keepCopy ? $this->copy() : '');
        }

        return self::answerTo(self::deciding($this->server->refusals), $said, $refused);
    }

    /**
     * Opens the connection and signs in, sending nothing: what a send
     * does first, and all that connecting a mailbox asks. The answer
     * is sent or unreachable. A connection already open is used as it
     * stands.
     *
     * $readCertificate is connecting's: where the server was refused
     * over the name on its certificate, the answer carries the names
     * the certificate does hold, for a Works Admin to confirm. A send
     * only fails.
     */
    public function signIn(bool $readCertificate = false): SendResult
    {
        $this->mailer ??= $this->build();

        $this->server->refusals = [];
        $this->server->faults   = [];

        try {
            $in   = $this->mailer->smtpConnect();
            $said = '';
        } catch (\Throwable $e) {
            $in   = false;
            $said = $e->getMessage();
        }

        if ($in) {
            return SendResult::sent();
        }

        foreach ($this->server->refusals as $refusal) {
            if (in_array($refusal['command'], self::SIGN_IN, true)) {
                return SendResult::unreachable(self::wordsOf($refusal, $said), true);
            }
        }

        // What PHP said of the socket or the certificate comes first:
        // the first warning names the cause, the ones after it only
        // say that the connection failed
        $fault = (string) ($this->server->faults[0] ?? '');
        if ($fault !== '') {
            $words = self::clip((string) preg_replace('/^[a-z_]+\(\): /', '', $fault));

            if (!self::isOfTheCertificate($fault)) {
                return SendResult::unreachable($words);
            }

            return SendResult::unverified(
                $words,
                $readCertificate && self::isOfTheName($fault) ? $this->certificateNames() : []
            );
        }

        $refused = array_filter(
            $this->server->refusals,
            static fn (array $refusal): bool => $refusal['command'] !== 'QUIT'
        );

        return SendResult::unreachable(self::wordsOf(end($refused) ?: null, $said));
    }

    // -- The server's certificate

    /**
     * Whether PHP refused the connection over the server's
     * certificate, and whether over the name on it alone. Both are
     * read from PHP's own warning, which nothing translates: a chain
     * that fails is "certificate verify failed", and a name is "Peer
     * certificate CN=... did not match" or a line like it.
     */
    private static function isOfTheCertificate(string $fault): bool
    {
        return stripos($fault, 'certificate') !== false;
    }

    private static function isOfTheName(string $fault): bool
    {
        return stripos($fault, 'peer certificate') !== false;
    }

    /**
     * The names on the certificate the mailbox's server presents,
     * where it is a valid certificate in another name than the
     * mailbox holds the server to (MAIL.md, Part 17, The server's
     * name). No check is loosened to read it: PHP hands over a
     * certificate whose chain it has verified even when the name then
     * fails, and never one whose chain fails, so an empty answer says
     * the fault is another. The connection is refused all the same,
     * and nothing is sent on it.
     *
     * @return list<string> the certificate's own name first, then the others it covers
     */
    private function certificateNames(): array
    {
        $mailbox = $this->mailbox;
        $context = stream_context_create([
            'ssl' => self::tlsOptions($mailbox) + ['capture_peer_cert' => true],
        ]);

        // Each of the two calls warns of the refusal this is here to read
        $server = @stream_socket_client(
            'tcp://' . $mailbox->smtp_host . ':' . (int) $mailbox->smtp_port,
            $code,
            $error,
            self::WAIT_SECONDS,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if ($server === false) {
            return [];
        }

        stream_set_timeout($server, self::WAIT_SECONDS);

        $certificate = null;

        if ((string) $mailbox->smtp_security !== Mailbox::SECURITY_STARTTLS || self::askedForTls($server)) {
            $in = @stream_socket_enable_crypto(
                $server,
                true,
                STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT
            );

            if ($in === false) {
                $certificate = stream_context_get_options($server)['ssl']['peer_certificate'] ?? null;
            }
        }

        // Let go as a socket is let go, both ways at once. The stream
        // itself is freed when this call returns.
        stream_socket_shutdown($server, STREAM_SHUT_RDWR);

        $read = $certificate === null ? false : openssl_x509_parse($certificate);
        if ($read === false) {
            return [];
        }

        $names = [(string) ($read['subject']['CN'] ?? '')];

        foreach (explode(',', (string) ($read['extensions']['subjectAltName'] ?? '')) as $entry) {
            $entry = trim($entry);

            if (str_starts_with($entry, 'DNS:')) {
                $names[] = substr($entry, 4);
            }
        }

        $names = array_filter(array_map('strtolower', $names), static fn (string $name): bool => $name !== '');

        return array_slice(array_values(array_unique($names)), 0, self::MOST_NAMES);
    }

    /**
     * Says what a mail app says before STARTTLS, on a connection just
     * opened: waits for the greeting, names itself, asks for TLS.
     * True where the server agreed. Each answer is read to its last
     * line and no further, and a server that talks on is left.
     *
     * @param resource $server
     */
    private static function askedForTls($server): bool
    {
        $host = (string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: 'localhost');

        foreach ([null, 'EHLO ' . $host, 'STARTTLS'] as $command) {
            // Written as to a socket, whole or not at all
            if ($command !== null && stream_socket_sendto($server, $command . "\r\n") !== strlen($command) + 2) {
                return false;
            }

            $code = '';

            for ($line = 0; $line < self::MOST_LINES; $line++) {
                $said = fgets($server, self::LINE_LENGTH);

                if ($said === false) {
                    return false;
                }

                // "250-" says more follows, "250 " that this line is the last
                if (strlen($said) >= 4 && $said[3] === ' ') {
                    $code = substr($said, 0, 3);
                    break;
                }
            }

            if ($code !== ($command === 'STARTTLS' || $command === null ? '220' : '250')) {
                return false;
            }
        }

        return true;
    }

    /**
     * What every connection to a mailbox's server is held to: TLS 1.2
     * or newer, the chain checked, and the name the mailbox pins.
     *
     * @return array<string, mixed>
     */
    private static function tlsOptions(Mailbox $mailbox): array
    {
        return [
            'peer_name'         => $mailbox->tlsName(),
            'verify_peer'       => true,
            'verify_peer_name'  => true,
            'allow_self_signed' => false,
            'min_proto_version' => STREAM_CRYPTO_PROTO_TLSv1_2,
        ];
    }

    // -- Reading the answer

    /**
     * The answer for a send the server did not take, from the first
     * command it refused (MAIL.md, What a transport answers). No
     * refusal on record, or one with no code, is a connection that
     * dropped.
     *
     * @param array{command: string, code: int, status: string, words: string}|null $refusal
     * @param list<array{address: string, words: string, bounced: bool}>            $refused each recipient the server refused
     */
    private static function answerTo(?array $refusal, string $said, array $refused = []): SendResult
    {
        $words = self::wordsOf($refusal, $said);

        if ($refusal === null || !self::isFinal($refusal['code'])) {
            return SendResult::retry($words);
        }

        return match ($refusal['command']) {
            'MAIL FROM' => SendResult::unreachable($words),
            'RCPT TO'   => SendResult::refused($words, self::isOfTheAddress($refusal['status']), $refused),
            default     => SendResult::refused($words),
        };
    }

    /**
     * The refusal that decides the answer for an email the server
     * took for nobody: the first, unless there is a recipient it may
     * yet take, one it refused for now and not for good. Then that
     * refusal decides, and the email is tried again.
     *
     * @param list<array{command: string, code: int, status: string, words: string, address: string}> $refusals
     * @return array{command: string, code: int, status: string, words: string, address: string}|null
     */
    private static function deciding(array $refusals): ?array
    {
        foreach ($refusals as $refusal) {
            if ($refusal['command'] === 'RCPT TO' && !self::isFinal($refusal['code'])) {
                return $refusal;
            }
        }

        return $refusals[0] ?? null;
    }

    /**
     * Each recipient the server refused, with its words for that
     * one. bounced says it refused the address itself and for good.
     *
     * @param list<array{command: string, code: int, status: string, words: string, address: string}> $refusals
     * @return list<array{address: string, words: string, bounced: bool}>
     */
    private static function recipientsRefused(array $refusals): array
    {
        $refused = [];

        foreach ($refusals as $refusal) {
            if ($refusal['command'] !== 'RCPT TO' || $refusal['address'] === '') {
                continue;
            }

            $refused[] = [
                'address' => strtolower($refusal['address']),
                'words'   => self::wordsOf($refusal, ''),
                'bounced' => self::isFinal($refusal['code']) && self::isOfTheAddress($refusal['status']),
            ];
        }

        return $refused;
    }

    /** Whether a reply code says no for good: 5xx. Anything else is not now, or no answer at all. */
    private static function isFinal(int $code): bool
    {
        return $code >= 500 && $code <= 599;
    }

    /**
     * Whether a refused recipient was refused for the address itself
     * (MAIL.md, Bounces): a status about the address or its mailbox,
     * 5.1.x or 5.2.x. A refusal with another status is about the
     * email, and one with none says nothing either way. A cPanel
     * server answers its hourly cap with a bare 550, and that is no
     * bounce.
     */
    private static function isOfTheAddress(string $status): bool
    {
        return str_starts_with($status, '5.1.') || str_starts_with($status, '5.2.');
    }

    /**
     * The server's own words for a refusal, behind its code and its
     * status. Where the server said nothing, PHPMailer's sentence.
     *
     * @param array{command: string, code: int, status: string, words: string}|null $refusal
     */
    private static function wordsOf(?array $refusal, string $said): string
    {
        $words = $refusal === null
            ? ''
            : trim(($refusal['code'] ?: '') . ' ' . $refusal['status'] . ' ' . $refusal['words']);

        if ($words === '') {
            $words = $said !== '' ? $said : 'The mail server stopped answering.';
        }

        return self::clip($words);
    }

    private static function clip(string $words): string
    {
        $words = trim((string) preg_replace('/\s+/', ' ', $words));

        return mb_substr($words, 0, self::WORDS_LENGTH);
    }

    // -- The mailer

    private function build(): PHPMailer
    {
        self::load();

        $mailbox = $this->mailbox;
        $mailer  = self::mailer();

        $this->server            = self::recorder();
        $this->server->Timelimit = self::WAIT_SECONDS;
        $mailer->setSMTPInstance($this->server);

        // The security is one of two, and a row that names neither
        // is reached as the stricter: there is no third way in
        $mailer->isSMTP();
        $mailer->Host          = (string) $mailbox->smtp_host;
        $mailer->Port          = (int) $mailbox->smtp_port;
        $mailer->SMTPSecure    = (string) $mailbox->smtp_security === Mailbox::SECURITY_STARTTLS
            ? PHPMailer::ENCRYPTION_STARTTLS
            : PHPMailer::ENCRYPTION_SMTPS;
        $mailer->SMTPAuth      = true;
        $mailer->Username      = (string) $mailbox->username;
        $mailer->Password      = $mailbox->password();
        $mailer->Timeout       = self::WAIT_SECONDS;
        $mailer->SMTPKeepAlive = true;
        $mailer->CharSet       = PHPMailer::CHARSET_UTF8;
        $mailer->Hostname      = (string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: '');

        // A blank suppresses the header that names the mailer
        $mailer->XMailer = ' ';

        $mailer->SMTPOptions = ['ssl' => self::tlsOptions($mailbox)];

        // An address EmailService took is one WordPress calls valid,
        // so PHPMailer is held to the same test, as wp_mail() holds it
        PHPMailer::$validator = static fn ($email): bool => (bool) is_email($email);

        return $mailer;
    }

    /** Puts one email on the kept mailer, in place of the last one. */
    private function write(OutgoingMail $mail): void
    {
        $mailer  = $this->mailer;
        $address = (string) $this->mailbox->address;

        // PHPMailer changes the encoding to suit a body and keeps the
        // change, so each email starts from the default
        $mailer->clearAllRecipients();
        $mailer->clearReplyTos();
        $mailer->clearCustomHeaders();
        $mailer->clearAttachments();
        $mailer->Encoding = PHPMailer::ENCODING_8BIT;

        // The mailbox is the header's sender and the envelope's:
        // a server lets a mailbox send as itself and as no one else
        $mailer->setFrom($address, $mail->fromName, false);
        $mailer->Sender = $address;

        foreach ($mail->toPeople() as $person) {
            $mailer->addAddress($person['address'], (string) ($person['name'] ?? ''));
        }

        foreach ($mail->cc as $person) {
            $mailer->addCC($person['address'], (string) ($person['name'] ?? ''));
        }

        foreach ($mail->bcc as $person) {
            $mailer->addBCC($person['address'], (string) ($person['name'] ?? ''));
        }

        if ($mail->replyTo !== '') {
            $mailer->addReplyTo($mail->replyTo);
        }

        // Works names the email itself, so the Messages log holds the
        // id a reply or a delivery report will quote. An email a person
        // wrote is known by its id before it leaves, and brings it.
        $mailer->MessageID = $mail->internetId !== ''
            ? $mail->internetId
            : '<' . bin2hex(random_bytes(16)) . '@' . $this->mailbox->domain() . '>';
        $mailer->Subject   = $mail->subject;
        $mailer->Body      = $mail->html;
        $mailer->isHTML(true);

        // The mailer is kept, so an email without its words in plain
        // text must not leave with the last one's
        $mailer->AltBody = $mail->text;

        foreach ($mail->headers as $name => $value) {
            $mailer->addCustomHeader($name, $value);
        }

        if ($mail->inReplyTo !== '') {
            $mailer->addCustomHeader('In-Reply-To', $mail->inReplyTo);
        }

        $references = self::fitted($mail->references);
        if ($references !== '') {
            $mailer->addCustomHeader('References', $references);
        }

        // A file that cannot be read is left off, as wp_mail() leaves it
        foreach ($mail->attachments as $path) {
            try {
                $mailer->addAttachment($path);
            } catch (MailerException) {
                continue;
            }
        }

        foreach ($mail->files as $file) {
            try {
                $mailer->addAttachment($file['path'], $file['name'], PHPMailer::ENCODING_BASE64, (string) ($file['type'] ?? ''));
            } catch (MailerException) {
                continue;
            }
        }
    }

    /**
     * The ids of the conversation before an email, as its References
     * header carries them. PHPMailer writes a header it is handed on
     * one line, so a long conversation keeps its first id, where it
     * began, and as many of its newest as the line holds.
     *
     * @param list<string> $ids oldest first
     */
    private static function fitted(array $ids): string
    {
        $ids = array_values(array_unique(array_filter($ids, static fn ($id): bool => is_string($id) && $id !== '')));

        if ($ids === []) {
            return '';
        }

        $first = array_shift($ids);
        $kept  = [];
        $room  = self::REFERENCES_LENGTH - strlen($first);

        foreach (array_reverse($ids) as $id) {
            $room -= strlen($id) + 1;

            if ($room < 0) {
                break;
            }

            array_unshift($kept, $id);
        }

        return implode(' ', array_merge([$first], $kept));
    }

    /**
     * The email as it last left, for the mailbox's own Sent folder.
     * Who was copied unseen is on no line of what the server was
     * sent, so that line leads the copy: the mailbox's own record
     * says everyone the email went to, as any mail app's does.
     */
    private function copy(): string
    {
        $unseen = $this->mailer->getBccAddresses();

        return ($unseen !== [] ? $this->mailer->addrAppend('Bcc', $unseen) : '') . $this->mailer->getSentMIMEMessage();
    }

    // -- A line of people

    /**
     * A header that names people, folded between them. RFC 5322 asks a
     * header's lines to keep to 78 characters and allows none over 998
     * (2.1.1), so a line ends before the person who would take it past
     * 78, and a person longer than that stands on a line of their own.
     * A name and its address are never parted: the line ends on the
     * comma after one person, and the next opens with the space that
     * says the header carries on. PHPMailer folds the same way from
     * 7.2.0, at 998, which left seven people in Cc on one line of 434
     * characters (Grok's receipt of 3.1.1-rc.1).
     *
     * Public for the class mailer() declares, which reaches nothing
     * private here.
     *
     * @param list<string> $people each as the header writes one: a bare address, or a name and its address in angle brackets
     */
    public static function folded(string $name, array $people, string $lineEnd = "\r\n"): string
    {
        $header = $name . ': ' . (string) array_shift($people);
        $length = strlen($header);

        foreach ($people as $person) {
            // Room is kept for the comma that ends this line, should
            // the person after this one be the one who does not fit
            if ($length + strlen(', ') + strlen($person) + strlen(',') > self::HEADER_FOLD) {
                $header .= ',' . $lineEnd . ' ' . $person;
                $length  = strlen(' ') + strlen($person);

                continue;
            }

            $header .= ', ' . $person;
            $length += strlen(', ') + strlen($person);
        }

        return $header . $lineEnd;
    }

    /**
     * WordPress's three PHPMailer files, as wp_mail() loads them.
     * Each is asked for by its class first: another plugin may have
     * declared one from a copy of its own.
     */
    private static function load(): void
    {
        if (!class_exists(PHPMailer::class, false)) {
            require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
        }

        if (!class_exists(SMTP::class, false)) {
            require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
        }

        if (!class_exists(MailerException::class, false)) {
            require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
        }
    }

    /**
     * PHPMailer with lines of people that fold. One email may name a
     * hundred people, and a header line longer than 998 characters is
     * refused or broken by the servers it passes. PHPMailer folds
     * between people from 7.2.0, at 998 characters, and WordPress 6.4
     * bundles 6.8.1, which writes them all on one line. So every such
     * line is written by folded(), at 78, the same on each. The class
     * is declared here, when it is first wanted, as recorder()'s is
     * and for the same reason.
     */
    private static function mailer(): PHPMailer
    {
        return new class (true) extends PHPMailer {
            public function addrAppend($type, $addr)
            {
                return SmtpTransport::folded((string) $type, array_map([$this, 'addrFormat'], (array) $addr), static::$LE);
            }
        };
    }

    /**
     * PHPMailer's SMTP class with a memory: each command the server
     * refused, with its code, its status where the server gave one
     * and its words, the address a refused recipient was, whether the
     * server took the email itself, and each warning PHP raised while
     * the connection was made. The class is declared here, when it is
     * first wanted, because its parent is WordPress's and is not
     * loaded until then.
     */
    private static function recorder(): object
    {
        return new class extends SMTP {
            /** @var list<array{command: string, code: int, status: string, words: string, address: string}> */
            public array $refusals = [];

            /** @var list<string> */
            public array $faults = [];

            /** Whether the server took the last email: its answer to the line that ends one. */
            public bool $taken = false;

            protected function sendCommand($command, $commandstring, $expect)
            {
                $taken = parent::sendCommand($command, $commandstring, $expect);

                if ($taken && $command === 'DATA END') {
                    $this->taken = true;
                }

                if (!$taken) {
                    $error = $this->getError();

                    $this->refusals[] = [
                        'command' => (string) $command,
                        'code'    => (int) ($error['smtp_code'] ?? 0),
                        'status'  => (string) ($error['smtp_code_ex'] ?? ''),
                        'words'   => trim((string) ($error['detail'] ?? '')),
                        // A recipient is named in angle brackets, alone
                        // or ahead of what the server is asked to report
                        'address' => $command === 'RCPT TO' && preg_match('/<([^>]*)>/', (string) $commandstring, $found) === 1
                            ? $found[1]
                            : '',
                    ];
                }

                return $taken;
            }

            protected function errorHandler($errno, $errmsg, $errfile = '', $errline = 0)
            {
                $this->faults[] = (string) $errmsg;

                parent::errorHandler($errno, $errmsg, $errfile, $errline);
            }
        };
    }
}
