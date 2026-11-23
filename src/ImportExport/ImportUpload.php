<?php
// src/ImportExport/ImportUpload.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\ImportExport\Readers\XlsxRowReader;
use TSSG\Works\Utils\Crypt;
use TSSG\Works\Utils\UploadProtection;

/**
 * An uploaded import file, checked and put away (IMPORT_EXPORT.md,
 * Security Summary; MOVE.md, Files). The client import and the move
 * both hand it the upload their handler read through
 * requireUpload(), so the two take a file on exactly the same terms:
 * complete, under the size cap, of a type the caller reads, with
 * content that matches a supported type, stored under the private
 * imports directory behind UploadProtection with a random name, so
 * nothing about the original name survives on disk.
 */
final class ImportUpload
{
    public const MAX_BYTES = 10485760;
    public const MAX_ROWS  = 10000;

    private const LEGACY_EXTENSIONS = ['xls', 'xlsm', 'xlsb'];

    /** Every extension a caller may read, with the type WordPress checks its content against. */
    private const TYPES = [
        'csv'  => 'text/csv',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
        'vcf'  => 'text/vcard',
        'iif'  => 'text/plain',
    ];

    private const MIME_ALLOW = [
        'text/plain',
        'text/csv',
        'application/csv',
        'text/vcard',
        'text/x-vcard',
        'application/zip',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.oasis.opendocument.spreadsheet',
        'application/octet-stream',
    ];

    /**
     * The upload as requireUpload() read it, checked before anything
     * touches it: complete, error-free, under the size cap, and of
     * a type the caller reads.
     *
     * @param array{name: string, type: string, tmp_name: string, error: int, size: int} $file
     * @param list<string> $extensions the types the caller reads, lower case
     * @return array{file: array{name: string, type: string, tmp_name: string, error: int, size: int}, ext: string}
     */
    public static function validated(array $file, array $extensions): array
    {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new AjaxException('No file was uploaded.');
        }

        if ($file['size'] > self::MAX_BYTES) {
            throw new AjaxException('The file exceeds the 10 MB limit.');
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (in_array($ext, self::LEGACY_EXTENSIONS, true)) {
            throw new AjaxException(
                'Legacy Excel formats (.' . $ext . ') are not supported. Open the file and save it as .xlsx or .csv.'
            );
        }

        if (!in_array($ext, $extensions, true)) {
            throw new AjaxException('Supported file types: .' . implode(', .', $extensions) . '.');
        }

        if (in_array($ext, ['xlsx', 'ods'], true) && !XlsxRowReader::available()) {
            throw new AjaxException(
                'This server cannot read spreadsheet files (PHP zip extension missing). Save the file as CSV and try again.'
            );
        }

        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
        if ($finfo) {
            $mime = (string) finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            if ($mime !== '' && !in_array($mime, self::MIME_ALLOW, true)) {
                throw new AjaxException('The file content does not match a supported type.');
            }
        }

        return ['file' => $file, 'ext' => $ext];
    }

    /** The private directory staged files and their sidecars live in. */
    public static function directory(): string
    {
        return UploadProtection::privateBaseDir() . '/imports';
    }

    /**
     * Move the validated upload into the private imports directory
     * through wp_handle_upload(), which is the WordPress way to
     * take an uploaded file off the request, and answer where it
     * landed. The upload_dir filter points it at our directory for
     * this one call; the filename callback fixes a random name so
     * nothing about the original name survives.
     *
     * The import types are added to the allowed list for the same
     * call so WordPress's own extension and content check runs
     * (test_type). vCard and IIF are not in its stock list, and a
     * network can trim the others.
     *
     * @param array{name: string, type: string, tmp_name: string, error: int, size: int} $file
     */
    public static function store(array $file, string $ext): string
    {
        UploadProtection::ensure();

        $dir = self::directory();
        wp_mkdir_p($dir);

        $name = Crypt::urlToken(20) . '.' . $ext;

        $redirect = static function (array $uploads) use ($dir): array {
            $uploads['path']   = $dir;
            $uploads['subdir'] = '';
            $uploads['url']    = '';
            $uploads['error']  = false;

            return $uploads;
        };

        $importTypes = static function (array $mimes): array {
            return $mimes + self::TYPES;
        };

        // The core check compares the extension's type with what
        // libmagic says about the content and forgives a few text
        // mismatches, but not a vCard it reads as text/plain (a UTF-8
        // BOM does that, and VcfRowReader strips one) or as
        // text/x-vcard (older libmagic). Nobody holds unfiltered_upload
        // on an ordinary install, so without this the stage would
        // refuse those files. validated() already accepted the three
        // types for a .vcf; restore its answer for that case.
        $vcardCheck = static function (array $check, string $path, string $filename, ?array $mimes, $realMime): array {
            if (!empty($check['ext'])) {
                return $check;
            }

            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

            if ($ext === 'vcf' && in_array($realMime, ['text/vcard', 'text/x-vcard', 'text/plain'], true)) {
                $check['ext']  = 'vcf';
                $check['type'] = 'text/vcard';
            }

            return $check;
        };

        add_filter('upload_dir', $redirect);
        add_filter('upload_mimes', $importTypes);
        add_filter('wp_check_filetype_and_ext', $vcardCheck, 10, 5);

        // An admin helper, absent on front-end requests; core's own
        // pattern is to load it and call it at once.
        if (!function_exists('wp_handle_upload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $result = wp_handle_upload($file, [
            'test_form'                => false,
            'unique_filename_callback' => static fn () => $name,
        ]);

        remove_filter('wp_check_filetype_and_ext', $vcardCheck);
        remove_filter('upload_mimes', $importTypes);
        remove_filter('upload_dir', $redirect);

        if (!is_array($result) || empty($result['file']) || !empty($result['error'])) {
            throw new AjaxException('Could not store the uploaded file.', 500);
        }

        return (string) $result['file'];
    }
}
