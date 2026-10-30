<?php
// src/Database/Tables/CalendarSequenceTable.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database\Tables;

defined('ABSPATH') || exit;

/**
 * Calendar sequence floors, the thirteenth shared table: for each
 * calendar uid whose rows were dropped while their subject lived on
 * (a meeting, task or project in the trash, a task whose due date was
 * cleared, a project whose dates were both cleared, a meeting rejected
 * or cancelled), the highest SEQUENCE the uid had carried.
 * A uid that is declared again continues from there, since a calendar
 * app treats an event whose SEQUENCE went down as out of date or as a
 * second event (CALENDAR.md Part 3).
 *
 * subject_model and subject_id name the subject whose rows were
 * dropped last, so a subject removed for good takes its floors with
 * it, and the daily orphan sweep clears the floors whose subject is
 * gone. Only CalendarEntryRepository writes it. No FKs, as with the
 * entries.
 */
final class CalendarSequenceTable extends AbstractTable
{
    protected const MODULE = 'works';

    protected static function tableSuffix(): string { return 'calendar_sequences'; }

    protected function schema(): string
    {
        return "
            uid             VARCHAR(191) NOT NULL,
            sequence        INT UNSIGNED NOT NULL DEFAULT 0,
            subject_model   VARCHAR(120) NOT NULL,
            subject_id      BIGINT UNSIGNED NOT NULL,

            PRIMARY KEY (uid),
            INDEX idx_subject (subject_model, subject_id)";
    }
}
