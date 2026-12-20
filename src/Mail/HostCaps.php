<?php
// src/Mail/HostCaps.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Mail\Hosts\HostGuides;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * What a host lets a domain send in an hour (MAIL.md, Pacing): the
 * figure its help pages give, or the one it gave when it turned an
 * email away for it. A host sent more than it allows turns away every
 * email from the domain for the rest of the hour, a phone's and a mail
 * app's too, so Works stays a fifth under the figure it knows, and
 * waits out an hour the host has called.
 *
 * What a host said is kept in one option, by what it counts as
 * Mailboxes::roomThisHour() counts it: a domain, or the address of a
 * mailbox at a provider, which counts each account by itself. Each
 * entry is the figure, 0 where the host gave none, when it gave it,
 * and until when sending waits.
 */
final class HostCaps
{
    /** The option that keeps what each host said. */
    private const OPTION = 'tssg_works_mail_host_caps';

    /**
     * How hosts word turning an email away for what the domain sent
     * in the hour. cPanel's mail server, which Bluehost and most
     * shared hosts run, says "Domain example.com has exceeded the max
     * emails per hour (200/200 (100%)) allowed", and the same of the
     * defers and failures it counts; Google says the sending limit or
     * quota is exceeded; other servers say rate limit. Words about too
     * many people on one email are no such answer: waiting changes
     * nothing for them, and an email put back for them would wait for
     * ever.
     */
    private const SENTENCES = [
        'max emails per hour',
        'max defers and failures per hour',
        'sending limit exceeded',
        'sending quota exceeded',
        'rate limit',
        'ratelimit',
    ];

    /**
     * The most times a queued email goes back in line for a host's
     * hour. Past it the answer is a failure like any other, so words
     * that only look like a host's hour cannot hold an email for ever.
     */
    public const MOST_WAITS = 24;

