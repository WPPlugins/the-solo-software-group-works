<?php
// src/Contracts/Recipient.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

/**
 * Resolves a party to the name, email, phone and consent state a
 * message to them would use, through core's RecipientResolver, so
 * another app shows a client's contact details the way every
 * notifier reads them. Display only: a Books notifier is internal,
 * never sent to a client (ARCHITECTURE.md, The public boundary),
 * and a reminder to the owner rides the queue through core's own
 * recipient classes, which need no contract.
 */
interface Recipient
{
    /**
     * @return ?array{name: string, email: ?string, phone: ?string, consent: array<string, bool>} null when the party is unknown
     */
    public function resolve(int $partyId): ?array;
}
