<?php
// src/Mail/Discovery.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Mail\Hosts\HostGuides;

/**
 * Finds where a business's mail is, and which servers are worth
 * signing in to for an address (MAIL.md, Part 5). It reads names and
 * records and opens no connection to a mail server: signing in is
 * SmtpTransport's alone (Part 17), and Mailboxes::connect() tries
 * what this hands it one server at a time.
 *
 * DNS is read through the server's own resolver. No outside service
 * is asked anything, and the one file fetched is the domain's own.
 */
final class Discovery
{
    /** Mail for the domain is delivered to the machine the site is on. */
    public const HERE = 'here';

    /** To a provider ServerPresets knows by name. */
    public const PROVIDER = 'provider';

    /** To a web host HostGuides knows by name, which is not this machine. */
    public const HOST = 'host';

    /** To a server Works knows nothing of. */
    public const ELSEWHERE = 'elsewhere';

    /** Nowhere: the domain names no mail server and has no address of its own. */
    public const NOWHERE = 'nowhere';

    /** DNS gave no answer, so nothing is known either way. */
    public const UNREAD = 'unread';

    /** The names a mail server goes by on a domain that says nothing else, as labels in front of it. */
    private const USUAL_NAMES = ['mail', 'smtp'];

    /** The most servers handed back for one address. Each is a sign-in a person waits on. */
    private const MOST_SERVERS = 6;

    private const FILE_SECONDS   = 5;
    private const FILE_MAX_BYTES = 16384;

    // -- Where the mail is

    /**
     * Where a domain's mail is delivered, read from its MX records:
     * what Mail setup's first step says. key is the preset's for a
     * provider and the guide's for a host, and server the first mail
     * server's name.
     *
     * @return array{where: string, key: string, server: string}
     */
    public static function locate(string $domain): array
    {
        $servers = self::mailServers($domain);

        if ($servers === null) {
            return self::at(self::UNREAD);
        }

        if ($servers === []) {
            return self::at(self::NOWHERE);
        }

        foreach ($servers as $server) {
            $preset = ServerPresets::ofMailServer($server);
            if ($preset !== null) {
                return self::at(self::PROVIDER, $preset['key'], $server);
            }
        }

        if (self::isThisMachine($servers)) {
            return self::at(self::HERE, '', $servers[0]);
        }

        foreach ($servers as $server) {
            $host = HostGuides::ofMailServer($server);
            if ($host !== null) {
                return self::at(self::HOST, $host, $server);
            }
        }

        return self::at(self::ELSEWHERE, '', $servers[0]);
    }

    /** @return array{where: string, key: string, server: string} */
    private static function at(string $where, string $key = '', string $server = ''): array
    {
        return ['where' => $where, 'key' => $key, 'server' => $server];
    }

    /**
     * Whether mail for a domain is delivered where a mailbox's server
     * is (MAIL.md, Part 8, The checkup), so that mail sent back to
     * the mailbox's address lands in it: to the same provider, or to
     * the same machine. The first mail server is the one asked, since
     * the others take mail only while it cannot. Null where DNS gave
     * no answer.
     */
    public static function deliversTo(string $domain, string $server): ?bool
    {
        $servers = self::mailServers($domain);

        if ($servers === null) {
            return null;
        }

        if ($servers === []) {
            return false;
        }

        $first    = $servers[0];
        $provider = ServerPresets::keyOfServer($server);

        if ($provider !== null) {
            return (ServerPresets::ofMailServer($first)['key'] ?? '') === $provider;
        }

        if (array_intersect(self::addressesOf($first), self::addressesOf($server)) !== []) {
            return true;
        }

        // A machine answers at more than one address: the server's
        // name at one, the site's own at another
        return self::isThisMachine([$server]) && self::isThisMachine([$first]);
    }

    /**
     * The servers mail for a domain is handed to, first choice first,
     * or null where DNS gave no answer. A domain with no MX record
     * has its mail handed to its own address, so where it has one it
     * is its own mail server.
     *
     * @return list<string>|null
     */
    private static function mailServers(string $domain): ?array
    {
        $records = self::records($domain, DNS_MX);

        if ($records === null) {
            return null;
        }

        usort($records, static fn (array $a, array $b): int => (int) ($a['pri'] ?? 0) <=> (int) ($b['pri'] ?? 0));

        // A record that names no server says the domain takes no mail
        $servers = [];
        foreach ($records as $record) {
            $server = strtolower(rtrim((string) ($record['target'] ?? ''), '.'));

            if ($server !== '') {
                $servers[] = $server;
            }
        }

        if ($records === [] && self::addressesOf($domain) !== []) {
            $servers[] = $domain;
        }

        return $servers;
    }

