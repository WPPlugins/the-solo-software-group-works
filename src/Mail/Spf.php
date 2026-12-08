<?php
// src/Mail/Spf.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use Closure;

/**
 * What a domain's SPF record says of a sender (MAIL.md, Part 8, The
 * checkup). The record is read the way a receiving server reads it
 * (RFC 7208), through this server's own resolver and within the same
 * limits: ten lookups, two names that answer nothing, ten mail
 * servers for one mx. A record a receiving server gives up on is one
 * this gives up on too, and says why.
 *
 * A sender is a server's address. A provider whose servers are too
 * many to name is asked after by the record of its own that a
 * business's record names with include (_spf.google.com), and the
 * answer is the one a server gives for a server that record lists.
 *
 * Works expands no macro and asks no exists or ptr. A record that
 * reaches one before it has an answer is one Works cannot read from
 * here, and says so (UNREAD) rather than guess.
 */
final class Spf
{
    public const PASS      = 'pass';
    public const FAIL      = 'fail';
    public const SOFTFAIL  = 'softfail';
    public const NEUTRAL   = 'neutral';
    public const NONE      = 'none';
    public const PERMERROR = 'permerror';
    public const TEMPERROR = 'temperror';
    public const UNREAD    = 'unread';

    private const MOST_LOOKUPS = 10;
    private const MOST_VOID    = 2;
    private const MOST_MX      = 10;

    /** What a matching term answers, by its qualifier. */
    private const QUALIFIERS = ['+' => self::PASS, '-' => self::FAIL, '~' => self::SOFTFAIL, '?' => self::NEUTRAL];

    private int $lookups = 0;
    private int $void    = 0;
    private string $why  = '';

    /**
     * @param string       $ip       the sender's address, '' where a provider's record is asked after
     * @param list<string> $includes a provider's own records, any of which names its servers
     * @param Closure      $read     a name's records of one kind, as Discovery::records()
     */
    private function __construct(
        private readonly string $ip,
        private readonly array $includes,
        private readonly Closure $read
    ) {
    }

    // -- Asking

    /**
     * The domain's SPF records, each whole, or null where DNS gave no
     * answer. A server that finds more than one obeys none.
     *
     * @return list<string>|null
     */
    public static function records(string $domain, ?Closure $read = null): ?array
    {
        return (new self('', [], $read ?? self::resolver()))->recordsOf(self::name($domain));
    }

