<?php
// src/Mail/Parties.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\MailParties;
use TSSG\Works\Mail\Parties\PersonParties;
use TSSG\Works\Mail\Parties\TeamParties;
use TSSG\Works\Model\MailThread;

/**
 * Who an email address belongs to, as far as the business knows
 * (MAIL.md, Part 11, Who an address is). Core's own sources answer
 * for the team and for the address book, and each app lists its
 * answer in mailParties(): the CRM's for clients, their contacts and
 * client drafts. So mail never names a client's class, and an app
 * that is not installed is simply not asked.
 *
 * Where one address answers to several, a client wins, then a vendor,
 * then a teammate, then an address-book person. Two clients who share
 * an address are both answered, and the person picks.
 *
 * The sources say what they hold and nothing of who asks. search(),
 * which a person's typing reaches, holds back what that person may
 * not see: a Servicer is offered teammates and the address book and no
 * client (Part 19), nobody is offered the records of an app they were
 * not given, and nobody is offered an address they may not write to
 * (closing()). byAddress() is asked by the sync, which reads mail for
 * the business and not for a person, and holds nothing back.
 */
final class Parties
{
    public const KIND_CLIENT = 'client';
    public const KIND_VENDOR = 'vendor';
    public const KIND_TEAM   = 'team';
    public const KIND_PERSON = 'person';

    /** Who wins where one address answers to several, the winner first. */
    public const KINDS = [self::KIND_CLIENT, self::KIND_VENDOR, self::KIND_TEAM, self::KIND_PERSON];

    /** The most addresses asked about at once: an email's To and Cc are held to fewer. */
    private const MOST_ADDRESSES = 200;

    /** How many of each source's matches on a name are read to find who goes by it. */
    private const NAMESAKES = 10;

    /** The longest search a person's typing sends on, in characters. */
    private const TERM_LENGTH = 100;

    /**
     * Core's own sources, asked before any app's: the team, and the
     * address book in the edition that carries it.
     */
    private const CORE = [TeamParties::class, PersonParties::class];

    /** @var list<array{app: string, source: MailParties}>|null the sources, each with the app that named it ('' for core's), made once a request */
    private static ?array $sources = null;

    // -- Whose an address is

    /**
     * Whose these addresses are, the one that wins first. An address
     * nobody is known at is left out.
     *
     * @param list<string> $addresses
     * @return array<string, list<array{model: class-string, id: int, name: string, kind: string}>> by address, lower case
     */
    public static function byAddress(array $addresses): array
    {
        $asked = self::clean($addresses);

        if ($asked === []) {
            return [];
        }

        $found = [];

        foreach (self::sources() as ['source' => $source]) {
            foreach ($source->byAddress($asked) as $address => $parties) {
                $address = strtolower((string) $address);

                // A source is believed about what it was asked
                if (!in_array($address, $asked, true) || !is_array($parties)) {
                    continue;
                }

                foreach ($parties as $party) {
                    $party = self::shaped($party);

                    if ($party !== null) {
                        $found[$address][] = $party;
                    }
                }
            }
        }

        foreach ($found as $address => $parties) {
            $found[$address] = self::ordered($parties);
        }

        return $found;
    }

    /**
     * The one an address belongs to first, or null for a stranger.
     *
     * @return array{model: class-string, id: int, name: string, kind: string}|null
     */
    public static function known(string $address): ?array
    {
        $address = strtolower(trim($address));

        return self::byAddress([$address])[$address][0] ?? null;
    }

    /**
     * The Inbox tab a party is listed under: Clients for a client,
     * Other for everyone else the business knows.
     */
    public static function tab(string $kind): string
    {
        return $kind === self::KIND_CLIENT ? MailThread::KIND_CLIENT : MailThread::KIND_OTHER;
    }

    // -- Finding someone to write to

    /**
     * The closest matches on a name or an address, for the To field
     * of an email: a match on the name ahead of one on the address
     * alone, then the kinds in the order they win, so typing a
     * person's surname finds them before a client whose address holds
     * it (Grok's receipt of 3.1.0-rc.1). Someone with no
     * access to the business's records, a Servicer, is offered
     * teammates and the address book (MAIL.md, Part 19), and no
     * client or vendor.
     *
     * @param int|null $userId who is typing: the person signed in where none is given
     * @return list<array{model: class-string, id: int, name: string, kind: string, address: string}>
     */
    public static function search(string $term, int $limit = 10, ?int $userId = null): array
    {
        $term   = mb_substr(trim($term), 0, self::TERM_LENGTH, 'UTF-8');
        $userId = $userId ?? get_current_user_id();

        if ($term === '' || $limit <= 0 || !Access::isFieldUser($userId)) {
            return [];
        }

        $kinds = Access::isCrmUser($userId) ? self::KINDS : [self::KIND_TEAM, self::KIND_PERSON];
        $found = [];

        foreach (self::sources() as ['app' => $app, 'source' => $source]) {
            if ($app !== '' && !Access::hasApp($app, $userId)) {
                continue;
            }

            foreach ($source->search($term, $limit) as $match) {
                $party   = self::shaped($match);
                $address = strtolower(trim((string) (is_array($match) ? ($match['address'] ?? '') : '')));

                if ($party === null || $address === '' || !in_array($party['kind'], $kinds, true)) {
                    continue;
                }

                // One row a record and an address, whichever source said it first
                $found[$party['model'] . ' ' . $party['id'] . ' ' . $address] ??= $party + ['address' => $address];
            }
        }

        // An address-book entry for an address a record holds is offered
        // only to whoever may write to that record (closing())
        $found = array_values($found);
        $known = self::byAddress(array_column($found, 'address'));
        $found = array_filter($found, static fn (array $party): bool => self::closing($known[$party['address']] ?? [], $userId) === null);
        $named = array_filter($found, static fn (array $party): bool => mb_stripos((string) $party['name'], $term, 0, 'UTF-8') !== false);

        return array_slice(array_merge(
            self::ordered(array_values($named)),
            self::ordered(array_values(array_diff_key($found, $named)))
        ), 0, $limit);
    }

