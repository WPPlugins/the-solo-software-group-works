<?php
// src/Database/Tables/TestimonialTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Client-submitted testimonials with star rating and
 * admin approval workflow. Photos use the polymorphic
 * File system (attachable_type = Testimonial).
 */
final class TestimonialTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'testimonials'; }

    protected function schema(): string
    {
        return "
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            public_token        VARCHAR(64) NOT NULL,
            client_id           BIGINT UNSIGNED NOT NULL,

            source_type         VARCHAR(100) NULL,
            source_id           BIGINT UNSIGNED NULL,

            rating              TINYINT UNSIGNED NULL,
            title               VARCHAR(160) NULL,
            body                TEXT NULL,
            display_name        VARCHAR(120) NULL,

            status              ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            reject_reason       VARCHAR(500) NULL,

            requested_at        DATETIME NULL,
            requested_by        BIGINT UNSIGNED NULL,
            submitted_at        DATETIME NULL,
            consented_at        DATETIME NULL,
            approved_at         DATETIME NULL,
            approved_by         BIGINT UNSIGNED NULL,
            rejected_at         DATETIME NULL,
            rejected_by         BIGINT UNSIGNED NULL,

            promo_code_id       BIGINT UNSIGNED NULL,

            created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at          DATETIME NULL,
            draft               TINYINT(1) NOT NULL DEFAULT 1,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_token  (public_token),
            INDEX idx_client        (client_id),
            INDEX idx_source        (source_type, source_id),
            INDEX idx_status        (status),
            INDEX idx_created       (created_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_testimonial_client',
            'client_id', ClientTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_testimonial_promo',
            'promo_code_id', PromoCodeTable::tableName(), 'id', 'SET NULL');
    }
}