    /**
     * What the domain's record says of mail sent from $ip.
     *
     * @return array{result: string, why: string}
     */
    public static function forAddress(string $domain, string $ip, ?Closure $read = null): array
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return ['result' => self::UNREAD, 'why' => ''];
        }

        return (new self($ip, [], $read ?? self::resolver()))->answer($domain);
    }

    /**
     * What the domain's record says of mail sent from a provider's
     * servers: pass where it reaches an include of the provider's own
     * record before any other term decides.
     *
     * @param list<string> $includes the provider's own records
     * @return array{result: string, why: string}
     */
    public static function forProvider(string $domain, array $includes, ?Closure $read = null): array
    {
        return (new self('', array_map([self::class, 'name'], $includes), $read ?? self::resolver()))->answer($domain);
    }

    private static function resolver(): Closure
    {
        return Closure::fromCallable([Discovery::class, 'records']);
    }

    /** @return array{result: string, why: string} */
    private function answer(string $domain): array
    {
        $result = $this->evaluate(self::name($domain));

        return ['result' => $result, 'why' => $result === self::PERMERROR ? $this->why : ''];
    }

    // -- Reading a record

    /**
     * check_host() of RFC 7208, for one domain: the record read whole
     * first, since a server sets aside a record with any term it
     * cannot read, then its terms in order, the first that matches
     * deciding, then its redirect=, and neutral where nothing decides.
     */
    private function evaluate(string $domain): string
    {
        $records = $this->recordsOf($domain);

        if ($records === null) {
            return self::TEMPERROR;
        }

        if ($records === []) {
            return self::NONE;
        }

        if (count($records) > 1) {
            return $this->error($domain . ' has ' . count($records) . ' SPF records');
        }

        $record = $this->parse($records[0]);

        if ($record === null) {
            return self::PERMERROR;
        }

        foreach ($record['terms'] as $term) {
            $result = $this->term($term, $domain);

            if ($result !== '') {
                return $result;
            }
        }

        return $record['redirect'] === '' ? self::NEUTRAL : $this->redirect($record['redirect']);
    }

    /**
     * A record's mechanisms and its redirect=, or null where a term is
     * not SPF, with why set. exp= and modifiers SPF does not define
     * change no answer, and are passed over.
     *
     * @return array{terms: list<array{qualifier: string, name: string, argument: string, prefix: string, prefix6: string}>, redirect: string}|null
     */
    private function parse(string $record): ?array
    {
        $terms    = [];
        $redirect = null;

        // The first term is v=spf1 itself
        foreach (array_slice(preg_split('/\s+/', trim($record)) ?: [], 1) as $term) {
            if (preg_match('/^([a-z][a-z0-9_.-]*)=(.*)$/i', $term, $modifier) === 1) {
                if (strtolower($modifier[1]) !== 'redirect') {
                    continue;
                }

                if ($redirect !== null) {
                    return $this->failed('it has more than one redirect');
                }

                $redirect = $modifier[2];

                if (!str_contains($redirect, '%') && !self::isDomain(self::name($redirect))) {
                    return $this->failed('its redirect names "' . $redirect . '", which is not a domain');
                }

                continue;
            }

            if (preg_match('#^([+\-~?]?)(all|include|a|mx|ptr|ip4|ip6|exists)(?::([^/]+))?(?:/(\d{1,3}))?(?://(\d{1,3}))?$#i', $term, $part) !== 1) {
                return $this->failed('it holds "' . $term . '", which is not SPF');
            }

            $parsed = [
                'qualifier' => $part[1] !== '' ? $part[1] : '+',
                'name'      => strtolower($part[2]),
                'argument'  => $part[3] ?? '',
                'prefix'    => $part[4] ?? '',
                'prefix6'   => $part[5] ?? '',
            ];

            if (!self::wellFormed($parsed)) {
                return $this->failed('it holds "' . $term . '", which is not SPF');
            }

            $terms[] = $parsed;
        }

        return ['terms' => $terms, 'redirect' => (string) $redirect];
    }

    /**
     * Whether a mechanism has what its kind takes: a domain where it
     * names one, a network for ip4 and ip6, nothing for all. A domain
     * with a macro in it is taken as one, and Works stops where it is
     * reached.
     *
     * @param array{name: string, argument: string, prefix: string, prefix6: string} $term
     */
    private static function wellFormed(array $term): bool
    {
        $argument = $term['argument'];
        $prefix   = $term['prefix'];
        $prefix6  = $term['prefix6'];
        $domain   = str_contains($argument, '%') || self::isDomain(self::name($argument));
        $bare     = $prefix === '' && $prefix6 === '';

        return match ($term['name']) {
            'all'               => $argument === '' && $bare,
            'include', 'exists' => $argument !== '' && $domain && $bare,
            'ptr'               => ($argument === '' || $domain) && $bare,
            'a', 'mx'           => ($argument === '' || $domain)
                && ($prefix === '' || (int) $prefix <= 32)
                && ($prefix6 === '' || (int) $prefix6 <= 128),
            'ip4'               => filter_var($argument, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
                && ($prefix === '' || (int) $prefix <= 32) && $prefix6 === '',
            'ip6'               => filter_var($argument, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
                && ($prefix === '' || (int) $prefix <= 128) && $prefix6 === '',
            default             => false,
        };
    }

    /**
     * One mechanism: what it answers where it matches, '' where it
     * does not, or the error that ends the reading.
     *
     * @param array{qualifier: string, name: string, argument: string, prefix: string, prefix6: string} $term
     */
    private function term(array $term, string $domain): string
    {
        $argument = $term['argument'];

        if (str_contains($argument, '%') || in_array($term['name'], ['exists', 'ptr'], true)) {
            return self::UNREAD;
        }

        $matched = match ($term['name']) {
            'all'     => true,
            'include' => $this->includes(self::name($argument)),
            'a'       => $this->a(self::name($argument !== '' ? $argument : $domain), $term['prefix'], $term['prefix6']),
            'mx'      => $this->mx(self::name($argument !== '' ? $argument : $domain), $term['prefix'], $term['prefix6']),
            'ip4'     => $this->ip !== '' && self::holds($argument, $term['prefix'] === '' ? 32 : (int) $term['prefix'], $this->ip),
            default   => $this->ip !== '' && self::holds($argument, $term['prefix'] === '' ? 128 : (int) $term['prefix'], $this->ip),
        };

        if (is_string($matched)) {
            return $matched;
        }

        return $matched ? self::QUALIFIERS[$term['qualifier']] : '';
    }

    /** include: matches where the named record passes the sender. */
    private function includes(string $target): bool|string
    {
        if (!$this->lookup()) {
            return $this->tooMany();
        }

        // A provider's own record is reached: a server reading it for
        // one of the provider's servers finds it there
        if (in_array($target, $this->includes, true)) {
            return true;
        }

        return match ($result = $this->evaluate($target)) {
            self::PASS                                => true,
            self::FAIL, self::SOFTFAIL, self::NEUTRAL => false,
            self::NONE                                => $this->error('it includes ' . $target . ', which has no SPF record'),
            default                                   => $result,
        };
    }

    private function redirect(string $target): string
    {
        if (str_contains($target, '%')) {
            return self::UNREAD;
        }

        $target = self::name($target);

        if (!$this->lookup()) {
            return $this->tooMany();
        }

        if (in_array($target, $this->includes, true)) {
            return self::PASS;
        }

        $result = $this->evaluate($target);

        return $result === self::NONE
            ? $this->error('its redirect names ' . $target . ', which has no SPF record')
            : $result;
    }

    /** a: matches where the name answers at the sender's address. */
    private function a(string $name, string $prefix4, string $prefix6): bool|string
    {
        if (!$this->lookup()) {
            return $this->tooMany();
        }

        // A provider is asked after by its record, never an address
        if ($this->ip === '') {
            return false;
        }

        $addresses = $this->addressesOf($name);

        if ($addresses === null) {
            return self::TEMPERROR;
        }

        return $addresses === [] ? $this->voided() : $this->anyHolds($addresses, $prefix4, $prefix6);
    }

    /** mx: matches where one of the name's mail servers answers at the sender's address. */
    private function mx(string $name, string $prefix4, string $prefix6): bool|string
    {
        if (!$this->lookup()) {
            return $this->tooMany();
        }

        if ($this->ip === '') {
            return false;
        }

        $servers = ($this->read)($name, DNS_MX);

        if ($servers === null) {
            return self::TEMPERROR;
        }

        if ($servers === []) {
            return $this->voided();
        }

        if (count($servers) > self::MOST_MX) {
            return $this->error($name . ' names more than ten mail servers');
        }

        foreach ($servers as $server) {
            $target = self::name((string) ($server['target'] ?? ''));

            // A record that names no server says the domain takes no mail
            if ($target === '') {
                continue;
            }

            $addresses = $this->addressesOf($target);

            if ($addresses === null) {
                return self::TEMPERROR;
            }

            if ($this->anyHolds($addresses, $prefix4, $prefix6)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $addresses */
    private function anyHolds(array $addresses, string $prefix4, string $prefix6): bool
    {
        $bits = str_contains($this->ip, ':')
            ? ($prefix6 === '' ? 128 : min(128, (int) $prefix6))
            : ($prefix4 === '' ? 32 : min(32, (int) $prefix4));

        foreach ($addresses as $address) {
            if (self::holds($address, $bits, $this->ip)) {
                return true;
            }
        }

        return false;
    }

    // -- DNS

    /** @return list<string>|null */
    private function recordsOf(string $domain): ?array
    {
        $found = ($this->read)($domain, DNS_TXT);

        if ($found === null) {
            return null;
        }

        $records = [];

        foreach ($found as $record) {
            // A long record arrives in pieces, read as one
            $text = isset($record['entries']) && is_array($record['entries'])
                ? implode('', $record['entries'])
                : (string) ($record['txt'] ?? '');

            if (preg_match('/^v=spf1( |$)/i', $text) === 1) {
                $records[] = $text;
            }
        }

        return $records;
    }

    /**
     * The addresses a name answers at, of the sender's own family,
     * since that is the one a server compares, or null where DNS gave
     * no answer.
     *
     * @return list<string>|null
     */
    private function addressesOf(string $name): ?array
    {
        $v6      = str_contains($this->ip, ':');
        $records = ($this->read)($name, $v6 ? DNS_AAAA : DNS_A);

        if ($records === null) {
            return null;
        }

        return array_values(array_filter(array_map(
            static fn (array $record): string => (string) ($record[$v6 ? 'ipv6' : 'ip'] ?? ''),
            $records
        )));
    }

    // -- Limits and errors

    /** Counts a lookup. False once the record has asked for more than a server allows. */
    private function lookup(): bool
    {
        return ++$this->lookups <= self::MOST_LOOKUPS;
    }

    private function tooMany(): string
    {
        return $this->error('it needs more than ten lookups');
    }

    /** A name that answered nothing: no match, until there are too many. */
    private function voided(): bool|string
    {
        return ++$this->void > self::MOST_VOID
            ? $this->error('more than two of the names it asks after have no records')
            : false;
    }

    private function error(string $why): string
    {
        $this->why = $why;

        return self::PERMERROR;
    }

    /** Sets why, and answers null for parse() to return. */
    private function failed(string $why): ?array
    {
        $this->why = $why;

        return null;
    }

    // -- Names and addresses

    private static function name(string $name): string
    {
        return strtolower(rtrim(trim($name), '.'));
    }

    /** A name SPF can ask after: dotted labels, an underscore allowed, as in _spf.google.com. */
    private static function isDomain(string $name): bool
    {
        return strlen($name) <= 253 && preg_match('/^([a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $name) === 1;
    }

    /** Whether the network's first $bits bits are the address's own. */
    private static function holds(string $network, int $bits, string $address): bool
    {
        if (filter_var($network, FILTER_VALIDATE_IP) === false || filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $net = (string) inet_pton($network);
        $ip  = (string) inet_pton($address);

        if (strlen($net) !== strlen($ip)) {
            return false;
        }

        $whole = intdiv($bits, 8);
        $rest  = $bits % 8;

        if (strncmp($net, $ip, $whole) !== 0) {
            return false;
        }

        if ($rest === 0) {
            return true;
        }

        $mask = (0xff << (8 - $rest)) & 0xff;

        return (ord($net[$whole]) & $mask) === (ord($ip[$whole]) & $mask);
    }
}