    /**
     * The record that keeps a person from writing to an address, or
     * null where they may write to it (MAIL.md, Part 19), from the
     * parties the address answers to (byAddress()). A teammate's
     * address is the team's, whoever else it belongs to. An address a
     * record holds, a client's or a vendor's, opens to whoever may
     * write to one of those records: the core tier and the app's own
     * grant. The address book opens only an address no record holds,
     * so a client's address is not written to by being in the address
     * book too (security pass 6). An address nobody answers for is the
     * caller's to judge.
     *
     * @param list<array{model: class-string, id: int, name: string, kind: string}> $parties
     * @return array{model: class-string, id: int, name: string, kind: string}|null the record that wins, to be named
     */
    public static function closing(array $parties, int $userId): ?array
    {
        if (in_array(self::KIND_TEAM, array_column($parties, 'kind'), true)) {
            return null;
        }

        $records = array_values(array_filter($parties, static fn (array $party): bool => $party['kind'] !== self::KIND_PERSON));

        if ($records === []) {
            return null;
        }

        $core = Access::isCrmUser($userId);

        foreach ($records as $party) {
            if ($core && Apps::holds($party['model'], $userId)) {
                return null;
            }
        }

        return $records[0];
    }

    /**
     * The clients and teammates who go by a name, each with an
     * address of theirs: what the impostor test asks (Part 12). A
     * name is the same name whatever its case and spacing, and
     * written "Collins, Ava" as well as "Ava Collins".
     *
     * @return list<array{model: class-string, id: int, name: string, kind: string, address: string}>
     */
    public static function named(string $name): array
    {
        $wanted = self::plainName($name);

        if ($wanted === '') {
            return [];
        }

        $found = [];

        foreach (self::sources() as ['source' => $source]) {
            foreach ($source->search(mb_substr(trim($name), 0, self::TERM_LENGTH, 'UTF-8'), self::NAMESAKES) as $match) {
                $party   = self::shaped($match);
                $address = strtolower(trim((string) (is_array($match) ? ($match['address'] ?? '') : '')));

                if ($party === null || $address === '' || !in_array($party['kind'], [self::KIND_CLIENT, self::KIND_TEAM], true)) {
                    continue;
                }

                if (self::plainName($party['name']) === $wanted) {
                    $found[] = $party + ['address' => $address];
                }
            }
        }

        return $found;
    }

    /**
     * A name as two are compared: lower case, one space between its
     * words, no quotes, and "Collins, Ava" turned to "ava collins".
     */
    public static function plainName(string $name): string
    {
        $name  = mb_strtolower(trim(str_replace(['"', "'"], '', $name)), 'UTF-8');
        $parts = array_map('trim', explode(',', $name));

        if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
            $name = $parts[1] . ' ' . $parts[0];
        }

        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    // -- The sources

    /**
     * Core's sources and each app's, made once a request. A class an
     * edition does not carry, or one that is no source, is passed
     * over. The apps are gone through one by one, as Apps::merged()
     * goes through them, so that each source keeps the app that
     * named it and search() can ask whether a person was given it.
     *
     * @return list<array{app: string, source: MailParties}>
     */
    private static function sources(): array
    {
        if (self::$sources !== null) {
            return self::$sources;
        }

        $named = array_map(static fn(string $class): array => ['', $class], self::CORE);

        foreach (Apps::all() as $slug => $app) {
            foreach ($app::mailParties() as $class) {
                $named[] = [(string) $slug, $class];
            }
        }

        self::$sources = [];

        foreach ($named as [$app, $class]) {
            if (is_string($class) && class_exists($class) && is_subclass_of($class, MailParties::class)) {
                self::$sources[] = ['app' => $app, 'source' => new $class()];
            }
        }

        return self::$sources;
    }

    /**
     * Addresses as the sources are asked: lower case, each once, and
     * only what could be an address.
     *
     * @return list<string>
     */
    private static function clean(array $addresses): array
    {
        $clean = [];

        foreach ($addresses as $address) {
            $address = strtolower(trim((string) $address));

            if ($address !== '' && str_contains($address, '@')) {
                $clean[$address] = true;
            }
        }

        return array_slice(array_keys($clean), 0, self::MOST_ADDRESSES);
    }

    /**
     * One answer of a source as core keeps it, or null where it
     * names no record of a kind core knows.
     *
     * @return array{model: class-string, id: int, name: string, kind: string}|null
     */
    private static function shaped(mixed $party): ?array
    {
        if (!is_array($party)) {
            return null;
        }

        $model = (string) ($party['model'] ?? '');
        $id    = (int) ($party['id'] ?? 0);
        $kind  = (string) ($party['kind'] ?? '');

        if ($model === '' || $id <= 0 || !in_array($kind, self::KINDS, true)) {
            return null;
        }

        return ['model' => $model, 'id' => $id, 'name' => trim((string) ($party['name'] ?? '')), 'kind' => $kind];
    }

    /**
     * Parties in the order they win, those of one kind as their
     * source gave them.
     *
     * @param list<array<string, mixed>> $parties
     * @return list<array<string, mixed>>
     */
    private static function ordered(array $parties): array
    {
        $byKind = array_fill_keys(self::KINDS, []);

        foreach ($parties as $party) {
            $byKind[$party['kind']][] = $party;
        }

        return array_merge(...array_values($byKind));
    }
}
