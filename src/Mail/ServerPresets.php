<?php
// src/Mail/ServerPresets.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Model\Mailbox;

/**
 * The mail providers Works knows by name (MAIL.md, Part 5, Connect):
 * where each takes mail to send, how the password a mail app signs
 * in with is made there, and what it lets one mailbox send in a day.
 * A data map, so a provider is a row here and never a class.
 *
 * A provider is recognised two ways. By an address on a domain of its
 * own: someone@gmail.com is Google's. And by where a business's own
 * domain has its mail delivered: a mail server named under
 * google.com is Google Workspace.
 *
 * Each preset is:
 *   label    the provider, as a person names it
 *   server   where it takes mail to send when it is picked by name,
 *            or '' where Works cannot sign in at all
 *   ports    the ports it takes mail on, the one to try first first
 *   domains  the domains it gives addresses on => the server for one
 *   mail     what a mail server's name ends in when a business's
 *            domain is here => the server for that business
 *   daily    what it takes from one mailbox in a day, where it
 *            publishes a figure
 *   daily_business
 *            the same for a mailbox on a business's own domain,
 *            where that differs
 *   keeps_sent
 *            true where it keeps its own copy of what is sent
 *            through it, so Works adds none to the Sent folder
 *   spf      a server it sends a business's mail from => the records
 *            of its own that a business's SPF record names with
 *            include, the one it asks for first. Only what the
 *            provider publishes for that server: a record it keeps
 *            by region goes under that region's servers, and one it
 *            keeps by account is left out, where the checkup says
 *            it cannot tell from here.
 *   intro    one line on what its password for a mail app is
 *   steps    making that password, each ['text' =>, 'note' =>]
 *   link     its own page for those steps, ['label' =>, 'url' =>]
 *   closed   in place of all that, the sentence setup says where
 *            Works cannot sign in
 *
 * Steps name what the person presses and no more, as SetupGuides'
 * do: a provider restyles its pages far more often than it moves
 * them.
 */
final class ServerPresets
{
    public const GOOGLE    = 'google';
    public const YAHOO     = 'yahoo';
    public const ICLOUD    = 'icloud';
    public const ZOHO      = 'zoho';
    public const FASTMAIL  = 'fastmail';
    public const MICROSOFT = 'microsoft';

    /**
     * Domains of mailbox providers with no preset here, and the
     * commonest country domains of those that have one. An address on
     * any of them is the provider's and never a business's own, which
     * is all that is asked of this list (isProviderDomain()).
     */
    private const OTHER_PROVIDER_DOMAINS = [
        'yahoo.co.uk', 'yahoo.ca', 'yahoo.com.au', 'yahoo.fr', 'yahoo.de', 'yahoo.es', 'yahoo.it',
        'aol.com', 'verizon.net', 'att.net', 'sbcglobal.net', 'bellsouth.net',
        'hotmail.co.uk', 'hotmail.fr', 'hotmail.de', 'hotmail.it', 'hotmail.es',
        'live.co.uk', 'live.ca', 'live.com.au', 'live.fr', 'outlook.fr', 'outlook.de', 'outlook.es',
        'proton.me', 'protonmail.com', 'pm.me',
        'gmx.com', 'gmx.net', 'gmx.de', 'web.de', 'mail.com', 'yandex.com',
        'comcast.net', 'cox.net', 'charter.net', 'btinternet.com',
    ];

    /** @return array<string, mixed>|null */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** @return array<string, array<string, mixed>> the providers a mailbox can be connected at, by key */
    public static function connectable(): array
    {
        return array_filter(self::all(), static fn (array $preset): bool => $preset['server'] !== '');
    }

    // -- Recognising a provider

    /**
     * The provider an address is on a domain of, with the server for
     * it, or null: an address on a business's own domain says nothing
     * of where its mail is.
     *
     * @return array{key: string, server: string}|null
     */
    public static function ofAddress(string $address): ?array
    {
        $domain = strtolower((string) substr(strrchr($address, '@') ?: '', 1));

        foreach (self::all() as $key => $preset) {
            if (isset($preset['domains'][$domain])) {
                return ['key' => $key, 'server' => $preset['domains'][$domain]];
            }
        }

        return null;
    }

    /**
     * The provider a mail server belongs to, by its name, with the
     * server a business whose mail is delivered there sends through.
     *
     * @return array{key: string, server: string}|null
     */
    public static function ofMailServer(string $name): ?array
    {
        foreach (self::all() as $key => $preset) {
            foreach ($preset['mail'] as $ending => $server) {
                if (self::endsIn($name, $ending)) {
                    return ['key' => $key, 'server' => $server];
                }
            }
        }

        return null;
    }

