<?php
// src/Database/Tables/ClientTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * sms_consent_tier is ordered: none, express, written. A send
 * compares ranks rather than reading two flags, and written
 * satisfies an express requirement.
 *
 * sms_consent_tier_requested names the tier a live token was
 * minted for. One token column serves both asks, so without it a
 * record holding an unconfirmed link has one token and two
 * possible meanings.
 *
 * sms_optin_at and sms_optin_ip keep their older names beside it.
 * They describe the current state and their meaning is unchanged,
 * so the asymmetry is deliberate rather than an oversight.
 */
final class ClientTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'clients'; }

    protected function schema(): string
    {
        return "
            id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title                  VARCHAR(255) NULL,
            type                   ENUM('residential','commercial') NOT NULL DEFAULT 'residential',
            user_id                BIGINT UNSIGNED NULL,

            email                  VARCHAR(255) NULL,
            email_verified_at      DATETIME NULL,
            email_verify_token     VARCHAR(100) NULL,
            email_verify_expires   DATETIME NULL,

            phone                  VARCHAR(50) NULL,
            phone_verified_at      DATETIME NULL,
            phone_verify_token     VARCHAR(100) NULL,
            phone_verify_expires   DATETIME NULL,
            phone_clean            VARCHAR(20) NULL,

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

            currency               CHAR(3) NULL,
            tax_exempt             TINYINT(1) NOT NULL DEFAULT 0,
            tax_exempt_note        TEXT NULL,
            tax_rate_ref           VARCHAR(64) NULL,

            notes                  TEXT NULL,
            status                 ENUM('lead','active','inactive','archived') DEFAULT 'active',

            first_name             VARCHAR(100) NULL,
            last_name              VARCHAR(100) NULL,

            company_name           VARCHAR(255) NULL,
            dba                    VARCHAR(255) NULL,
            ein_tin                VARCHAR(50) NULL,
            fax                    VARCHAR(50) NULL,
            company_type           ENUM('llc','corporation','partnership','sole','government','other') NULL,

            created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at             DATETIME NULL,
            draft                  TINYINT(1) NOT NULL DEFAULT 0,

            PRIMARY KEY (id),
            INDEX idx_type            (type),
            INDEX idx_user            (user_id),
            INDEX idx_email           (email),
            INDEX idx_status          (status),
            INDEX idx_name            (last_name, first_name),
            INDEX idx_created         (created_at),
            INDEX idx_phone_clean     (phone_clean),
            INDEX idx_phone_token     (phone_verify_token),
            INDEX idx_sms_consent_tier (sms_consent_tier),
            INDEX idx_sms_optin_token (sms_optin_token),
            INDEX idx_marketing_optin (marketing_optin),
            UNIQUE INDEX idx_public_token (public_token),
            INDEX idx_draft           (draft)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_client_user',
            'user_id', $wpdb->users, 'ID', 'SET NULL');
    }
}
