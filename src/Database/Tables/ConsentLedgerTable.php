<?php
// src/Database/Tables/ConsentLedgerTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Append-only record of every consent event.
 *
 * Deliberately holds no foreign keys. A consent record is the
 * merchant's defence against a TCPA claim, those run four years,
 * and the client row is hard-deleted 30 days after a soft delete.
 * A cascade would destroy the evidence at the moment it is most
 * needed, so identity is denormalized onto the row instead: the
 * name, email, and phone as they stood when consent moved. A join
 * to a row that no longer exists proves nothing.
 *
 * disclosure_text stores the full text shown rather than a
 * pointer to the setting. Both consent texts are admin-editable,
 * so today's value says nothing about what was on screen last
 * year.
 *
 * consent_type carries the scope rather than pairing a type with
 * a separate tier column. The row is read by a human answering a
 * complaint, and "what did they agree to" is one question with
 * one answer: sms is the transactional grant, sms_marketing the
 * promotional one, marketing the email list.
 *
 * Both ENUMs stay on one line. dbDelta parses this string line by
 * line and a wrapped definition breaks it on re-activation.
 *
 * No deleted_at, no draft, no updated_at. Nothing here is ever
 * edited or trashed, and the missing columns are what keep the
 * cleanup tasks away: findSoftDeletedIdsBefore and
 * findDraftIdsBefore both no-op through schemaHasColumn, so model
 * discovery cannot reach these rows.
 */
final class ConsentLedgerTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'consent_ledger'; }

    protected function schema(): string
    {
        return "
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            consent_type        ENUM('sms','sms_marketing','marketing') NOT NULL DEFAULT 'sms',
            event               ENUM('granted','revoked') NOT NULL DEFAULT 'granted',
            method              ENUM('token_link','inbound_sms','optin_link','unsubscribe_link','number_changed','staff_profile','admin_attested','client_page') NOT NULL DEFAULT 'token_link',
            subject_type        ENUM('client','contact','user') NOT NULL DEFAULT 'client',
            subject_id          BIGINT UNSIGNED NULL,
            client_id           BIGINT UNSIGNED NULL,
            subject_name        VARCHAR(200) NULL,
            subject_email       VARCHAR(255) NULL,
            subject_phone       VARCHAR(50) NULL,
            subject_phone_clean VARCHAR(20) NULL,
            ip                  VARCHAR(45) NULL,
            user_agent          VARCHAR(255) NULL,
            disclosure_text     TEXT NULL,
            reference           VARCHAR(100) NULL,
            actor_user_id       BIGINT UNSIGNED NULL,
            occurred_at         DATETIME NOT NULL,
            created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_consent_type  (consent_type),
            INDEX idx_event         (event),
            INDEX idx_subject       (subject_type, subject_id),
            INDEX idx_client_id     (client_id),
            INDEX idx_phone_clean   (subject_phone_clean),
            INDEX idx_occurred_at   (occurred_at)";
    }
}
