<?php
// src/Mail/MailSetup.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Mail\Hosts\HostGuides;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Service\EmailService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\FormatUtils;

/**
 * Mail setup's own state and what its steps say (MAIL.md, Part 5):
 * whether setup is finished, the step it was left on, the domain it
 * reads, what it found there, how a mailbox is made where the mail
 * is, and what the last step lists. The wizard's page and its
 * handlers both ask here, so a step drawn with the page and one drawn
 * again after a press say the same thing.
 *
 * The wizard's state is one JSON value, mail_setup_progress: step,
 * the last step completed; domain, where a person named another than
 * the one setup starts from; and tested, the last test email that
 * went out, with the mailbox it left through.
 */
final class MailSetup
{
    public const PAGE = 'tssg-mail-setup';

    /** The steps, key => the rail's label, in the order they are walked. */
    public const STEPS = [
        'where'     => 'Your email',
        'addresses' => 'Addresses',
        'test'      => 'Test',
        'checkup'   => 'Checkup',
        'done'      => 'Done',
    ];

    /** The install wizard, named in the address of Mail setup opened from its Connections step, which it leads back to. */
    public const FROM_SETUP = 'setup';

    /** Where Discovery's answer leaves the mailbox to be made at a host, so a name for it can be suggested. */
    private const AT_A_HOST = [Discovery::HERE, Discovery::HOST, Discovery::ELSEWHERE, Discovery::UNREAD];

    /** Mail setup, at a step, and opened from a page it leads back to (FROM_SETUP). */
    public static function url(string $step = '', string $from = ''): string
    {
        $url = admin_url('admin.php?page=' . self::PAGE);

        if ($step !== '') {
            $url .= '&step=' . rawurlencode($step);
        }

        return $from !== '' ? $url . '&from=' . rawurlencode($from) : $url;
    }

    // -- The wizard's state

    /**
     * Setup is done once it was finished and while automatic mail has
     * a mailbox to leave through. Disconnecting the last one undoes
     * it: mail goes by the site's own mailer again, and the last step
     * says Finish and what it waits for, not that Mail is set up.
     */
    public static function isDone(): bool
    {
        return Settings::string(SettingKeys::MAIL_SETUP_COMPLETED, '') !== ''
            && Mailboxes::automatic() !== null;
    }

    /** @return array<string, mixed> */
    public static function progress(): array
    {
        return Settings::json(SettingKeys::MAIL_SETUP_PROGRESS, []);
    }

    /** Records a step as the last one completed. False for a step the wizard does not have. */
    public static function saveStep(string $step): bool
    {
        if (!isset(self::STEPS[$step])) {
            return false;
        }

        self::keep(['step' => $step]);

        return true;
    }

    /**
     * Finish: setup is done from here on. Refused with its sentence
     * while no mailbox is connected, since that is all setup is for.
     */
    public static function finish(): ?string
    {
        if (Mailboxes::automatic() === null) {
            return 'Connect a mailbox first. Setup is finished once automatic mail has one to leave through.';
        }

        Settings::set(SettingKeys::MAIL_SETUP_COMPLETED, current_time('mysql'));

        return null;
    }

    /** @param array<string, mixed> $changes */
    private static function keep(array $changes): void
    {
        Settings::set(SettingKeys::MAIL_SETUP_PROGRESS, (string) wp_json_encode($changes + self::progress()));
    }

    // -- The domain

    /**
     * The domain setup reads (MAIL.md, Which domain): the one a
     * person named; else the From address's, where the business
     * typed one on a domain of its own; else the site's, without
     * www. '' where none of the three is a domain, as on a site
     * reached by a bare address.
     */
    public static function domain(): string
    {
        $named = (string) (self::progress()['domain'] ?? '');
        if ($named !== '') {
            return $named;
        }

        $from = self::readDomain(Settings::string(SettingKeys::EMAIL_FROM_ADDRESS, ''));
        if ($from !== '' && !ServerPresets::isProviderDomain($from)) {
            return $from;
        }

        return self::readDomain((string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: ''));
    }

    /**
     * Takes the domain a person typed for setup to read instead.
     * False where what was typed names no domain.
     */
    public static function nameDomain(string $typed): bool
    {
        $domain = self::readDomain($typed);

        if ($domain === '') {
            return false;
        }

        self::keep(['domain' => $domain]);

        return true;
    }

    /**
     * The domain in what a person typed: a domain, an address on it,
     * or a web address under it. '' where there is none.
     */
    private static function readDomain(string $typed): string
    {
        $typed = strtolower(trim($typed));

        if (str_contains($typed, '@')) {
            $typed = (string) substr((string) strrchr($typed, '@'), 1);
        }

        $typed = (string) preg_replace('#^[a-z]+://#', '', $typed);
        $typed = (string) preg_replace('#[/:?\#].*$#', '', $typed);

        if (str_starts_with($typed, 'www.')) {
            $typed = substr($typed, 4);
        }

        return Mailboxes::isServerName($typed) ? $typed : '';
    }

    // -- What the steps say

