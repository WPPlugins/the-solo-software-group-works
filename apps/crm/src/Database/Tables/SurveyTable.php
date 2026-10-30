<?php
// src/Database/Tables/SurveyTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Survey templates. Questions, responses, and answers live
 * in their own tables. Per-survey promo policy (mode, template,
 * expiry, invitation copy) stored directly on the row.
 */
final class SurveyTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'surveys'; }

    protected function schema(): string
    {
        return "
            id                          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title                       VARCHAR(255) NULL,
            slug                        VARCHAR(100) NULL,
            intro_text                  TEXT NULL,
            outro_text                  TEXT NULL,

            is_default                  TINYINT(1) NOT NULL DEFAULT 0,

            allow_testimonial_cta       TINYINT(1) NOT NULL DEFAULT 1,
            testimonial_cta_threshold   TINYINT UNSIGNED NULL DEFAULT 70,

            promo_mode                  ENUM('none','existing','single_use') NOT NULL DEFAULT 'single_use',
            promo_template_id           BIGINT UNSIGNED NULL,
            promo_expires_days          INT NULL DEFAULT NULL,
            promo_invitation_message    TEXT NULL,

            single_use_discount_type    ENUM('percent','flat') NULL,
            single_use_discount_amount  DECIMAL(10,2) NULL,

            is_system                   TINYINT(1) NOT NULL DEFAULT 0,
            created_by                  BIGINT UNSIGNED NULL,

            created_at                  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at                  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at                  DATETIME NULL,
            draft                       TINYINT(1) NOT NULL DEFAULT 1,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_slug   (slug),
            INDEX idx_default       (is_default),
            INDEX idx_created       (created_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_survey_promo_template',
            'promo_template_id', PromoCodeTable::tableName(), 'id', 'SET NULL');
    }
}
