<?php
// src/Database/Tables/SurveyQuestionTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Survey questions. Soft-deleting preserves SurveyAnswer rows;
 * response view shows removed questions with a prefix label.
 */
final class SurveyQuestionTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'survey_questions'; }

    protected function schema(): string
    {
        return "
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            survey_id           BIGINT UNSIGNED NOT NULL,
            sort_order          INT UNSIGNED NOT NULL DEFAULT 0,

            question_text       TEXT NOT NULL,
            question_type       ENUM('scale_5','scale_10','agree_disagree','true_false','multiple_choice','free_text') NOT NULL DEFAULT 'scale_5',
            options_json        JSON NULL,
            required            TINYINT(1) NOT NULL DEFAULT 1,
            score_direction     ENUM('positive','negative','neutral') NOT NULL DEFAULT 'positive',

            created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at          DATETIME NULL,

            PRIMARY KEY (id),
            INDEX idx_survey    (survey_id, sort_order),
            INDEX idx_deleted   (deleted_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_survey_question_survey',
            'survey_id', SurveyTable::tableName(), 'id', 'CASCADE');
    }
}