    /**
     * What the first step says of a domain: where its mail is
     * delivered (Discovery::locate()), as a headline and the lines
     * under it. The same answer picks the next step's guide.
     *
     * @return array{where: string, key: string, server: string, title: string, lines: list<string>}
     */
    public static function found(string $domain): array
    {
        if ($domain === '') {
            return [
                'where'  => '',
                'key'    => '',
                'server' => '',
                'title'  => 'Which domain is your email on?',
                'lines'  => ['Type what your email addresses end in, such as yourbusiness.com.'],
            ];
        }

        $at = Discovery::locate($domain);

        [$title, $lines] = match ($at['where']) {
            Discovery::HERE      => self::saysHere($domain),
            Discovery::PROVIDER  => self::saysProvider($domain, $at['key']),
            Discovery::HOST      => self::saysHost($domain, $at['key']),
            Discovery::ELSEWHERE => [
                'Your email is handled by ' . $at['server'] . '.',
                [
                    'Works does not know this mail host by name, and can still connect a mailbox there.',
                    'Make or pick a mailbox where you manage your email, then give its address and password in the next step.',
                ],
            ],
            Discovery::NOWHERE   => [
                $domain . ' has no email yet.',
                [
                    'No mail server is named for ' . $domain . '.',
                    'Set email up for it with your web host or an email provider, then check again. A mailbox at another address can be connected in the meantime.',
                ],
            ],
            default              => [
                'Works could not read where the email for ' . $domain . ' is.',
                [
                    'The server this website is on did not answer the lookup. Check again in a moment.',
                    'A mailbox can still be connected in the next step, by its address and password.',
                ],
            ],
        };

        return $at + ['title' => $title, 'lines' => $lines];
    }

    /** @return array{0: string, 1: list<string>} */
    private static function saysHere(string $domain): array
    {
        $host = HostGuides::get((string) HostGuides::ofMachine((string) gethostname()));
        $name = (string) ($host['name'] ?? '');

        return [
            'Your email is on this server.',
            [
                'Mail for ' . $domain . ' is delivered to the server this website is on'
                    . ($name !== '' ? ', at ' . $name . '.' : '.'),
                'A mailbox is made in ' . ($name !== '' ? $name . '\'s' : 'your web host\'s')
                    . ' control panel, and Works signs in to it.',
            ],
        ];
    }

    /** @return array{0: string, 1: list<string>} */
    private static function saysProvider(string $domain, string $key): array
    {
        $preset = ServerPresets::get($key) ?? [];
        $label  = (string) ($preset['label'] ?? '');
        $lines  = ['Mail for ' . $domain . ' is delivered to ' . $label . '.'];

        if (isset($preset['closed'])) {
            $lines[] = $preset['closed'];
            $lines[] = 'A mailbox somewhere else can send your automatic mail: one at your web host, or one at '
                . self::listOf(array_column(ServerPresets::connectable(), 'label')) . '.';
        } else {
            $lines[] = 'Works signs in to a mailbox there with a password made for it. The next step shows how.';
        }

        return ['Your email is at ' . $label . '.', $lines];
    }

    /** @return array{0: string, 1: list<string>} */
    private static function saysHost(string $domain, string $key): array
    {
        $name = (string) (HostGuides::get($key)['name'] ?? '');

        return [
            'Your email is at ' . $name . '.',
            [
                'Mail for ' . $domain . ' is delivered to ' . $name . '.',
                'A mailbox is made in ' . $name . '\'s panel, and Works signs in to it.',
            ],
        ];
    }

    /**
     * How a mailbox is made where the first step found the mail: a
     * host's steps for its panel, or a provider's for the password it
     * gives a mail app. closed is a provider's sentence where Works
     * cannot sign in there at all, and the guide is then empty.
     *
     * @param  array{where: string, key: string, server: string} $found
     * @return array{title: string, intro: string, steps: list<array{text: string, note: string}>, link: ?array{label: string, url: string}, closed: string}
     */
    public static function guide(array $found): array
    {
        if ($found['where'] === Discovery::PROVIDER) {
            return self::providerGuide($found['key']);
        }

        $host = match ($found['where']) {
            Discovery::HERE => HostGuides::get((string) HostGuides::ofMachine((string) gethostname())),
            Discovery::HOST => HostGuides::get($found['key']),
            default         => null,
        };

        $host ??= HostGuides::unnamed();
        $name   = (string) $host['name'];

        return [
            'title'  => 'Make the mailbox at ' . ($name !== '' ? $name : 'your web host'),
            'intro'  => 'Automatic mail leaves through a mailbox of its own, so it arrives as mail from your business.',
            'steps'  => $host['steps'],
            'link'   => $host['link'],
            'closed' => '',
        ];
    }

    /**
     * The guide for an address a provider gave out, someone@gmail.com,
     * wherever the business's own domain has its mail. Null for an
     * address on any other domain.
     *
     * @return array{title: string, intro: string, steps: list<array{text: string, note: string}>, link: ?array{label: string, url: string}, closed: string}|null
     */
    public static function guideForAddress(string $address): ?array
    {
        $preset = ServerPresets::ofAddress($address);

        return $preset !== null ? self::providerGuide($preset['key']) : null;
    }

