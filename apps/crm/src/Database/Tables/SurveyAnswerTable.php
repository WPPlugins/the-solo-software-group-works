<?php
// src/Database/Tables/SurveyAnswerTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * Write-once survey answers. One row per question per response.
 * No updated_at or deleted_at -- answers are immutable.
 */
final class SurveyAnswerTable extends AbstractTable
{
    protected static function tableSuffix(): string { return 'survey_answers'; }

    protected function schema(): string
    {
        return "
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            response_id         BIGINT UNSIGNED NOT NULL,
            question_id         BIGINT UNSIGNED NOT NULL,
            answer_value        TEXT NULL,
            answer_score        TINYINT UNSIGNED NULL,
            created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_response  (response_id),
            INDEX idx_question  (question_id)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_survey_answer_response',
            'response_id', SurveyResponseTable::tableName(), 'id', 'CASCADE');

        static::addFk($wpdb, $table, 'fk_survey_answer_question',
            'question_id', SurveyQuestionTable::tableName(), 'id', 'CASCADE');
    }
}