    /**
     * Whether a server's words turn an email away for the hour: its own
     * words, never an address it echoed, and never a refusal of the
     * address itself, which no hour changes (SECURITY.md, SEC-149).
     */
    public static function said(string $words): bool
    {
        if (self::refusesAddress($words)) {
            return false;
        }

        $words = strtolower(self::ownWords($words));

        foreach (self::SENTENCES as $sentence) {
            if (str_contains($words, $sentence)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The figure in the server's own words, where the host gave its
     * own: cPanel's "(200/200 (100%))" after "max emails per hour". 0
     * otherwise, as for the defers and failures it counts, no figure
     * of what may be sent.
     */
    public static function figureIn(string $words): int
    {
        return preg_match('~max emails per hour\s*\(\s*\d+\s*/\s*(\d+)~i', self::ownWords($words), $found) === 1
            ? (int) $found[1]
            : 0;
    }

    /**
     * The host turned an email away for the hour. Sending through the
     * mailbox's domain waits an hour from now, and the figure is kept:
     * the host's own where it gave one, else $sent, what Works sent in
     * the hour, which is the least the host counted. Defers and
     * failures teach no figure, nor does a provider, whose limit is
     * for the day and already known (ServerPresets); a figure kept
     * before stays.
     */
    public static function turnedAway(Mailbox $mailbox, string $words, int $sent): void
    {
        // Words that turn no email away for the hour teach nothing, a
        // refusal of the address itself among them (SECURITY.md, SEC-149)
        if (!self::said($words)) {
            return;
        }

        $caps   = self::all();
        $key    = self::keyOf($mailbox);
        $was    = $caps[$key] ?? [];
        $figure = self::figureIn($words);

        if ($figure < 1 && !$mailbox->isAtProvider() && !str_contains(strtolower(self::ownWords($words)), 'defers and failures')) {
            $figure = $sent;
        }

        $caps[$key] = [
            'limit' => $figure > 0 ? $figure : (int) ($was['limit'] ?? 0),
            'said'  => $figure > 0 ? current_time('mysql') : (string) ($was['said'] ?? ''),
            'until' => time() + HOUR_IN_SECONDS,
        ];

        update_option(self::OPTION, $caps, false);
    }

    /** Until when sending through the mailbox's domain waits for the host's hour; 0 when it does not. */
    public static function waitingUntil(Mailbox $mailbox): int
    {
        $until = (int) (self::all()[self::keyOf($mailbox)]['until'] ?? 0);

        return $until > time() ? $until : 0;
    }

    /** The figure the host gave when it last turned an email away; 0 where it never has. */
    public static function learned(Mailbox $mailbox): int
    {
        return (int) (self::all()[self::keyOf($mailbox)]['limit'] ?? 0);
    }

    /**
     * The figure the host's help pages give for a domain, for a
     * mailbox on this website's host (HostGuides, hourly). 0 for a
     * mailbox at a provider, which has its own (ServerPresets), and on
     * a host whose figure Works does not know.
     */
    public static function published(Mailbox $mailbox): int
    {
        return $mailbox->isAtProvider() ? 0 : (int) (HostGuides::here()['hourly'] ?? 0);
    }

    /**
     * What the mailbox is held to with no number typed: a fifth under
     * the figure Works knows, the host's own word before its help
     * pages. 0 where Works knows none.
     */
    public static function heldTo(Mailbox $mailbox): int
    {
        $figure = self::learned($mailbox) ?: self::published($mailbox);

        return $figure > 0 ? max(1, $figure - intdiv($figure, 5)) : 0;
    }

    // -- What Settings, Mail and the Queue tab say

    /**
     * The line under Emails an hour that says what Works does while it
     * is empty, as it stands for the automatic mailbox. '' with no
     * mailbox, at a provider (Mailboxes::capNote() speaks for it) or
     * with a number typed.
     */
    public static function note(?Mailbox $mailbox): string
    {
        if ($mailbox === null || $mailbox->isAtProvider() || Settings::int(SettingKeys::MAIL_HOURLY_LIMIT, 0) > 0) {
            return '';
        }

        $until   = self::waitingUntil($mailbox);
        $waiting = $until > 0
            ? 'Your host turned email away for the hour, so sending waits until ' . wp_date((string) get_option('time_format'), $until) . '. '
            : '';
        $domain  = $mailbox->domain();
        $learned = self::learned($mailbox);
        $said    = (string) (self::all()[self::keyOf($mailbox)]['said'] ?? '');

        if ($learned > 0) {
            $host = self::hostName() === 'Your host' ? 'your host' : self::hostName();

            return $waiting . ($said !== '' ? 'On ' . wp_date('j F Y', (int) strtotime($said)) . ' ' . $host : ucfirst($host))
                . ' stopped taking email after ' . number_format_i18n($learned) . ' in an hour, so Works sends up to '
                . number_format_i18n(self::heldTo($mailbox)) . ' an hour from ' . $domain
                . ' and leaves the rest for your phone and mail app.';
        }

        if (self::published($mailbox) > 0) {
            return $waiting . self::hostName() . ' takes up to ' . number_format_i18n(self::published($mailbox)) . ' emails an hour from each domain, so Works sends up to '
                . number_format_i18n(self::heldTo($mailbox)) . ' an hour from ' . $domain . ' and leaves the rest for your phone and mail app.';
        }

        return $waiting . 'Works sends what is waiting until your host says ' . $domain . ' has sent enough for the hour. Then it waits out the hour, and from then on stays a fifth under what the host allowed.';
    }

    /**
     * How a business sends more in an hour: its host raises its limit
     * when asked, and the number typed follows. Bluehost's own figures
     * where the website is on Bluehost. $short is the Queue tab's
     * version. '' with no mailbox or at a provider, whose limit no
     * asking raises.
     */
    public static function hint(?Mailbox $mailbox, bool $short = false): string
    {
        if ($mailbox === null || $mailbox->isAtProvider()) {
            return '';
        }

        $here   = HostGuides::here();
        $raised = (int) ($here['hourly_raised'] ?? 0);
        $host   = self::hostName();
        $asking = $raised > 0
            ? 'ask ' . $host . ' to raise its limit: it takes ' . number_format_i18n((int) $here['hourly']) . ' an hour from each domain, and raises that to as many as ' . number_format_i18n($raised) . ' when asked'
            : 'ask your host to raise how many emails an hour it takes from your domain';

        if ($short) {
            return 'To send more an hour, ' . ($raised > 0 ? 'ask ' . $host . ' to raise its limit' : 'ask your host to raise its limit') . ', then type the new figure in Settings, Mail, Emails an hour.';
        }

        return 'To send more an hour, ' . $asking . '. Then type the most Works should send here, a fifth under the new limit.';
    }

    /** "Bluehost" where the website is on Bluehost, else "Your host". */
    private static function hostName(): string
    {
        $name = (string) (HostGuides::here()['name'] ?? '');

        return $name !== '' ? $name : 'Your host';
    }

    /**
     * The server's words with every address it echoed taken out, in
     * angle brackets or bare, the recipient's own among them. An
     * address is whatever its owner typed: read as the server's, one
     * that says ratelimit held every email from the domain for an
     * hour and taught the host's limit as what Works had sent
     * (SECURITY.md, SEC-149).
     */
    private static function ownWords(string $words): string
    {
        return (string) preg_replace(['~<[^<>]*>~', '~(?:"[^"]*"|[^\s<>"]+)@[^\s<>"]+~'], '', $words);
    }

    /**
     * Whether the words refuse the address itself: a status of 5.1.x
     * or 4.1.x after the reply code, or an answer Bounces::kind()
     * reads as a dead address. Waiting out an hour changes nothing
     * for an address (SECURITY.md, SEC-149).
     */
    private static function refusesAddress(string $words): bool
    {
        $words = self::ownWords($words);

        return preg_match('/^\d{3}[ -][45]\.1\.\d{1,3}(?:\s|$)/', $words) === 1
            || Bounces::kind('', $words) === Bounces::HARD;
    }

    private static function keyOf(Mailbox $mailbox): string
    {
        return $mailbox->isAtProvider() ? strtolower((string) $mailbox->address) : $mailbox->domain();
    }

    /** @return array<string, array{limit?: int, said?: string, until?: int}> */
    private static function all(): array
    {
        $caps = get_option(self::OPTION, []);

        return is_array($caps) ? $caps : [];
    }
}