    /** @return array{title: string, intro: string, steps: list<array{text: string, note: string}>, link: ?array{label: string, url: string}, closed: string} */
    private static function providerGuide(string $key): array
    {
        $preset = ServerPresets::get($key) ?? [];

        if (isset($preset['closed'])) {
            return ['title' => '', 'intro' => '', 'steps' => [], 'link' => null, 'closed' => $preset['closed']];
        }

        return [
            'title'  => 'Get a password for Works at ' . ($preset['label'] ?? ''),
            'intro'  => (string) ($preset['intro'] ?? ''),
            'steps'  => $preset['steps'] ?? [],
            'link'   => $preset['link'] ?? null,
            'closed' => '',
        ];
    }

    /**
     * The address setup suggests for the mailbox: notifications@ on
     * the business's domain, where a mailbox is made for the purpose.
     * None where the mail is at a provider, which charges for each
     * mailbox, so the business names one it already has.
     *
     * @param array{where: string} $found
     */
    public static function suggestedAddress(array $found, string $domain): string
    {
        return $domain !== '' && in_array($found['where'], self::AT_A_HOST, true)
            ? 'notifications@' . $domain
            : '';
    }

    // -- The test

    /** Records that a test email went out through a mailbox. */
    public static function noteTest(Mailbox $mailbox, string $to): void
    {
        self::keep(['tested' => ['mailbox' => (int) $mailbox->id, 'to' => $to, 'at' => current_time('mysql')]]);
    }

    /**
     * The last test email that went out through this mailbox, or
     * null: one sent through a mailbox since replaced says nothing
     * of this one.
     *
     * @return array{to: string, on: string}|null
     */
    public static function tested(?Mailbox $mailbox): ?array
    {
        $tested = self::progress()['tested'] ?? null;

        if ($mailbox === null || !is_array($tested) || (int) ($tested['mailbox'] ?? 0) !== (int) $mailbox->id) {
            return null;
        }

        return ['to' => (string) ($tested['to'] ?? ''), 'on' => FormatUtils::date((string) ($tested['at'] ?? ''))];
    }

    // -- The last step

    /**
     * What the last step lists: a row an answer, with the step that
     * changes it and what the way there is called. state is done,
     * open (nothing yet, and nothing needed) or missing (Finish
     * waits for it).
     *
     * @return list<array{key: string, label: string, value: string, state: string, step: string, action: string}>
     */
    public static function summary(): array
    {
        $mailbox = Mailboxes::automatic();
        $tested  = self::tested($mailbox);
        $replies = Settings::string(SettingKeys::EMAIL_REPLY_TO, '') !== '';
        $checkup = Checkup::last();
        $failing = Checkup::failing($checkup);

        return [
            [
                'key'    => 'mailbox',
                'label'  => 'Automatic mail leaves through',
                'value'  => $mailbox !== null ? (string) $mailbox->address : 'No mailbox yet',
                'state'  => $mailbox !== null ? 'done' : 'missing',
                'step'   => 'addresses',
                'action' => $mailbox !== null ? 'Change' : 'Connect',
            ],
            [
                'key'    => 'replies',
                'label'  => 'Replies go to',
                'value'  => EmailService::businessReplyTo(),
                'state'  => $replies ? 'done' : 'open',
                'step'   => 'addresses',
                'action' => $replies ? 'Change' : 'Set',
            ],
            [
                'key'    => 'test',
                'label'  => 'Test email',
                'value'  => $tested !== null ? 'Sent to ' . $tested['to'] . ' on ' . $tested['on'] : 'Not sent yet',
                'state'  => $tested !== null ? 'done' : 'open',
                'step'   => 'test',
                'action' => $tested !== null ? 'Send another' : 'Send one',
            ],
            [
                'key'    => 'checkup',
                'label'  => 'Checkup',
                'value'  => match (true) {
                    $checkup === null => 'Not run yet',
                    $failing === 0    => 'Nothing needs fixing',
                    $failing === 1    => 'One thing to fix',
                    default           => $failing . ' things to fix',
                },
                'state'  => $checkup !== null && $failing === 0 ? 'done' : 'open',
                'step'   => 'checkup',
                'action' => $checkup === null ? 'Run it' : 'Open',
            ],
        ];
    }

    /**
     * The mailboxes Works made at the host, as the last step names
     * them once setup is finished, so what Works made there can be
     * managed without it (MAIL.md, Part 5): '' where it made none.
     */
    public static function madeAtHost(): string
    {
        $made = array_map(
            static fn (Mailbox $mailbox): string => (string) $mailbox->address,
            array_values(array_filter(Mailboxes::all(), static fn (Mailbox $mailbox): bool => $mailbox->madeByWorks()))
        );

        return $made !== [] ? 'Works made ' . self::listOf($made, 'and') . ' at your host.' : '';
    }

    /** "A", "A or B", "A, B or C", or joined by and. */
    private static function listOf(array $names, string $last = 'or'): string
    {
        if (count($names) < 2) {
            return (string) ($names[0] ?? '');
        }

        $final = array_pop($names);

        return implode(', ', $names) . ' ' . $last . ' ' . $final;
    }
}
