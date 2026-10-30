<?php
// src/ImportExport/Writers/VcfExportWriter.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Writers;

defined('ABSPATH') || exit;

/**
 * vCard 3.0 writer, multi-card concatenation to php://output.
 *
 * Phones import these natively: the single-client Download vCard
 * button hands Android's Contacts app a card in one tap. Value
 * escaping per RFC 2426, CRLF line endings, 75-octet folding
 * that never splits a UTF-8 sequence. Cards are written to the
 * output stream, not printed: this is a file download, and HTML
 * escaping would corrupt it.
 */
final class VcfExportWriter
{
    /** @var resource|null */
    private $out = null;

    public function begin(string $filename): void
    {
        header('Content-Type: text/vcard; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');
    }

    /**
     * Emit one card from canonical client fields.
     *
     * @param array<string, ?string> $f canonical key => value
     */
    public function card(array $f): void
    {
        $commercial = ($f['type'] ?? '') === 'commercial';

        $fullName = trim(($f['first_name'] ?? '') . ' ' . ($f['last_name'] ?? ''));
        $fn       = $commercial
            ? (($f['dba'] ?? '') !== '' ? $f['dba'] : ($f['company_name'] ?? ''))
            : $fullName;

        $lines   = [];
        $lines[] = 'BEGIN:VCARD';
        $lines[] = 'VERSION:3.0';
        $lines[] = 'FN:' . $this->esc($fn !== '' ? $fn : $fullName);
        $lines[] = 'N:' . $this->esc($f['last_name'] ?? '') . ';'
            . $this->esc($f['first_name'] ?? '') . ';;;';

        if ($commercial && ($f['company_name'] ?? '') !== '') {
            $lines[] = 'ORG:' . $this->esc($f['company_name']);
        }
        if ($commercial && ($f['contact_title'] ?? '') !== '') {
            $lines[] = 'TITLE:' . $this->esc($f['contact_title']);
        }
        if (($f['phone'] ?? '') !== '') {
            $lines[] = 'TEL;TYPE=CELL:' . $this->esc($f['phone']);
        }
        if (($f['fax'] ?? '') !== '') {
            $lines[] = 'TEL;TYPE=FAX:' . $this->esc($f['fax']);
        }
        if (($f['email'] ?? '') !== '') {
            $lines[] = 'EMAIL:' . $this->esc($f['email']);
        }

        $hasAddress = array_filter([
            $f['street'] ?? '', $f['city'] ?? '', $f['state'] ?? '',
            $f['zip'] ?? '', $f['country'] ?? '',
        ], fn ($v) => $v !== '');

        if (!empty($hasAddress)) {
            $lines[] = 'ADR;TYPE=' . ($commercial ? 'WORK' : 'HOME') . ':'
                . ';' . $this->esc($f['street_2'] ?? '')
                . ';' . $this->esc($f['street'] ?? '')
                . ';' . $this->esc($f['city'] ?? '')
                . ';' . $this->esc($f['state'] ?? '')
                . ';' . $this->esc($f['zip'] ?? '')
                . ';' . $this->esc($f['country'] ?? '');
        }

        if (($f['notes'] ?? '') !== '') {
            $lines[] = 'NOTE:' . $this->esc($f['notes']);
        }

        $lines[] = 'END:VCARD';

        foreach ($lines as $line) {
            $this->write($this->fold($line) . "\r\n");
        }
    }

    public function finish(): void
    {
        if ($this->out !== null) {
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

    private function esc(?string $value): string
    {
        return str_replace(
            ['\\', ',', ';', "\r\n", "\n"],
            ['\\\\', '\\,', '\\;', '\\n', '\\n'],
            (string) $value
        );
    }

    /**
     * Fold to 75 octets per line with a leading-space
     * continuation, backing off cut points that would split a
     * multi-byte UTF-8 sequence.
     */
    private function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $out   = '';
        $first = true;

        while (strlen($line) > 0) {
            $max = $first ? 75 : 74;

            if (strlen($line) <= $max) {
                $out .= ($first ? '' : "\r\n ") . $line;
                break;
            }

            $cut = $max;
            while ($cut > 1 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }

            $out  .= ($first ? '' : "\r\n ") . substr($line, 0, $cut);
            $line  = substr($line, $cut);
            $first = false;
        }

        return $out;
    }
}
