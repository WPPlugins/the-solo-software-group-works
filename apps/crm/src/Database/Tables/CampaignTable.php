<?php
// src/Database/Tables/CampaignTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Marketing campaigns. Scheduling lives on the message queue;
 * stock campaigns use slug + is_system for reset-to-default.
 */
final class CampaignTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'campaigns'; }

    protected function schema(): string
    {
        return "
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title               VARCHAR(255) NULL,
            reference_number    VARCHAR(20) NULL,
            slug                VARCHAR(100) NULL,
            is_system           TINYINT(1) NOT NULL DEFAULT 0,
            channel             ENUM('email','mms','both') NOT NULL DEFAULT 'email',
            status              ENUM('draft','unsent','sending','sent','failed') NOT NULL DEFAULT 'draft',

            email_subject       VARCHAR(255) NULL,
            body_html           LONGTEXT NULL,
            body_text           TEXT NULL,

            audience_client_ids JSON NULL,
            recipient_count     INT UNSIGNED NOT NULL DEFAULT 0,

            promo_code_id       BIGINT UNSIGNED NULL,

            sent_at             DATETIME NULL,
            sent_count          INT UNSIGNED NOT NULL DEFAULT 0,
            failed_count        INT UNSIGNED NOT NULL DEFAULT 0,

            prepared_by         BIGINT UNSIGNED NULL,
            personal_note       TEXT NULL,

            created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at          DATETIME NULL,
            draft               TINYINT(1) NOT NULL DEFAULT 1,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_slug       (slug),
            INDEX idx_status            (status),
            INDEX idx_promo             (promo_code_id),
            INDEX idx_created           (created_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_campaign_promo_code',
            'promo_code_id', PromoCodeTable::tableName(), 'id', 'SET NULL');
    }
}
