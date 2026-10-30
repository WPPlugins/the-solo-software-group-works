<?php
// src/Database/Tables/SurveyResponseTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Survey responses. One row per client per dispatch. Acts as
 * dispatch record (sent_at set) and answers container after
 * submission (completed_at set, avg_score computed).
 */
final class SurveyResponseTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'survey_responses'; }

    protected function schema(): string
    {
        return "
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            public_token        VARCHAR(64) NOT NULL,
            survey_id           BIGINT UNSIGNED NOT NULL,
            client_id           BIGINT UNSIGNED NOT NULL,

            source_type         VARCHAR(100) NULL,
            source_id           BIGINT UNSIGNED NULL,

            sent_at             DATETIME NULL,
            sent_by             BIGINT UNSIGNED NULL,
            completed_at        DATETIME NULL,
            avg_score           DECIMAL(5,2) NULL,

            promo_code_id       BIGINT UNSIGNED NULL,
            testimonial_id      BIGINT UNSIGNED NULL,

            created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at          DATETIME NULL,
            draft               TINYINT(1) NOT NULL DEFAULT 1,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_token  (public_token),
            INDEX idx_survey        (survey_id),
            INDEX idx_client        (client_id),
            INDEX idx_source        (source_type, source_id),
            INDEX idx_completed     (completed_at),
            INDEX idx_created       (created_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_survey_response_survey',
            'survey_id', SurveyTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_survey_response_client',
            'client_id', ClientTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_survey_response_promo',
            'promo_code_id', PromoCodeTable::tableName(), 'id', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_survey_response_testimonial',
            'testimonial_id', TestimonialTable::tableName(), 'id', 'SET NULL');
    }
}
