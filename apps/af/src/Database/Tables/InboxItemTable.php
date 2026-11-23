<?php
// src/Database/Tables/InboxItemTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * A receipt that arrived by the receipt inbox, the camera or the field
 * tier and waits to become an expense (modules/expenses.md 5, ERD.md
 * table 19). The attachments are core files rows attached to the item;
 * the assistant's reading is stored as JSON for the person to accept.
 * message_id is unique, so a redelivery stores nothing. The table
 * ships in every edition as the data layer does; the worklist that
 * reads it is paid.
 */
final class InboxItemTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'inbox_items'; }

    protected function schema(): string
    {
        return "
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source          ENUM('email','camera','field','upload') NOT NULL,
            message_id      VARCHAR(255) NULL,
            from_address    VARCHAR(255) NULL,
            subject         VARCHAR(255) NULL,
            received_at     DATETIME NOT NULL,
            text_excerpt    TEXT NULL,
            submitted_by    BIGINT UNSIGNED NULL,
            status          ENUM('new','drafted','done','ignored') NOT NULL DEFAULT 'new',
            reading         JSON NULL,
            expense_id      BIGINT UNSIGNED NULL,

            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at      DATETIME NULL,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_message (message_id),
            INDEX idx_status         (status),
            INDEX idx_received       (received_at),
            INDEX idx_submitted_by   (submitted_by)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_inbox_item_submitted_by',
            'submitted_by', $wpdb->users, 'ID', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_inbox_item_expense',
            'expense_id', ExpenseTable::tableName(), 'id', 'SET NULL');
    }
}
