<?php
// src/Database/Tables/MileageTripTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Database\Tables;

defined('ABSPATH') || exit;

use TSSG\Works\Database\Tables\AbstractTable;

/**
 * One drive at the year's standard rate (modules/expenses.md 3, ERD.md
 * table 21). rate_cents and amount are frozen when the trip promotes
 * and recomputed only when its date or miles change, so a later rate
 * edit never moves a posted trip. The trip edit page creates the row
 * before the miles are typed, so a trip is a draft until it has
 * miles, hidden rather than listed, and carries a TRIP- reference
 * once promoted. client_ref, job_ref and billed_line_ref hold CRM ids
 * with no key; driver_user_id is the person who drove, whose own rows
 * a Servicer may act on.
 */
final class MileageTripTable extends AbstractTable
{
    protected const MODULE = 'af';

    protected static function tableSuffix(): string { return 'mileage_trips'; }

    protected function schema(): string
    {
        return "
            id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            reference         VARCHAR(20) NULL,
            trip_date         DATE NOT NULL,
            miles             DECIMAL(8,1) NOT NULL,
            rate_cents        DECIMAL(6,2) NOT NULL,
            amount            DECIMAL(14,2) NOT NULL,
            purpose           VARCHAR(255) NULL,
            from_place        VARCHAR(255) NULL,
            to_place          VARCHAR(255) NULL,
            round_trip        TINYINT(1) NOT NULL DEFAULT 0,
            vehicle           VARCHAR(100) NULL,
            client_ref        BIGINT UNSIGNED NULL,
            job_ref           BIGINT UNSIGNED NULL,
            billable          TINYINT(1) NOT NULL DEFAULT 0,
            billed_line_ref   BIGINT UNSIGNED NULL,
            billed_at         DATETIME NULL,
            driver_user_id    BIGINT UNSIGNED NULL,
            created_by        BIGINT UNSIGNED NULL,
            draft             TINYINT(1) NOT NULL DEFAULT 1,

            created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at        DATETIME NULL,

            PRIMARY KEY (id),
            UNIQUE INDEX idx_reference (reference),
            INDEX idx_date             (trip_date),
            INDEX idx_job              (job_ref),
            INDEX idx_driver           (driver_user_id),
            INDEX idx_billable         (billable, billed_line_ref),
            INDEX idx_draft            (draft),
            INDEX idx_deleted          (deleted_at)";
    }

    protected function foreignKeys(\wpdb $wpdb, string $table): void
    {
        static::addFk($wpdb, $table, 'fk_af_mileage_trip_driver',
            'driver_user_id', $wpdb->users, 'ID', 'SET NULL');

        static::addFk($wpdb, $table, 'fk_af_mileage_trip_created_by',
            'created_by', $wpdb->users, 'ID', 'SET NULL');
    }
}
