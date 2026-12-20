<?php
// src/Mail/Hosts/HostGuides.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail\Hosts;

defined('ABSPATH') || exit;

use TSSG\Works\Mail\ServerPresets;

/**
 * The web hosts Works knows by name, and how a mailbox is made in
 * each one's own panel (MAIL.md, Part 5, The guided path). A data
 * map of host and steps, not a class a host: a host that Works can
 * make a mailbox at for the person has an adapter, and this is for
 * every other, where the person makes it and types its password in
 * once.
 *
 * A host is recognised two ways. By the name its machines go by,
 * where the site is on one. And by where a domain has its mail
 * delivered, for a host that runs mail apart from its sites or puts
 * a filter of its own in front.
 *
 * Each guide is:
 *   name      the host, as a person names it
 *   machines  what the names of its machines end in
 *   mail      what a mail server's name ends in when a domain's mail
 *             is with this host
 *   server    the one server its mailboxes send through, or '' where
 *             a mailbox is on the same machine as its site
 *   outgoing  the SPF record that lists where its machines' mail
 *             leaves from, where the host passes it through a filter
 *             of its own on the way out, or ''
 *   zone_ns   what the names of its name servers end in, where they
 *             serve the zones its panel keeps though the panel says
 *             it serves no domain's DNS, or [] (HostFixes::holdsDns())
 *   hourly    the most emails its help pages say a domain may send
 *             in an hour, or 0 where Works does not know it
 *             (HostCaps::published())
 *   hourly_raised  the most it raises that to when asked, or 0
 *   steps     making a mailbox in its panel, each ['text' =>, 'note' =>]
 *   link      the host's own page for those steps, ['label' =>, 'url' =>]
 *
 * Steps name what the person presses, as SetupGuides' do. Every guide
 * ends on the same step, so it is added when a guide is read and
 * written once.
 */
final class HostGuides
{
    public const BLUEHOST   = 'bluehost';
    public const NAMECHEAP  = 'namecheap';
    public const HOSTINGER  = 'hostinger';
    public const SITEGROUND = 'siteground';

    /** The ports a host's own mail server takes mail on, the one to try first first. */
    public const PORTS = [465, 587];

    /** @return array<string, mixed>|null */
    public static function get(string $key): ?array
    {
        $guide = self::all()[$key] ?? null;

        return $guide !== null ? self::finished($guide) : null;
    }

    /**
     * The steps for a host Works does not know by name: what every
     * panel has, with the name the commonest one gives it.
     *
     * @return array<string, mixed>
     */
    public static function unnamed(): array
    {
        return self::finished([
            'name'     => '',
            'machines' => [],
            'mail'     => [],
            'server'   => '',
            'outgoing' => '',
            'zone_ns'  => [],
            'hourly'        => 0,
            'hourly_raised' => 0,
            'steps'    => [
                [
                    'text' => 'Sign in to your web host\'s control panel and open its email section.',
                    'note' => 'In cPanel, the commonest panel, it is called Email Accounts.',
                ],
            ],
            'link'     => null,
        ]);
    }

    // -- Recognising a host

    /** The host a machine belongs to, by the machine's own name, or null. */
    public static function ofMachine(string $name): ?string
    {
        return self::recognised('machines', $name);
    }

    /**
     * The guide of the host this website is on, where Works knows it
     * by the machine's name, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function here(): ?array
    {
        return self::get((string) self::ofMachine((string) gethostname()));
    }

    /** The host a domain's mail is with, by the name of its mail server, or null. */
    public static function ofMailServer(string $name): ?string
    {
        return self::recognised('mail', $name);
    }

    private static function recognised(string $by, string $name): ?string
    {
        foreach (self::all() as $key => $guide) {
            foreach ($guide[$by] as $ending) {
                if (ServerPresets::endsIn($name, $ending)) {
                    return $key;
                }
            }
        }

        return null;
    }

    /** A guide with the step every one of them ends on. */
    private static function finished(array $guide): array
    {
        $guide['steps'][] = [
            'text' => 'Create the mailbox: choose its name and set a password.',
            'note' => 'Keep the password for the next step. Works asks for it once and keeps it encrypted.',
        ];

        return $guide;
    }

