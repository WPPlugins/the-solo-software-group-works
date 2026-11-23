<?php
// src/Tax/Form1099Export.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the
// messages are caught by ExportStreamHandler, which prints them escaped.

use TSSG\Works\Af\AfApp;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Model\VendorActivityLog;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Handlers\ExportStreamHandler;
use TSSG\Works\ImportExport\Writers\CsvExportWriter;

/**
 * The 1099 export for filing (modules/taxes.md 5): the exporter of
 * the dataset af_1099, streamed by core's ExportStreamHandler as a
 * CSV through CsvExportWriter, every cell past CellSanitizer. One row
 * per vendor marked 1099 contractor that was paid at or over the
 * year's threshold, or every such vendor with all set, for a filing
 * service or the IRS's own site; Books files nothing.
 *
 * This is the one place a vendor's tax id is decrypted (section 12).
 * The stream answers a signed-in Works Admin who holds the Books
 * grant and nobody else, whatever brought the request here: core
 * checks the admin tier in its nonce mode, and allowed() restates it
 * against the session with the grant beside it, so a minted link
 * opened without that session streams nothing. The number goes to the
 * response and nowhere else, never into a log or a debug line, and
 * each row writes Tax ID exported on the vendor's own trail with the
 * year and no digit, so who saw a number is answered on the vendor's
 * page.
 */
final class Form1099Export
{
    public const DATASET = 'af_1099';

    private const COLUMNS = [
        'Tax year', 'Form', 'Vendor', 'Tax ID type', 'Tax ID', 'Street', 'Street 2', 'City', 'State', 'ZIP', 'Country',
        'Email', 'Amount', 'Paid by card (not reported)', 'Archived in Books',
    ];

    /** A signed-in Works Admin holding the Books grant. */
    public static function allowed(): bool
    {
        return is_user_logged_in() && Access::can(Access::CAP_ADMIN) && Access::hasApp(AfApp::SLUG);
    }

    /**
     * The export's address for a year, signed for this session, or ''
     * for anyone the stream would refuse. The year and all ride the
     * stream's filters value, the one free-form parameter its
     * whitelist carries.
     */
    public static function url(int $year, bool $all = false): string
    {
        if (!self::allowed()) {
            return '';
        }

        return add_query_arg(
            [
                'action'  => 'tssg_export_stream',
                'dataset' => self::DATASET,
                'format'  => 'csv',
                'filters' => rawurlencode((string) wp_json_encode(['year' => (string) $year, 'all' => $all ? '1' : '0'])),
                'nonce'   => wp_create_nonce(ExportStreamHandler::NONCE),
            ],
            admin_url('admin-ajax.php')
        );
    }

    /**
     * @param array<string, mixed> $params the stream's whitelisted params; filters carries year and all
     */
    public function stream(string $dataset, string $format, array $params): void
    {
        if ($dataset !== self::DATASET || $format !== 'csv') {
            throw new \InvalidArgumentException('Unknown export.');
        }
        if (!self::allowed()) {
            throw new \RuntimeException('Only a Works Admin with Books exports the 1099 list.');
        }

        $filters = is_array($params['filters'] ?? null) ? $params['filters'] : [];
        $year    = (int) ($filters['year'] ?? 0);
        $all     = (string) ($filters['all'] ?? '') === '1';
        $today   = (int) substr(current_time('Y-m-d'), 0, 4);

        if ($year < 2000 || $year > $today) {
            throw new \InvalidArgumentException('Choose the tax year to export.');
        }

        $rows = array_values(array_filter(
            (new Form1099())->forYear($year),
            static fn(Form1099Row $row): bool => $all || $row->over
        ));

        $writer = new CsvExportWriter();
        $writer->begin('1099-nec-' . $year . '.csv', self::COLUMNS);

        $actor = get_current_user_id();
        foreach ($rows as $row) {
            $vendor = $row->vendor;
            $taxId  = self::taxIdOf($vendor);

            $writer->row([
                (string) $year,
                '1099-NEC',
                $vendor->displayTitle(),
                $vendor->taxIdKindLabel(),
                $taxId,
                (string) ($vendor->street ?? ''),
                (string) ($vendor->street_2 ?? ''),
                (string) ($vendor->city ?? ''),
                (string) ($vendor->state ?? ''),
                (string) ($vendor->zip ?? ''),
                (string) ($vendor->country ?? ''),
                (string) ($vendor->email ?? ''),
                $row->paid->toDecimal(),
                $row->byCard->toDecimal(),
                $row->archived ? 'Yes' : '',
            ]);

            // Logged for a number the file carries, never a cell left
            // blank (security pass 5, R10 F2).
            if ($taxId !== '') {
                VendorActivityLog::recordFor(
                    $vendor,
                    VendorActivityLog::ACTION_TAX_ID_EXPORTED,
                    'Tax ID exported with the ' . $year . ' 1099 list',
                    ['year' => $year],
                    $actor
                );
            }
        }

        $writer->finish();
    }

    /**
     * The vendor's number as the form writes it, 12-3456789 for an
     * EIN and 123-45-6789 for an SSN; '' where none is on file or the
     * stored value no longer reads as nine digits.
     */
    private static function taxIdOf(Vendor $vendor): string
    {
        $digits = $vendor->taxIdDigits();
        if ($digits === '') {
            return '';
        }

        return (string) ($vendor->tax_id_kind ?? '') === Vendor::TAX_ID_SSN
            ? substr($digits, 0, 3) . '-' . substr($digits, 3, 2) . '-' . substr($digits, 5)
            : substr($digits, 0, 2) . '-' . substr($digits, 2);
    }
}
