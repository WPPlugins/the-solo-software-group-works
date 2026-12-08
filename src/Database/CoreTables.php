<?php
// src/Database/CoreTables.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables as T;

/**
 * The platform's nineteen tables, in creation order. Foreign keys
 * set the order: a key between two tables is added by the one
 * created second, since it cannot point at a table that does not
 * exist yet. Settings first; messages before the log that keys to
 * them; the AI tables; the OAuth tables behind AI app connections
 * (clients before the grants and codes that key to them, tokens
 * after the grants); the calendar entries and their sequence
 * floors, which hold no keys at all; the record of a move, which
 * names a record of any app by class and id and so keys to none of
 * their tables; and last the business's mailboxes, which the log
 * names by id with no key. No platform table keys to an app table,
 * so Tables::all() may append each app's tables() after these.
 */
final class CoreTables
{
    public const TABLES = [
        T\SettingsTable::class,
        T\MessageTable::class,
        T\MessageLogTable::class,
        T\MessageQueueTable::class,
        T\InboundSmsLogTable::class,
        T\ConsentLedgerTable::class,
        T\ActivityLogTable::class,
        T\FilesTable::class,
        T\AIConversationTable::class,
        T\AIPendingActionTable::class,
        T\AIUsageLogTable::class,
        T\AIOAuthClientTable::class,
        T\AIOAuthGrantTable::class,
        T\AIOAuthCodeTable::class,
        T\AIOAuthTokenTable::class,
        T\CalendarEntryTable::class,
        T\CalendarSequenceTable::class,
        T\ImportLinkTable::class,
        T\MailboxTable::class,
    ];
}
