<?php
// src/ImportExport/Writers/IcsExportWriter.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Writers;

defined('ABSPATH') || exit;

use TSSG\Works\Service\IcsEvent;
use TSSG\Works\Service\IcsService;

/**
 * iCalendar writer, one VCALENDAR of many events to php://output.
 *
 * The lines come from IcsService, which owns the formatting: value
 * escaping, CRLF endings and 75-octet folding that never splits a
 * UTF-8 sequence. This class only streams them, the header on
 * begin(), a VEVENT per event(), the footer on finish(), so a long
 * schedule never sits in memory as one string. No METHOD: a file is
 * a copy of a schedule, not an invitation. Events are written to the
 * output stream, not printed: this is a file download, and HTML
 * escaping would corrupt it.
 */
final class IcsExportWriter
{
    /** @var resource|null */
    private $out = null;

    /** $calendarName is what an app that imports the file calls the calendar. */
    public function begin(string $filename, string $calendarName = ''): void
    {
        header('Content-Type: text/calendar; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');

        $this->write(IcsService::serialize(IcsService::headerLines(null, $calendarName)));
    }

    public function event(IcsEvent $event): void
    {
        $this->write(IcsService::serialize(IcsService::eventLines($event)));
    }

    /** Close the calendar begin() opened, then the stream. */
    public function finish(): void
    {
        if ($this->out !== null) {
            $this->write(IcsService::serialize(IcsService::footerLines()));

            fclose($this->out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the output stream, not a file
            $this->out = null;
        }
    }

    private function write(string $bytes): void
    {
        if ($this->out === null) {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            $this->out = $out;
        }

        fwrite($this->out, $bytes); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- php://output is the response body, not a file
    }
}
