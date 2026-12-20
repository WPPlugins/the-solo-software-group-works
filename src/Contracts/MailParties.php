<?php
// src/Contracts/MailParties.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

/**
 * Says who an email address belongs to (MAIL.md, Part 11, Who an
 * address is). Mail is core's and the people a business knows are
 * kept by its apps, so core asks through this: the CRM answers for
 * clients, their contacts and client drafts, core itself for the
 * team, and each names its answer in mailParties(). Core never names
 * an app's class. What comes back names the record by its model and
 * id, which core can open as it opens any record.
 *
 * A source answers what it holds and nothing about who is asking.
 * Mail\Parties puts the answers together, says which wins where one
 * address answers to several, and holds back what a person's role
 * may not see.
 */
interface MailParties
{
    /**
     * Whose these addresses are. An address the source knows nobody
     * at is left out.
     *
     * @param list<string> $addresses lowercased
     * @return array<string, list<array{model: class-string, id: int, name: string, kind: string}>> by address
     */
    public function byAddress(array $addresses): array;

    /**
     * The closest matches on a name or an address, for the To field
     * of an email.
     *
     * @return list<array{model: class-string, id: int, name: string, kind: string, address: string}>
     */
    public function search(string $term, int $limit): array;
}
