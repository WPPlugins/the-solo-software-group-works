<?php
// src/Mail/Parties/TeamParties.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail\Parties;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\MailParties;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Mail\Parties;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettings;

/**
 * Core's answer to who an address belongs to: the team (MAIL.md,
 * Part 11, Who an address is). A teammate is anyone with a Works
 * role, known at the address of their WordPress account, at the
 * reply address on My Profile and at the mailbox they hold. So mail
 * between two teammates is Team mail and never a new sender's
 * (decision 26).
 *
 * The business's own mailboxes answer too, each as itself: mail one
 * of them sends another, a notifier landing in a mailbox Works
 * reads, is the business's own and no stranger's either.
 *
 * The team is small and is read whole, once a request, the way
 * UserSettings reads its roster: the query asks only for accounts
 * that hold a Works tier, since a store's customers are WordPress
 * users too.
 */
final class TeamParties implements MailParties
{
    /** @var list<array{model: class-string, id: int, name: string, kind: string, address: string}>|null one row an address, read once a request */
    private static ?array $roster = null;

    // -- The contract

    public function byAddress(array $addresses): array
    {
        $found = [];

        foreach (self::roster() as $row) {
            if (in_array($row['address'], $addresses, true)) {
                $found[$row['address']][] = self::party($row);
            }
        }

        return $found;
    }

    public function search(string $term, int $limit): array
    {
        $term = mb_strtolower(trim($term), 'UTF-8');

        if ($term === '' || $limit <= 0) {
            return [];
        }

        $opening = [];
        $holding = [];

        foreach (self::roster() as $row) {
            $name = mb_strtolower($row['name'], 'UTF-8');

            // A name or an address that opens with what was typed
            // comes before one that only holds it
            if (str_starts_with($name, $term) || str_starts_with($row['address'], $term)) {
                $opening[] = $row;
            } elseif (str_contains($name, $term) || str_contains($row['address'], $term)) {
                $holding[] = $row;
            }
        }

        return array_slice(array_merge($opening, $holding), 0, $limit);
    }

    // -- The roster

    /**
     * Every address the team is known at, a row an address: each
     * teammate's own, then the business's mailboxes. A mailbox a
     * person holds is theirs, and a shared one is the business's.
     *
     * @return list<array{model: class-string, id: int, name: string, kind: string, address: string}>
     */
    private static function roster(): array
    {
        if (self::$roster !== null) {
            return self::$roster;
        }

        $rows  = [];
        $names = [];

        $users = get_users([
            'capability__in' => array_merge(Access::allCaps(), ['manage_options']),
            'orderby'        => 'display_name',
            'order'          => 'ASC',
        ]);

        foreach ($users as $user) {
            $id = (int) $user->ID;

            if (!Access::isFieldUser($id)) {
                continue;
            }

            $names[$id] = UserSettings::displayName($id);

            foreach ([(string) $user->user_email, UserSettings::emailOverride($id)] as $address) {
                self::add($rows, \WP_User::class, $id, $names[$id], $address);
            }
        }

        foreach (Mailboxes::all() as $mailbox) {
            $holder = $mailbox->holderId();

            if ($holder > 0 && isset($names[$holder])) {
                self::add($rows, \WP_User::class, $holder, $names[$holder], (string) $mailbox->address);

                continue;
            }

            $name = Settings::companyName();

            self::add($rows, Mailbox::class, (int) $mailbox->id, $name !== '' ? $name : (string) $mailbox->address, (string) $mailbox->address);
        }

        return self::$roster = array_values($rows);
    }

    /**
     * Adds an address to the roster, once: an address two rows would
     * claim is the first's, a teammate's before a mailbox's.
     *
     * @param array<string, array<string, mixed>> $rows by address
     */
    private static function add(array &$rows, string $model, int $id, string $name, string $address): void
    {
        $address = strtolower(trim($address));

        if ($address === '' || !str_contains($address, '@') || isset($rows[$address])) {
            return;
        }

        $rows[$address] = [
            'model'   => $model,
            'id'      => $id,
            'name'    => $name,
            'kind'    => Parties::KIND_TEAM,
            'address' => $address,
        ];
    }

    /** @return array{model: class-string, id: int, name: string, kind: string} a roster row as byAddress() answers it */
    private static function party(array $row): array
    {
        unset($row['address']);

        return $row;
    }
}
