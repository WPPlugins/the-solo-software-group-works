<?php
// src/Database/Tables/InboundSmsLogTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Inbound SMS log. Every Twilio webhook hit for an inbound
 * message gets a row, including STOP/START/HELP keywords.
 */
final class InboundSmsLogTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'inbound_sms_log'; }

    protected function schema(): string
    {
        return "
            id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            twilio_message_sid   VARCHAR(64) NULL,
            from_phone           VARCHAR(50) NOT NULL,
            from_phone_clean     VARCHAR(20) NULL,
            to_phone             VARCHAR(50) NULL,
            body                 TEXT NULL,
            keyword              ENUM('stop','start','help','other') NOT NULL DEFAULT 'other',
            action_taken         ENUM('opted_out','opted_in','help_logged','inbound_logged','unmatched','signature_failed') NOT NULL DEFAULT 'inbound_logged',
            matched_client_ids   TEXT NULL,
            received_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            PRIMARY KEY (id),
            INDEX idx_from_phone_clean (from_phone_clean),
            INDEX idx_keyword          (keyword),
            INDEX idx_action_taken     (action_taken),
            INDEX idx_message_sid      (twilio_message_sid),
            INDEX idx_received_at      (received_at)";
    }
}
