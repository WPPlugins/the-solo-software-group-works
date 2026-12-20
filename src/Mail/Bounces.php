<?php
// src/Mail/Bounces.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Events\Events;
use TSSG\Works\Events\Mail\MailBounced;
use TSSG\Works\Model\MailAddress;
use TSSG\Works\Repository\MailAddressRepository;
use TSSG\Works\Utils\FormatUtils;

/**
 * What a bounce means for an address (MAIL.md, Part 8, Bounces), and
 * the one place an address is marked bounced or cleared. A bounce
 * reaches Works at the moment of sending, in both editions, and as a
 * delivery report afterwards, which the inbox reads. Both end here,
 * so one rule decides.
 *
 * The rule errs toward sending. A wrong mark would stop a client's
 * invoices, so only an answer that plainly says the address is dead
 * marks it: a status that means nothing else, or a provider's own
 * sentence where its status says less than its words. A full mailbox,
 * a server that judged the email spam and anything Works does not
 * recognise leave the address alone.
 */
final class Bounces
{
    /** The address is dead: no such address, no such domain, a closed mailbox. */
    public const HARD = 'hard';

    /** A full mailbox, try later, or a status Works does not know. */
    public const SOFT = 'soft';

    /** The receiving server refused the email itself. The address is fine. */
    public const TURNED_AWAY = 'turned_away';

    /** The statuses that say the address itself is dead. */
    private const DEAD = ['5.1.1', '5.1.2', '5.1.3', '5.1.10', '5.2.1'];

    /**
     * What a provider answers for an address that does not exist,
     * where its status does not say so. Each is the provider's own
     * sentence from a delivery report recorded on 11 December 2026
     * (bin/smoke/imap/checks/gmail.txt), and a sentence joins the
     * list only with its recording behind it. A sentence is matched
     * whole: the words Outlook.com opens with are any server's for
     * any refusal, and the code after them is what says the address
     * does not exist.
     */
    private const DEAD_SENTENCES = [
        // Outlook.com, with the status 5.5.0, which names no address.
        'Requested action not taken: mailbox unavailable (S2017062302)',
        // Yahoo, with "552 1", which holds no status at all.
        'Requested mail action aborted, mailbox not found',
    ];

    /** The longest a server's words are kept on a mark, in characters. */
    private const WORDS_LENGTH = 500;

    // -- What a bounce means

    /**
     * The kind of bounce a server's answer is.
     *
     * @param string $status the status a delivery report gives, or '' for a refusal at the moment of sending
     * @param string $words  the server's answer as it was kept: its reply code, its own status where it gave one, its sentence
     */
    public static function kind(string $status, string $words): string
    {
        $status = self::statusOf($status, $words);

        if (in_array($status, self::DEAD, true) || self::saysDead($words)) {
            return self::HARD;
        }

        return str_starts_with($status, '5.7.') ? self::TURNED_AWAY : self::SOFT;
    }