    // -- The hosts

    /** @return array<string, array<string, mixed>> */
    private static function all(): array
    {
        return [
            self::BLUEHOST => [
                'name'     => 'Bluehost',
                'machines' => ['bluehost.com'],
                'mail'     => [],
                'server'   => '',
                // Every email a Bluehost machine sends is handed to
                // its filter, which delivers it from addresses of its
                // own. bluehost.com's SPF record names them by this
                // record, and reaches it only after more lookups than
                // a receiving server allows, so a domain names it
                // directly (read on 11 December 2026, MAIL.md Part 6).
                'outgoing' => 'eig.spf.a.cloudfilter.net',
                // Its panel answers that it serves no domain's DNS,
                // and its name servers serve the zone the panel keeps:
                // a record set there reached them within a minute
                // (14 December 2026, MAIL.md decision 120)
                'zone_ns'  => ['bluehost.com'],
                // Each domain on its shared servers may send 200 emails
                // an hour, raised to as many as 1,000 when asked (its
                // help page on the speed limit error, read on 14
                // December 2026, MAIL.md decision 125)
                'hourly'        => 200,
                'hourly_raised' => 1000,
                'steps'    => [
                    [
                        'text' => 'Sign in to Bluehost and open Hosting, then Server Email.',
                        'note' => '',
                    ],
                    [
                        'text' => 'Choose Email Accounts and press Continue.',
                        'note' => 'This opens cPanel\'s Email Accounts page.',
                    ],
                ],
                'link'     => [
                    'label' => 'Bluehost\'s own steps',
                    'url'   => 'https://www.bluehost.com/help/article/email-account-management',
                ],
            ],
            self::NAMECHEAP => [
                'name'     => 'Namecheap',
                'machines' => ['web-hosting.com'],
                // Its hosting plans take mail in through a filter of its own
                'mail'     => ['jellyfish.systems'],
                'server'   => '',
                'outgoing' => '',
                'zone_ns'  => [],
                'hourly'        => 0,
                'hourly_raised' => 0,
                'steps'    => [
                    [
                        'text' => 'Sign in to Namecheap and open cPanel for the hosting plan.',
                        'note' => '',
                    ],
                    [
                        'text' => 'Open Email Accounts.',
                        'note' => '',
                    ],
                ],
                'link'     => [
                    'label' => 'Namecheap\'s own steps',
                    'url'   => 'https://www.namecheap.com/support/knowledgebase/article.aspx/110/31/how-to-create-an-email-account-in-cpanel/',
                ],
            ],
            self::HOSTINGER => [
                'name'     => 'Hostinger',
                'machines' => [],
                'mail'     => ['hostinger.com'],
                'server'   => 'smtp.hostinger.com',
                'outgoing' => '',
                'zone_ns'  => [],
                'hourly'        => 0,
                'hourly_raised' => 0,
                'steps'    => [
                    [
                        'text' => 'Sign in to hPanel and open Emails.',
                        'note' => '',
                    ],
                    [
                        'text' => 'Choose the domain and set up its email.',
                        'note' => '',
                    ],
                ],
                'link'     => [
                    'label' => 'Hostinger\'s own steps',
                    'url'   => 'https://www.hostinger.com/support/1583217-how-to-create-and-manage-mailboxes-for-hostinger-email/',
                ],
            ],
            self::SITEGROUND => [
                'name'     => 'SiteGround',
                'machines' => ['siteground.biz', 'siteground.eu', 'siteground.us', 'siteground.asia'],
                // Its sites take mail in through a filter of its own
                'mail'     => ['mailspamprotection.com'],
                'server'   => '',
                'outgoing' => '',
                'zone_ns'  => [],
                'hourly'        => 0,
                'hourly_raised' => 0,
                'steps'    => [
                    [
                        'text' => 'Sign in to SiteGround, open Websites, then Site Tools for the site.',
                        'note' => '',
                    ],
                    [
                        'text' => 'Open Email, then Accounts.',
                        'note' => '',
                    ],
                ],
                'link'     => [
                    'label' => 'SiteGround\'s own steps',
                    'url'   => 'https://www.siteground.com/tutorials/getting-started/create-email-accounts',
                ],
            ],
        ];
    }
}
