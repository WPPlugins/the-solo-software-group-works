<?php
// src/Mail/MailSetup.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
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

    /**
     * The steps, key => the rail's label, in the order they are
     * walked. The keys are the code's and the address's: the labels
     * were Your email and Addresses until the owner's review of
     * 8 December 2026 (MAIL.md, decision 60), and a link or a saved
     * step still names where and addresses.
     */
    public const STEPS = [
        'where'     => 'Domain',
        'addresses' => 'Mailbox',
        'test'      => 'Test',
        'checkup'   => 'Checkup',
        'done'      => 'Done',
    ];

    /** Your team (MAIL.md, Part 5, The wizard): the paid edition's step, between Checkup and Done. */
    public const STEP_TEAM = 'team';

    /** The install wizard, named in the address of Mail setup opened from its Connections step, which it leads back to. */
    public const FROM_SETUP = 'setup';

    /** The dashboard, named in the address of Mail setup opened from the setup checklist's row, which it leads back to. */
    public const FROM_DASHBOARD = 'dashboard';

    /** Every page Mail setup leads back to by name; anywhere else it leads to Settings > Mail. */
    public const FROM = [self::FROM_SETUP, self::FROM_DASHBOARD];

    /** Where Discovery's answer leaves the mailbox to be made at a host, so a name for it can be suggested. */
    private const AT_A_HOST = [Discovery::HERE, Discovery::HOST, Discovery::ELSEWHERE, Discovery::UNREAD];

    /** Mail setup, at a step, and opened from a page it leads back to (FROM). */
    public static function url(string $step = '', string $from = ''): string
    {
        $url = admin_url('admin.php?page=' . self::PAGE);

        if ($step !== '') {
            $url .= '&step=' . rawurlencode($step);
        }

        return $from !== '' ? $url . '&from=' . rawurlencode($from) : $url;
    }

    /**
     * The steps this site walks: STEPS, with Your team before Done
     * where the build carries the team's part of Mail and the license
     * allows it, since it asks about mailboxes for each person, which
     * the free edition, connecting one mailbox, has none of.
     *
     * @return array<string, string>
     */
    public static function steps(): array
    {
        if (!class_exists(TeamMail::class) || !Access::available(Access::FEATURE_MAIL)) {
            return self::STEPS;
        }

        $steps = self::STEPS;
        $done  = array_pop($steps);

        return $steps + [self::STEP_TEAM => 'Your team', 'done' => $done];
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
        if (!isset(self::steps()[$step])) {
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
            return 'Connect a mailbox first. Automatic email is set up once it has a mailbox to leave through.';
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
     * What the first step says of a domain: who handles its email,
     * read from where its mail is delivered (Discovery::locate()), as
     * a headline, a line under it, and what that means for the next
     * step (MAIL.md, decision 61). tone colours the answer's dot: ok,
     * warn where Works cannot sign in there, fail where the domain
     * has no email, unread where DNS did not answer, '' with no
     * domain. The same answer picks the next step's guide, and
     * MailSetupController::located() puts Create in next where the
     * host offers it.
     *
     * @return array{where: string, key: string, server: string, tone: string, title: string, line: string, next: string}
     */
    public static function found(string $domain): array
    {
        if ($domain === '') {
            return [
                'where'  => '',
                'key'    => '',
                'server' => '',
                'tone'   => '',
                'title'  => 'Which domain is your email on?',
                'line'   => 'Type what your email addresses end in, such as yourbusiness.com, then look it up.',
                'next'   => '',
            ];
        }

        $at = Discovery::locate($domain);

        return $at + match ($at['where']) {
            Discovery::HERE      => self::saysHere($domain),
            Discovery::PROVIDER  => self::saysProvider($domain, $at['key']),
            Discovery::HOST      => self::saysHost($domain, $at['key']),
            Discovery::ELSEWHERE => self::says(
                'ok',
                $at['server'] . ' handles it',
                'Works does not know this mail host by name, and can still connect a mailbox there.',
                'Make or pick a mailbox where you manage your email, then connect it with its address and password.'
            ),
            Discovery::NOWHERE   => self::says(
                'fail',
                'No email at this domain yet',
                'No server takes email for ' . $domain . '.',
                'Set email up with your web host or an email provider, then look it up again. A mailbox at another address can be connected meanwhile.'
            ),
            default              => self::says(
                'unread',
                'Could not look this up',
                'This website\'s server got no answer about ' . $domain . '. Look it up again in a moment.',
                'You can still connect a mailbox in the next step, by its address and password.'
            ),
        };
    }

    /**
     * What the first step says where the host can make the mailbox
     * in one press (Create, Premium), in place of how to make it by
     * hand.
     */
    public static function nextWithCreate(): string
    {
        return 'Works can make the mailbox for you there, or you connect one you already have.';
    }

    /** @return array{tone: string, title: string, line: string, next: string} */
    private static function says(string $tone, string $title, string $line, string $next): array
    {
        return ['tone' => $tone, 'title' => $title, 'line' => $line, 'next' => $next];
    }

    /** @return array{tone: string, title: string, line: string, next: string} */
    private static function saysHere(string $domain): array
    {
        $name  = (string) (HostGuides::here()['name'] ?? '');
        $panel = $name !== '' ? $name . '\'s control panel' : 'your web host\'s control panel';

        return self::says(
            'ok',
            'Your web host handles it',
            'Email to @' . $domain . ' arrives at the server this website is on, at ' . ($name !== '' ? $name : 'your web host') . '.',
            'You make a mailbox in ' . $panel . ', then connect it with its address and password. The next step shows how.'
        );
    }

    /** @return array{tone: string, title: string, line: string, next: string} */
    private static function saysProvider(string $domain, string $key): array
    {
        $preset = ServerPresets::get($key) ?? [];
        $label  = (string) ($preset['label'] ?? '');

        if (isset($preset['closed'])) {
            return self::says(
                'warn',
                $label . ' handles it',
                (string) $preset['closed'],
                'Connect a mailbox somewhere else: one at your web host, or at '
                    . self::listOf(array_column(ServerPresets::connectable(), 'label')) . '.'
            );
        }

        return self::says(
            'ok',
            $label . ' handles it',
            'Email to @' . $domain . ' arrives at ' . $label . '.',
            'You connect a mailbox there with a password made for Works in that account. The next step shows how.'
        );
    }

    /** @return array{tone: string, title: string, line: string, next: string} */
    private static function saysHost(string $domain, string $key): array
    {
        $name = (string) (HostGuides::get($key)['name'] ?? '');

        return self::says(
            'ok',
            $name . ' handles it',
            'Email to @' . $domain . ' arrives at ' . $name . ', not at the server this website is on.',
            'You make a mailbox in ' . $name . '\'s panel, then connect it with its address and password. The next step shows how.'
        );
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
            Discovery::HERE => HostGuides::here(),
            Discovery::HOST => HostGuides::get($found['key']),
            default         => null,
        };

        $host ??= HostGuides::unnamed();
        $name   = (string) $host['name'];

        return [
            'title'  => 'How to make a mailbox at ' . ($name !== '' ? $name : 'your web host'),
            'intro'  => 'Your automatic emails leave through a mailbox of their own, so they arrive as mail from your business.',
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
            'title'  => 'How to get a password for Works at ' . ($preset['label'] ?? ''),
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
     * of this one. on is the day it went and at the time.
     *
     * @return array{to: string, on: string, at: string}|null
     */
    public static function tested(?Mailbox $mailbox): ?array
    {
        $tested = self::progress()['tested'] ?? null;

        if ($mailbox === null || !is_array($tested) || (int) ($tested['mailbox'] ?? 0) !== (int) $mailbox->id) {
            return null;
        }

        $when = (string) ($tested['at'] ?? '');

        return ['to' => (string) ($tested['to'] ?? ''), 'on' => FormatUtils::date($when), 'at' => FormatUtils::time($when)];
    }

    /**
     * What the Test step says while an SPF record Works set at the
     * web host is new (CheckupPremium::settlingLine()): until when a
     * mail server may still be using the old one, so a test that
     * lands in spam before then is not taken for the last word. ''
     * where none was set lately, and in a build or under a license
     * without the checkup's presses.
     */
    public static function settling(): string
    {
        return class_exists(CheckupPremium::class) && Access::available(Access::FEATURE_MAIL)
            ? CheckupPremium::settlingLine()
            : '';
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
                'label'  => 'Automatic emails send from',
                'value'  => $mailbox !== null ? (string) $mailbox->address : 'No mailbox yet',
                'state'  => $mailbox !== null ? 'done' : 'missing',
                'step'   => 'addresses',
                'action' => $mailbox !== null ? 'Change' : 'Set up',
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