    /** Whether the server's words hold a sentence a provider gives only for an address that does not exist. */
    private static function saysDead(string $words): bool
    {
        foreach (self::DEAD_SENTENCES as $sentence) {
            if (stripos($words, $sentence) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * The status to go by. A report's own, unless it has none or the
     * one that says nothing (5.0.0, which Exim writes on every
     * failure it reports). Then it is the status the far server gave,
     * which stands in its answer behind the reply code.
     */
    private static function statusOf(string $status, string $words): string
    {
        if ($status !== '' && preg_match('/^\d\.0\.0$/', $status) !== 1) {
            return $status;
        }

        return preg_match('/^\d{3}[ -]([245]\.\d{1,3}\.\d{1,3})(?:\s|$)/', $words, $found) === 1
            ? $found[1]
            : $status;
    }

    /**
     * What a bounced send's row in the Messages log keeps of a
     * delivery report: the far server's words, with the status the
     * bounce is ruled by after them where the words do not open
     * with it, or that the email came back, where the server gave no
     * words. A status that says nothing (5.0.0) adds nothing to
     * words. Written here so kindOfLogged() reads the same kind back.
     */
    public static function logged(string $status, string $words): string
    {
        $ruling = self::statusOf($status, $words);

        if ($words === '') {
            return 'The email came back as undeliverable' . ($ruling !== '' ? ', status ' . $ruling : '') . '.';
        }

        $told = $ruling === ''
            || preg_match('/^\d\.0\.0$/', $ruling) === 1
            || preg_match('/^\d{3}[ -]' . preg_quote($ruling, '/') . '(?:\s|$)/', $words) === 1;

        return $told ? $words : $words . ' (status ' . $ruling . ')';
    }

    /**
     * The kind of bounce a send's row in the Messages log records,
     * from what logged() kept on it.
     */
    public static function kindOfLogged(string $kept): string
    {
        $status = preg_match('/(?:^The email came back as undeliverable, status |\(status )(\d\.\d{1,3}\.\d{1,3})[.)]$/', $kept, $found) === 1
            ? $found[1]
            : '';

        return self::kind($status, $kept);
    }

    // -- Marking and clearing

    /**
     * An email to an address bounced. Where the answer says the
     * address is dead, the address is marked. The kind is answered
     * either way, for the caller that words its own log.
     */
    public static function note(string $address, string $status, string $words): string
    {
        $kind = self::kind($status, $words);

        if ($kind === self::HARD) {
            self::mark($address, $words);
        }

        return $kind;
    }

    /**
     * Mark an address bounced, with the day and the server's words.
     * An address already marked keeps its mark with the newer day and
     * words, and nobody is told twice.
     */
    public static function mark(string $address, string $words): void
    {
        $address = self::normal($address);

        if ($address === '') {
            return;
        }

        $repo  = new MailAddressRepository();
        $row   = $repo->findByAddress($address) ?? new MailAddress(['address' => $address]);
        $known = $row->isBounced();

        if (!self::write($row, $words)) {
            // Another request made the address's row between the read
            // and the write, and the unique index kept this one out.
            $row = $repo->findByAddress($address);

            if ($row === null) {
                return;
            }

            $known = $row->isBounced();

            if (!self::write($row, $words)) {
                return;
            }
        }

        if (!$known) {
            Events::dispatch(new MailBounced(
                (int) $row->id,
                $address,
                (string) $row->bounce_reason,
                (string) $row->bounced_at
            ));
        }
    }

    private static function write(MailAddress $row, string $words): bool
    {
        $row->bounced_at    = current_datetime()->format('Y-m-d H:i:s');
        $row->bounce_reason = mb_substr(trim($words), 0, self::WORDS_LENGTH, 'UTF-8');

        return $row->save();
    }

    /**
     * Clear an address's mark: a person pressed Try again on its
     * record. True where there was a mark to clear.
     */
    public static function clear(string $address): bool
    {
        $row = self::markOf($address);

        if ($row === null) {
            return false;
        }

        $row->bounced_at    = null;
        $row->bounce_reason = null;

        return $row->save();
    }

    /**
     * Mail arrived from an address, which proves it lives. Only mail
     * that arrived after the bounce proves anything: an older email
     * met again in a folder says nothing of today.
     *
     * @param int $arrived when the mailbox's server took the email in
     */
    public static function proves(string $address, int $arrived): void
    {
        $row = self::markOf($address);

        if ($row !== null && (string) $row->bounced_at < wp_date('Y-m-d H:i:s', $arrived)) {
            self::clear($address);
        }
    }

    // -- Asking

    /** The mark on an address, or null where it carries none. */
    public static function markOf(string $address): ?MailAddress
    {
        $address = self::normal($address);

        if ($address === '') {
            return null;
        }

        $row = (new MailAddressRepository())->findByAddress($address);

        return $row !== null && $row->isBounced() ? $row : null;
    }

    /**
     * The sentence that holds an email back from a marked address, or
     * null where the address carries no mark. It says what happened
     * and how the mark is cleared, for the Messages log and for the
     * person whose send was refused.
     */
    public static function holding(string $address): ?string
    {
        $row = self::markOf($address);

        if ($row === null) {
            return null;
        }

        return 'Email to ' . $row->address . ' bounced on ' . self::dayOf((string) $row->bounced_at)
            . '. Nothing is sent to that address until someone presses Try again beside it.';
    }

    /** The day of a mark as a person reads it: "3 December", with the year once it is another year. */
    public static function dayOf(string $bouncedAt): string
    {
        $sameYear = substr($bouncedAt, 0, 4) === current_datetime()->format('Y');

        return FormatUtils::date($bouncedAt, $sameYear ? 'j F' : 'j F Y');
    }

    /**
     * An address as the table keeps it: lower case, and '' where it
     * is no address or is longer than the table holds, so it is
     * neither marked nor found.
     */
    private static function normal(string $address): string
    {
        $address = strtolower(trim($address));

        return $address !== '' && strlen($address) <= MailAddress::ADDRESS_LENGTH && str_contains($address, '@')
            ? $address
            : '';
    }
}
