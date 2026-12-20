<?php
// src/Database/CoreTables.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables as T;

/**
 * The platform's twenty-six tables, in creation order. Foreign
 * keys set the order: a key between two tables is added by the one
 * created second, since it cannot point at a table that does not
 * exist yet. Settings first; messages before the log that keys to
 * them; the AI tables; the OAuth tables behind AI app connections
 * (clients before the grants and codes that key to them, tokens
 * after the grants); the calendar entries and their sequence
 * floors, which hold no keys at all; the record of a move, which
 * names a record of any app by class and id and so keys to none of
 * their tables; the business's mailboxes, which the log names by id
 * with no key; and last what Works reads from a mailbox, each table
 * keyed to the ones before it: its folders, its conversations and
 * their emails. What Works knows of an address keys to nothing, and
 * the address book keys to no table of Works. The records a
 * conversation is filed on key to the conversations and name each
 * record by class and id, as the move does. No platform table
 * keys to an app table, so Tables::all() may append each app's
 * tables() after these.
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
        T\MailboxMemberTable::class,
        T\MailboxFolderTable::class,
        T\MailThreadTable::class,
        T\MailItemTable::class,
        T\MailAddressTable::class,
        T\CorrespondentTable::class,
        T\MailLinkTable::class,
    ];
}
