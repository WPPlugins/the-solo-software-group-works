<?php
// src/Database/Tables/ContactTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Business contacts for commercial clients.
 *
 * A contact carries its own consent tier because it, not the
 * company row, is often the number a commercial client's texts
 * actually go to. See CommercialClient::smsRecipient().
 *
 * phone_clean mirrors the clients table: digits only, filled by
 * the model on save. Inbound keyword matching and the consent
 * counts both compare digits, so a contact without it is
 * unreachable by a STOP sent from its own handset.
 */
final class ContactTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'contacts'; }

    protected function schema(): string
    {
        return "
            id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            client_id              BIGINT UNSIGNED NOT NULL,

            first_name             VARCHAR(100) NULL,
            last_name              VARCHAR(100) NULL,
            title                  VARCHAR(100) NULL,
            email                  VARCHAR(255) NULL,
            phone                  VARCHAR(50) NULL,
            phone_clean            VARCHAR(20) NULL,
            fax                    VARCHAR(50) NULL,

            is_primary             TINYINT(1) NOT NULL DEFAULT 0,
            sort_order             SMALLINT NOT NULL DEFAULT 0,

            email_verified_at      DATETIME NULL,
            email_verify_token     VARCHAR(100) NULL,
            email_verify_expires   DATETIME NULL,

            sms_consent_tier       ENUM('none','express','written') NOT NULL DEFAULT 'none',
            sms_consent_tier_requested ENUM('express','written') NULL,
            sms_optin_at           DATETIME NULL,
            sms_optin_ip           VARCHAR(45) NULL,
            sms_optin_token        VARCHAR(100) NULL,
            sms_optin_expires      DATETIME NULL,
            sms_optin_requested_at DATETIME NULL,
            sms_optin_sent_via     VARCHAR(10) NULL,

            marketing_optin        TINYINT(1) NOT NULL DEFAULT 1,
            marketing_optin_at     DATETIME NULL,
            marketing_optin_ip     VARCHAR(45) NULL,
            marketing_optin_requested_at DATETIME NULL,

            public_token           VARCHAR(100) NULL,

            created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at             DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_client_id          (client_id),
            INDEX idx_primary            (client_id, is_primary),
            INDEX idx_email              (email),
            INDEX idx_email_verify_token (email_verify_token),
            INDEX idx_sms_optin_token    (sms_optin_token),
            INDEX idx_sms_consent_tier   (sms_consent_tier),
            INDEX idx_phone_clean        (phone_clean),
            INDEX idx_marketing_optin    (marketing_optin),
            UNIQUE INDEX idx_public_token (public_token),
            INDEX idx_sort               (client_id, sort_order)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_contact_client',
            'client_id', ClientTable::tableName(), 'id', 'CASCADE');
    }
}