    /**
     * Whether a domain is a mailbox provider's own, so that an
     * address on it is never a business's: gmail.com, and not the
     * domain of a business whose mail is at Google.
     */
    public static function isProviderDomain(string $domain): bool
    {
        $domain = strtolower($domain);

        if (in_array($domain, self::OTHER_PROVIDER_DOMAINS, true)) {
            return true;
        }

        foreach (self::all() as $preset) {
            if (isset($preset['domains'][$domain])) {
                return true;
            }
        }

        return false;
    }

    /** Whether a server's name is $ending or a name under it. */
    public static function endsIn(string $name, string $ending): bool
    {
        $name = strtolower(rtrim($name, '.'));

        return $name === $ending || str_ends_with($name, '.' . $ending);
    }

    /** The provider a server a mailbox sends through is one of, by its key, or null. */
    public static function keyOfServer(string $server): ?string
    {
        $server = strtolower(rtrim(trim($server), '.'));

        if ($server === '') {
            return null;
        }

        foreach (self::all() as $key => $preset) {
            if (in_array($server, self::serversOf($preset), true)) {
                return $key;
            }
        }

        return null;
    }

    // -- The From address

    /**
     * What sending as an address at a mailbox provider's own domain
     * costs when the mail leaves another server, and the way out
     * (MAIL.md, Part 8, The From address). closed says connecting the
     * mailbox is no way out, since Works cannot sign in there. Null
     * for an address on any other domain. The settings save refuses
     * such a From address with these words, and the checkup says them
     * of one already saved. The way out names the button Settings >
     * Mail shows: Set up automatic email, or Change mailbox while a
     * mailbox is the default ($connected).
     *
     * @return array{why: string, way: string, closed: bool}|null
     */
    public static function claimed(string $address, bool $connected = false): ?array
    {
        $address = strtolower(trim($address));
        $domain  = (string) substr((string) strrchr($address, '@'), 1);

        if ($domain === '' || !self::isProviderDomain($domain)) {
            return null;
        }

        $why = 'Mail that says it is from an address at ' . $domain . ' and leaves another server fails '
            . $domain . '\'s own check, so it is marked as spam or turned away.';

        // Microsoft's mailboxes take no sign-in from a mail app
        $closed = (self::ofAddress($address)['server'] ?? null) === '';

        return [
            'why'    => $why,
            'way'    => $closed
                ? 'Use an address on your own domain.'
                : 'Connect this mailbox with ' . ($connected ? 'Change mailbox' : 'Set up automatic email')
                    . ' and Works sends through its own server, or use an address on your own domain.',
            'closed' => $closed,
        ];
    }

    // -- SPF

    /**
     * The records a business's SPF record names with include for mail
     * a provider's server sends, the one the provider asks for first;
     * [] where it publishes none for that server, or the server is at
     * no provider known here.
     *
     * @return list<string>
     */
    public static function spfOf(string $server): array
    {
        $key = self::keyOfServer($server);

        return $key !== null
            ? (self::all()[$key]['spf'][strtolower(rtrim(trim($server), '.'))] ?? [])
            : [];
    }

    // -- A provider's cap

    /**
     * What a mailbox's provider lets it send in an hour, or 0 where
     * the mailbox is at no provider known here or the provider
     * publishes no figure (MAIL.md, Pacing). A provider counts by
     * the day, over the 24 hours before each send, so an even hour's
     * share of its figure can never run past it.
     */
    public static function hourlyCap(Mailbox $mailbox): int
    {
        $preset = self::get((string) self::keyOfServer((string) $mailbox->smtp_host));

        if ($preset === null) {
            return 0;
        }

        $daily = isset($preset['domains'][$mailbox->domain()])
            ? (int) ($preset['daily'] ?? 0)
            : (int) ($preset['daily_business'] ?? $preset['daily'] ?? 0);

        return intdiv($daily, 24);
    }

    /**
     * Whether the provider behind a sending server keeps its own copy
     * of what is sent through it, as Gmail does (MAIL.md, Part 5,
     * Connect). A second copy added by Works would show every sent
     * email twice.
     */
    public static function keepsSent(string $server): bool
    {
        return (bool) (self::get((string) self::keyOfServer($server))['keeps_sent'] ?? false);
    }

    /** @return string[] every server a preset names */
    private static function serversOf(array $preset): array
    {
        return array_merge([$preset['server']], array_values($preset['domains']), array_values($preset['mail']));
    }

    // -- The providers