    /**
     * Whether any of these servers is the machine the site is on: one
     * of them answers at an address the machine holds. A shared host
     * serves each site on an address of its own beside the one its
     * name answers at, and a site behind a proxy has its name answer
     * at the proxy, so the addresses on the machine's own network
     * cards count too, where PHP may read them. A machine that holds
     * a private address alone can still fail the test while the mail
     * is here, and the mailbox is then found as any other is.
     *
     * @param list<string> $servers
     */
    private static function isThisMachine(array $servers): bool
    {
        $mine = array_merge(
            self::addressesOf((string) gethostname()),
            self::addressesOf(self::siteHost()),
            self::cardAddresses()
        );

        foreach ($servers as $server) {
            if (array_intersect(self::addressesOf($server), $mine) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a server is the machine the site is on, as a mailbox
     * made in the host's panel has it: what it sends leaves as the
     * site's own mail does (MAIL.md, Part 8, The checkup).
     */
    public static function isHere(string $server): bool
    {
        return $server !== '' && self::isThisMachine([$server]);
    }

    // -- The servers for an address

    /**
     * The servers worth signing in to for an address, the likeliest
     * first (MAIL.md, The guided path): its provider's, where it has
     * one Works knows. Otherwise the machine's own name where the
     * mail is here, then what the domain's own autoconfig file names,
     * then its SRV records, then the usual names. Every one is a
     * server Mailboxes::serverRefusal() lets Works connect to, on a
     * port mail is sent on.
     *
     * An empty list says there is nothing to try: the address is at
     * a provider Works cannot sign in to, or its domain names nothing.
     *
     * @return list<array{host: string, port: int, username: string}>
     */
    public static function serversFor(string $address): array
    {
        $address = trim($address);

        if (!is_email($address)) {
            return [];
        }

        $domain = strtolower((string) substr(strrchr($address, '@'), 1));

        $preset = ServerPresets::ofAddress($address);
        if ($preset !== null) {
            return self::worthTrying(self::onPorts($preset['server'], self::portsOf($preset['key']), $address));
        }

        $mail = self::locate($domain);

        if ($mail['where'] === self::PROVIDER) {
            $server = (string) (ServerPresets::ofMailServer($mail['server'])['server'] ?? '');

            return self::worthTrying(self::onPorts($server, self::portsOf($mail['key']), $address));
        }

        $guide = $mail['where'] === self::HOST ? HostGuides::get($mail['key']) : null;
        if ($guide !== null && $guide['server'] !== '') {
            return self::worthTrying(self::onPorts($guide['server'], HostGuides::PORTS, $address));
        }

        $found = [];

        // The machine's own name is the one its certificate carries
        // (Part 17, The server's name)
        if ($mail['where'] === self::HERE) {
            $found = self::onPorts(strtolower((string) gethostname()), Mailboxes::SEND_PORTS, $address);
        }

        $found = array_merge($found, self::fromAutoconfig($domain, $address), self::fromSrv($domain, $address));

        foreach (self::USUAL_NAMES as $label) {
            $found = array_merge($found, self::onPorts($label . '.' . $domain, Mailboxes::SEND_PORTS, $address));
        }

        return self::worthTrying($found);
    }

    /** @return int[] */
    private static function portsOf(string $preset): array
    {
        return ServerPresets::get($preset)['ports'] ?? [];
    }

    /**
     * @param int[] $ports
     * @return list<array{host: string, port: int, username: string}>
     */
    private static function onPorts(string $host, array $ports, string $username): array
    {
        return array_map(
            static fn (int $port): array => ['host' => $host, 'port' => $port, 'username' => $username],
            $ports
        );
    }

    /**
     * The servers of a list that Works may connect to, each once and
     * in the order found. The rule is asked once a name, since it
     * resolves the name each time.
     *
     * @param list<array{host: string, port: int, username: string}> $found
     * @return list<array{host: string, port: int, username: string}>
     */
    private static function worthTrying(array $found): array
    {
        $allowed = [];
        $kept    = [];

        foreach ($found as $server) {
            $host = $server['host'];
            $port = $server['port'];

            if (!in_array($port, Mailboxes::SEND_PORTS, true) || isset($kept[$host . ':' . $port])) {
                continue;
            }

            $allowed[$host] ??= Mailboxes::serverRefusal($host, $port) === null;

            if ($allowed[$host]) {
                $kept[$host . ':' . $port] = $server;
            }
        }

        return array_slice(array_values($kept), 0, self::MOST_SERVERS);
    }

    /**
     * What the domain's own autoconfig file names for sending: the
     * file a mail app asks a domain for, at autoconfig.<domain>. It
     * is asked for over HTTPS with the certificate checked, never
     * followed to another address, and read for names and ports
     * alone, each of which is held to the server rule afterwards.
     *
     * @return list<array{host: string, port: int, username: string}>
     */
    private static function fromAutoconfig(string $domain, string $address): array
    {
        if (!function_exists('simplexml_load_string')) {
            return [];
        }

        $response = wp_safe_remote_get('https://autoconfig.' . $domain . '/mail/config-v1.1.xml', [
            'timeout'             => self::FILE_SECONDS,
            'redirection'         => 0,
            'limit_response_size' => self::FILE_MAX_BYTES,
        ]);

        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return [];
        }

        $file = simplexml_load_string(
            (string) wp_remote_retrieve_body($response),
            \SimpleXMLElement::class,
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );

        if ($file === false || !isset($file->emailProvider->outgoingServer)) {
            return [];
        }

        $local = (string) strstr($address, '@', true);
        $found = [];

        foreach ($file->emailProvider->outgoingServer as $server) {
            if ((string) $server['type'] !== 'smtp') {
                continue;
            }

            // The file says how the username is made from the address
            $username = strtr(trim((string) $server->username), [
                '%EMAILADDRESS%'   => $address,
                '%EMAILLOCALPART%' => $local,
                '%EMAILDOMAIN%'    => $domain,
            ]);

            $found[] = [
                'host'     => strtolower(trim((string) $server->hostname)),
                'port'     => (int) $server->port,
                'username' => $username !== '' ? $username : $address,
            ];
        }

        return $found;
    }

    /**
     * What the domain's SRV records name for sending: the service
     * that is TLS from the first byte, then the one that starts it,
     * each in the order the domain ranks its servers.
     *
     * @return list<array{host: string, port: int, username: string}>
     */
    private static function fromSrv(string $domain, string $address): array
    {
        $found = [];

        foreach (['_submissions', '_submission'] as $service) {
            $records = self::records($service . '._tcp.' . $domain, DNS_SRV) ?? [];

            usort($records, static fn (array $a, array $b): int => (int) ($a['pri'] ?? 0) <=> (int) ($b['pri'] ?? 0));

            foreach ($records as $record) {
                $found[] = [
                    'host'     => strtolower(rtrim((string) ($record['target'] ?? ''), '.')),
                    'port'     => (int) ($record['port'] ?? 0),
                    'username' => $address,
                ];
            }
        }

        return $found;
    }

    // -- Reading names

    /**
     * A name's records of one kind, or null where DNS gave no answer
     * or PHP cannot ask here. A name that has none answers []. The
     * one way Mail reads DNS, so Spf reads through it too.
     *
     * @return list<array<string, mixed>>|null
     */
    public static function records(string $name, int $kind): ?array
    {
        if (!function_exists('dns_get_record')) {
            return null;
        }

        // A resolver that fails raises a warning as well as answering false
        $records = @dns_get_record($name, $kind);

        return is_array($records) ? array_values($records) : null;
    }

    /**
     * The addresses on the open internet a name answers at, which a
     * receiving server sees mail from it come from. A private or
     * reserved one is left out, since no server outside sees it.
     *
     * @return list<string>
     */
    public static function publicAddresses(string $name): array
    {
        $flags = FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;

        return array_values(array_filter(
            self::addressesOf($name),
            static fn (string $address): bool => filter_var($address, FILTER_VALIDATE_IP, $flags) !== false
        ));
    }

    /** @return string[] the addresses a name answers at, [] where it has none */
    private static function addressesOf(string $name): array
    {
        return $name !== '' ? (gethostbynamel($name) ?: []) : [];
    }

    /**
     * The IPv4 addresses this machine's network cards hold, as a name
     * answers with them, or [] where PHP may not read them.
     *
     * @return string[]
     */
    private static function cardAddresses(): array
    {
        if (!function_exists('net_get_interfaces')) {
            return [];
        }

        $found = [];
        foreach ((array) @net_get_interfaces() as $card) {
            foreach ((array) ($card['unicast'] ?? []) as $unicast) {
                $address = (string) ($unicast['address'] ?? '');

                if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                    $found[] = $address;
                }
            }
        }

        return $found;
    }

    private static function siteHost(): string
    {
        return strtolower((string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: ''));
    }
}
