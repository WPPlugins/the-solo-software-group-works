<?php
// src/Mail/Promotional.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Model\MailItem;
use TSSG\Works\Service\MarketingScope;
use TSSG\Works\Settings\Settings;

/**
 * An email one person writes in Mail that sells (MAIL.md, Part 18,
 * Marketing law, and decisions 118 and 119). The writer says so with
 * This is promotional, and the email leaves with the footer: the
 * postal address and the unsubscribe link of the one client it goes
 * to, with the one-press unsubscribe headers (EmailService::
 * promotional()).
 *
 * An email is one message for everyone on it, and an unsubscribe link
 * is one person's, so a promotional email goes to one client at a
 * time, or, sent separately, as a copy of their own to each client in
 * To (Mail\Copies), when each person is asked alone. A client who
 * opted out of marketing email is never sent one: Send refuses until
 * they are taken off or the switch is off, and an email given a time
 * is asked again as it leaves (Outbox), each copy for its own person.
 * Whoever is on an email and opted out is said under To whatever the
 * switch says, so the writer knows not to sell to them. A client the
 * writer may not open is not said, and the email reads to them as if
 * no client were on it (SECURITY.md, SEC-153). An email sent as the
 * business asks nothing here, since its send holds it: marked This is
 * promotional, its confirm leaves the opted-out out and the queue
 * asks again at drain (BulkMailSend::rules(), Sends::
 * stillConsented()); unmarked, it reaches them as any email that
 * sells nothing does (MAIL.md, decision 189).
 *
 * Whose consent an address answers to is the client's own answer
 * (marketingRecipientAt(), the CRM's), since marketing follows the
 * inbox it lands in: a contact's address answers with the contact's
 * consent and link. Mail names no client class.
 */
final class Promotional
{
    /**
     * A line under To for each client on the email who opted out of
     * marketing email.
     *
     * @return list<string>
     */
    public static function optedOutLines(MailItem $draft): array
    {
        $lines = [];

        foreach (self::clientsOn($draft) as $clients) {
            foreach ($clients as $client) {
                if (!$client['consented']) {
                    $lines[] = $client['name'] . ' opted out of marketing email.';
                }
            }
        }

        return array_values(array_unique($lines));
    }

    /** Whether the switch is offered: once a client is on the email, and while it is on. */
    public static function offered(MailItem $draft): bool
    {
        return $draft->isPromotional() || self::clientsOn($draft) !== [];
    }

    /**
     * Why a promotional email may not leave as it stands, as the
     * sentence its writer reads, or null where it may, or where it is
     * no promotional email. An email that names nobody is Send's own
     * to refuse.
     */
    public static function refusal(MailItem $item): ?string
    {
        if (!$item->isPromotional() || $item->asBusiness()) {
            return null;
        }

        $people = $item->everyone();
        $apart  = Copies::apart($item);

        if (count($people) > 1 && !$apart) {
            return 'A promotional email goes to one client at a time, with their own unsubscribe link. Take the others off'
                . (Copies::allowed((int) ($item->sender_user_id ?? 0)) && $item->isNewEmail() ? ', or turn on Send separately, which sends each their own copy.' : '.');
        }

        if ($people === []) {
            return null;
        }

        $clients = self::clientsOn($item);

        foreach ($people as $person) {
            $address = strtolower(trim((string) ($person['address'] ?? '')));
            $found   = $clients[$address] ?? [];

            if ($found === []) {
                $name = trim((string) ($person['name'] ?? ''));

                return ($name !== '' ? $name : $address) . ' is not a client. A promotional email goes to a client, whose unsubscribe link keeps their choice on their record. ' . ($apart ? 'Take them off, or turn' : 'Turn') . ' off This is promotional if the email does not sell.';
            }

            foreach ($found as $client) {
                if (!$client['consented']) {
                    return $client['name'] . ' opted out of marketing email. Take them off, or turn off This is promotional if the email does not sell.';
                }
            }
        }

        if (Settings::companyAddress() === '') {
            return 'A promotional email carries the business\'s postal address, and Settings has none yet. A Works Admin adds it on Settings, Company.';
        }

        return null;
    }

    /**
     * The record a promotional email lands with, whose unsubscribe link
     * it carries: the first client's at its one address. Null for an
     * email that may not leave as promotional (refusal()).
     */
    public static function lands(MailItem $item): ?object
    {
        $people = $item->everyone();

        if (count($people) !== 1) {
            return null;
        }

        $address = strtolower(trim((string) ($people[0]['address'] ?? '')));

        return (self::clientsOn($item)[$address] ?? [])[0]['record'] ?? null;
    }

    /**
     * The clients at each address on the email, each with the record
     * its consent is kept on and whether that record consented. An
     * address no client keeps is left out, and so is a client the
     * email's writer may not open, since whose an address is and what
     * the client chose are read only by whoever may open the client
     * (SECURITY.md, SEC-153).
     *
     * @return array<string, list<array{name: string, record: object, consented: bool}>> by address, lower case
     */
    private static function clientsOn(MailItem $draft): array
    {
        $writer    = (int) ($draft->sender_user_id ?? 0);
        $addresses = array_values(array_unique(array_filter(array_map(
            static fn (array $person): string => strtolower(trim((string) ($person['address'] ?? ''))),
            $draft->everyone()
        ))));

        $found = [];

        foreach (Parties::byAddress($addresses) as $address => $parties) {
            foreach ($parties as $party) {
                if ($party['kind'] !== Parties::KIND_CLIENT) {
                    continue;
                }

                $client = Filing::recordOf($party['model'], (int) $party['id']);

                if ($client === null || !Correspondence::mayOpen($client, $writer)) {
                    continue;
                }

                $record = method_exists($client, 'marketingRecipientAt') ? $client->marketingRecipientAt((string) $address) : null;

                if (is_object($record)) {
                    $found[(string) $address][] = [
                        'name'      => $party['name'] !== '' ? $party['name'] : (string) $address,
                        'record'    => $record,
                        'consented' => MarketingScope::ownConsent($record),
                    ];
                }
            }
        }

        return $found;
    }
}