    /** @return array<string, array<string, mixed>> */
    private static function all(): array
    {
        return [
            self::GOOGLE    => self::google(),
            self::YAHOO     => self::yahoo(),
            self::ICLOUD    => self::icloud(),
            self::ZOHO      => self::zoho(),
            self::FASTMAIL  => self::fastmail(),
            self::MICROSOFT => self::microsoft(),
        ];
    }

    /** @return array<string, mixed> */
    private static function google(): array
    {
        return [
            'label'   => 'Google',
            'server'  => 'smtp.gmail.com',
            'ports'   => [465, 587],
            'domains' => [
                'gmail.com'      => 'smtp.gmail.com',
                'googlemail.com' => 'smtp.gmail.com',
            ],
            'mail'    => [
                'google.com'     => 'smtp.gmail.com',
                'googlemail.com' => 'smtp.gmail.com',
            ],
            // Gmail's figure, and Google Workspace's for a business's domain
            'daily'          => 500,
            'daily_business' => 2000,
            'keeps_sent'     => true,
            'spf'     => [
                'smtp.gmail.com' => ['_spf.google.com'],
            ],
            'intro'   => 'Google signs a mail app in with an app password: sixteen letters made for one app, which can be taken away again without changing the account\'s own password.',
            'steps'   => [
                [
                    'text' => 'Turn on 2-Step Verification for the Google account.',
                    'note' => 'Google makes app passwords only for an account that has it. An account that already asks for a code when signing in has it on.',
                ],
                [
                    'text' => 'Open App passwords in the Google account, name one Works and press Create.',
                    'note' => 'The page is myaccount.google.com/apppasswords.',
                ],
                [
                    'text' => 'Paste the sixteen letters Google shows as the password here.',
                    'note' => 'Google shows them once.',
                ],
            ],
            'link'    => [
                'label' => 'Google\'s own steps',
                'url'   => 'https://support.google.com/accounts/answer/185833',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function yahoo(): array
    {
        return [
            'label'   => 'Yahoo',
            'server'  => 'smtp.mail.yahoo.com',
            'ports'   => [465, 587],
            'domains' => [
                'yahoo.com'      => 'smtp.mail.yahoo.com',
                'ymail.com'      => 'smtp.mail.yahoo.com',
                'rocketmail.com' => 'smtp.mail.yahoo.com',
            ],
            'mail'    => [],
            'intro'   => 'Yahoo signs a mail app in with an app password, made for one app. The account\'s own password does not work in one.',
            'steps'   => [
                [
                    'text' => 'Sign in to the Yahoo account and open Account security.',
                    'note' => '',
                ],
                [
                    'text' => 'Choose to generate an app password, name it Works and generate it.',
                    'note' => '',
                ],
                [
                    'text' => 'Paste the password Yahoo shows as the password here.',
                    'note' => 'It keeps working when the account\'s own password changes, until it is deleted at Yahoo.',
                ],
            ],
            'link'    => [
                'label' => 'Yahoo\'s own steps',
                'url'   => 'https://help.yahoo.com/kb/SLN15241.html',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function icloud(): array
    {
        return [
            'label'   => 'iCloud',
            'server'  => 'smtp.mail.me.com',
            'ports'   => [587],
            'domains' => [
                'icloud.com' => 'smtp.mail.me.com',
                'me.com'     => 'smtp.mail.me.com',
                'mac.com'    => 'smtp.mail.me.com',
            ],
            'mail'    => [
                'icloud.com' => 'smtp.mail.me.com',
            ],
            'daily'   => 1000,
            'spf'     => [
                'smtp.mail.me.com' => ['icloud.com'],
            ],
            'intro'   => 'Apple signs a mail app in with an app-specific password, made for one app.',
            'steps'   => [
                [
                    'text' => 'Sign in at account.apple.com and open Sign-In and Security.',
                    'note' => 'Apple makes app-specific passwords only for an account with two-factor authentication on.',
                ],
                [
                    'text' => 'Open App-Specific Passwords and generate one named Works.',
                    'note' => '',
                ],
                [
                    'text' => 'Paste the password Apple shows as the password here.',
                    'note' => 'Changing the Apple Account\'s own password takes every app-specific password away. A new one is pasted here then.',
                ],
            ],
            'link'    => [
                'label' => 'Apple\'s own steps',
                'url'   => 'https://support.apple.com/102654',
            ],
        ];
    }

    /**
     * Zoho keeps an account in one region and names its servers for
     * it, and it has one server for an address of its own and another
     * for a business's domain. So the server follows what the
     * address, or the business's mail server, ends in.
     *
     * Its SPF record follows the region too, under three names in
     * each: the one its setup asks a domain to name, the one it asked
     * for before, and the one for a business that sends through
     * several of its services. Zoho's pages name only the records of
     * an account kept in the United States, so each region's are as
     * its own DNS held them on 11 December 2026 (MAIL.md, Part 8,
     * The checkup).
     *
     * @return array<string, mixed>
     */
    private static function zoho(): array
    {
        $us = ['zohomail.com', 'zoho.com', 'one.zoho.com'];
        $eu = ['zohomail.eu', 'zoho.eu', 'one.zoho.eu'];
        $in = ['zohomail.in', 'zoho.in', 'one.zoho.in'];

        return [
            'label'   => 'Zoho Mail',
            'server'  => 'smtppro.zoho.com',
            'ports'   => [465, 587],
            'domains' => [
                'zoho.com'     => 'smtp.zoho.com',
                'zohomail.com' => 'smtp.zoho.com',
                'zohomail.eu'  => 'smtp.zoho.eu',
                'zohomail.in'  => 'smtp.zoho.in',
            ],
            'mail'    => [
                'zoho.com'    => 'smtppro.zoho.com',
                'zoho.eu'     => 'smtppro.zoho.eu',
                'zoho.in'     => 'smtppro.zoho.in',
                'zoho.com.au' => 'smtppro.zoho.com.au',
                'zoho.jp'     => 'smtppro.zoho.jp',
            ],
            'spf'     => [
                'smtppro.zoho.com'    => $us,
                'smtp.zoho.com'       => $us,
                'smtppro.zoho.eu'     => $eu,
                'smtp.zoho.eu'        => $eu,
                'smtppro.zoho.in'     => $in,
                'smtp.zoho.in'        => $in,
                'smtppro.zoho.com.au' => ['zohomail.com.au', 'zoho.com.au', 'one.zoho.com.au'],
                'smtppro.zoho.jp'     => ['zohomail.jp', 'zoho.jp', 'one.zoho.jp'],
            ],
            'intro'   => 'Zoho signs a mail app in with an app password where the account has two-factor authentication on, and with the account\'s own password where it has not.',
            'steps'   => [
                [
                    'text' => 'Sign in to the Zoho account and open Security, then App Passwords.',
                    'note' => '',
                ],
                [
                    'text' => 'Generate a new password named Works.',
                    'note' => '',
                ],
                [
                    'text' => 'Paste the password Zoho shows as the password here.',
                    'note' => '',
                ],
            ],
            'link'    => [
                'label' => 'Zoho\'s own page',
                'url'   => 'https://www.zoho.com/mail/help/zoho-smtp.html',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function fastmail(): array
    {
        return [
            'label'   => 'Fastmail',
            'server'  => 'smtp.fastmail.com',
            'ports'   => [465, 587],
            'domains' => [
                'fastmail.com' => 'smtp.fastmail.com',
                'fastmail.fm'  => 'smtp.fastmail.com',
            ],
            'mail'    => [
                'messagingengine.com' => 'smtp.fastmail.com',
            ],
            'spf'     => [
                'smtp.fastmail.com' => ['spf.messagingengine.com'],
            ],
            'intro'   => 'Fastmail signs a mail app in with an app password, made for one app. The account\'s own password does not work in one, and its Basic plan lets no mail app in.',
            'steps'   => [
                [
                    'text' => 'In Fastmail, open Settings, then Privacy & Security, and manage the app passwords.',
                    'note' => '',
                ],
                [
                    'text' => 'Make a new app password named Works that may send mail.',
                    'note' => '',
                ],
                [
                    'text' => 'Paste the password Fastmail shows as the password here.',
                    'note' => 'Fastmail signs in under the account\'s own address. Where the address on your domain is an alias of it, give the account\'s address as the username.',
                ],
            ],
            'link'    => [
                'label' => 'Fastmail\'s own page',
                'url'   => 'https://www.fastmail.help/hc/en-us/articles/1500000279921',
            ],
        ];
    }

    /**
     * Recognised so that setup can say why it offers nothing there
     * (MAIL.md, decision 24). Nothing else is built for it.
     *
     * @return array<string, mixed>
     */
    private static function microsoft(): array
    {
        return [
            'label'   => 'Microsoft',
            'server'  => '',
            'ports'   => [],
            'domains' => [
                'outlook.com' => '',
                'hotmail.com' => '',
                'live.com'    => '',
                'msn.com'     => '',
            ],
            'mail'    => [
                'outlook.com'  => '',
                'mx.microsoft' => '',
            ],
            'closed'  => 'Microsoft takes no password from a mail app, so Works cannot sign in to a mailbox there.',
        ];
    }
}
