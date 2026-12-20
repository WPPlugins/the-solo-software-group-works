<?php
// src/Mail/Hosts/DnsHosts.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail\Hosts;

defined('ABSPATH') || exit;

use TSSG\Works\Mail\Discovery;
use TSSG\Works\Mail\ServerPresets;

/**
 * Where a domain's DNS is managed, by the name servers it names
 * (MAIL.md, Part 8, The checkup, and decision 67): the company a
 * person signs in to, to set the record a checkup row asks for, and
 * that company's own page on adding one. A data map, as HostGuides
 * is, read by Checkup alone, and only where a row has a record to
 * set, so a page that draws the last run asks DNS nothing.
 *
 * Each host is:
 *   name  the company, as a person names it
 *   ns    what the names of its name servers end in
 *   url   its own page on adding a TXT record
 *
 * A domain is read by the name servers of its zone: a name with none
 * of its own is read by its parent's, as a DMARC record is. Where no
 * name server ends in one of these, a row says where DNS is usually
 * managed and offers no link. The pages were read on 8 December 2026,
 * all but Bluehost's and SiteGround's, which answer an automated
 * request with a challenge: theirs are the addresses a search engine
 * holds for those pages, and want a look in a browser.
 */
final class DnsHosts
{
    /**
     * The company that manages a domain's DNS, or null where Works
     * does not know it by its name servers, or DNS did not answer.
     *
     * @return array{name: string, url: string}|null
     */
    public static function of(string $domain): ?array
    {
        foreach (self::servers($domain) ?? [] as $server) {
            foreach (self::all() as $host) {
                foreach ($host['ns'] as $ending) {
                    if (ServerPresets::endsIn($server, $ending)) {
                        return ['name' => $host['name'], 'url' => $host['url']];
                    }
                }
            }
        }

        return null;
    }

    /**
     * The names of the name servers that serve a domain's zone, the
     * world's answer to where its DNS is: the domain's own, or the
     * nearest parent's where it has none. Null where DNS did not
     * answer, and [] where no name up to the domain's last two
     * labels has any.
     *
     * @return list<string>|null
     */
    public static function servers(string $domain): ?array
    {
        $name    = strtolower(trim($domain, '. '));
        $records = $name !== '' ? Discovery::records($name, DNS_NS) : null;

        while ($records === [] && substr_count($name, '.') > 1) {
            $name    = (string) substr($name, strpos($name, '.') + 1);
            $records = Discovery::records($name, DNS_NS);
        }

        if ($records === null) {
            return null;
        }

        $servers = array_map(
            static fn ($record): string => strtolower(rtrim((string) (is_array($record) ? ($record['target'] ?? '') : ''), '.')),
            $records
        );

        return array_values(array_unique(array_filter($servers, 'strlen')));
    }

    /** @return list<array{name: string, ns: list<string>, url: string}> */
    private static function all(): array
    {
        return [
            [
                'name' => 'Bluehost',
                'ns'   => ['bluehost.com'],
                'url'  => 'https://www.bluehost.com/help/article/dm-guide-to-the-dns-tab-in-the-account-manager',
            ],
            [
                // BasicDNS, PremiumDNS and FreeDNS
                'name' => 'Namecheap',
                'ns'   => ['registrar-servers.com'],
                'url'  => 'https://www.namecheap.com/support/knowledgebase/article.aspx/317/2237/how-do-i-add-txtspfdkimdmarc-records-for-my-domain/',
            ],
            [
                // Its web hosting's DNS, kept in cPanel
                'name' => 'Namecheap',
                'ns'   => ['namecheaphosting.com'],
                'url'  => 'https://www.namecheap.com/support/knowledgebase/article.aspx/9256/29/how-to-edit-dns-zone-in-cpanel/',
            ],
            [
                // Any first label: ns1, pixel, ...
                'name' => 'Hostinger',
                'ns'   => ['dns-parking.com'],
                'url'  => 'https://www.hostinger.com/support/1583664-how-to-manage-txt-records-at-hostinger/',
            ],
            [
                // Its central DNS, and the per-server names before it
                'name' => 'SiteGround',
                'ns'   => ['siteground.net', 'siteground.us', 'siteground.eu', 'siteground.asia'],
                'url'  => 'https://www.siteground.com/kb/manage-dns-records/',
            ],
            [
                // Its standard name servers, and Foundation DNS's
                // phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- the end of a name server's name, read against DNS's answer, and a link to Cloudflare's own help page; nothing is loaded from either
                'name' => 'Cloudflare',
                'ns'   => ['ns.cloudflare.com', 'foundationdns.com', 'foundationdns.net', 'foundationdns.org'],
                'url'  => 'https://developers.cloudflare.com/dns/manage-dns-records/how-to/create-dns-records/',
                // phpcs:enable PluginCheck.CodeAnalysis.Offloading.OffloadedContent
            ],
            [
                'name' => 'GoDaddy',
                'ns'   => ['domaincontrol.com'],
                'url'  => 'https://www.godaddy.com/help/add-a-txt-record-19232',
            ],
        ];
    }
}
