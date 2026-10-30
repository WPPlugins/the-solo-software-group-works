<?php
// src/Database/Tables/MessageTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Message templates. UNIQUE on (slug, type) so both email
 * and MMS variants can share the same slug.
 *
 * is_promotional is the admin's declaration that this notifier
 * carries promotional content. It routes the message through the
 * written SMS tier at send time regardless of slug, which is the
 * supported way to put an offer in a receipt rather than doing it
 * quietly and hoping.
 *
 * The promo_ack trio records that someone was told what adding
 * promotional content means before they edited a system MMS
 * body. Stamped rather than stored as a preference, so it is
 * evidence: who acknowledged, when, and against which wording.
 */
final class MessageTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'messages'; }

    protected function schema(): string
    {
        return "
            id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title          VARCHAR(255) NOT NULL,
            slug           VARCHAR(100) NULL,
            type           ENUM('email','mms') NOT NULL DEFAULT 'email',
            is_system      TINYINT(1) NOT NULL DEFAULT 0,
            active         TINYINT(1) NOT NULL DEFAULT 1,
            trigger_active TINYINT(1) NULL DEFAULT NULL,

            subject        VARCHAR(255) NULL,
            body_html      LONGTEXT NULL,
            include_footer TINYINT(1) NOT NULL DEFAULT 1,

            body_text      TEXT NULL,

            is_promotional TINYINT(1) NOT NULL DEFAULT 0,
            promo_ack_at   DATETIME NULL,
            promo_ack_by   BIGINT UNSIGNED NULL,
            promo_ack_version SMALLINT UNSIGNED NULL,

            recipient_type ENUM('client','admin','both') NOT NULL DEFAULT 'client',
            category       VARCHAR(50) NULL,
            description    TEXT NULL,

            created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at     DATETIME NULL,
            draft          TINYINT(1) NOT NULL DEFAULT 0,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_slug_type (slug, type),
            INDEX idx_type            (type),
            INDEX idx_category        (category),
            INDEX idx_created         (created_at),
            INDEX idx_draft           (draft)";
    }
}
