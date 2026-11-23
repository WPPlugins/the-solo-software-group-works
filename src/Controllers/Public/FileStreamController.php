<?php
// src/Controllers/Public/FileStreamController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Repository\FileRepository;

/**
 * Streams protected file attachments through an authorized
 * endpoint instead of exposing the raw upload URL.
 *
 * URL: https://site.com/tssg/file/{access_token}
 *
 * The route is token only with no filename segment: a trailing file
 * extension makes some hosts route the request to the static-file
 * handler instead of WordPress. The download name travels in the
 * Content-Disposition header.
 *
 * Access is granted to anyone presenting the file's unguessable
 * per-file token, the same posture as the proposal and invoice
 * public pages, except for an app that keeps its files to staff
 * (mayStream()). Files are read from disk by attachment id, so the
 * webserver never serves them directly and no real path is exposed.
 *
 * Supports HTTP Range and ETag revalidation so browser PDF viewers,
 * download managers, and repeat email-image fetches behave well.
 */
final class FileStreamController extends AbstractPublicController
{
    private const CHUNK = 8192;

    protected static function queryVar(): string
    {
        return 'tssg_file';
    }

    protected static function rewriteSlug(): string
    {
        return 'file';
    }

    public static function addRewriteRule(): void
    {
        add_rewrite_rule(
            '^tssg/file/([^/]+)/?$',
            'index.php?tssg_file=$matches[1]',
            'top'
        );
    }

    /**
     * A file of an app that keeps its files to staff
     * (AbstractApp::STAFF_FILES) streams only to a signed-in person
     * who may enter the app and read the record's model; anyone else,
     * a token holder included, meets the same not found as a bad
     * token. Every other file keeps the token-only posture.
     */
    private static function mayStream(string $attachableType): bool
    {
        if (Apps::staffFilesOwnerOf($attachableType) === null) {
            return true;
        }

        return is_user_logged_in()
            && Access::mayReachFiles($attachableType)
            && current_user_can(Access::readCapabilityForModel($attachableType));
    }

    /**
     * And the row: a staff-only file streams only where its record may
     * be viewed (Access::canActOn()), as the file handlers ask, so a
     * Servicer who saw another person's receipt link is not served it
     * (security pass 5, R5 U7, with P5-05).
     */
    private static function mayStreamRecord(string $attachableType, int $attachableId): bool
    {
        if (Apps::staffFilesOwnerOf($attachableType) === null) {
            return true;
        }

        $record = class_exists($attachableType) && method_exists($attachableType, 'findAny')
            ? $attachableType::findAny($attachableId)
            : null;

        return $record !== null && Access::canActOn($record, 'view');
    }

    protected static function handle(string $token): void
    {
        $file = (new FileRepository())->findByAccessToken($token);

        if (!$file || !self::mayStream((string) $file->attachable_type)
            || !self::mayStreamRecord((string) $file->attachable_type, (int) $file->attachable_id)) {
            self::notFound();
        }

        // A staff-only file is revalidated on every use, so a sign-out
        // ends it on that device; the ETag keeps it cheap (R5 U7).
        $cache = Apps::staffFilesOwnerOf((string) $file->attachable_type) === null ? 'private, max-age=86400' : 'private, no-cache';

        $path = get_attached_file((int) $file->attachment_id);

        if (!$path || !is_file($path)) {
            self::notFound();
        }

        $size  = (int) filesize($path);
        $mtime = (int) filemtime($path);
        $mime  = (string) ($file->file_type ?: 'application/octet-stream');
        $etag  = '"' . md5($path . $size . $mtime) . '"';

        if (self::notModified($etag)) {
            status_header(304);
            header('ETag: ' . $etag);
            header('Cache-Control: ' . $cache);
            exit;
        }

        [$start, $end, $status] = self::resolveRange($size);
        $length = $end - $start + 1;

        // No time limit is raised here: the read loop below is I/O,
        // which PHP does not count against max_execution_time.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        status_header($status);
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . $length);
        header('Accept-Ranges: bytes');
        header('ETag: ' . $etag);
        header('Cache-Control: ' . $cache);
        header(
            'Content-Disposition: ' . self::disposition($mime) . '; '
            . self::dispositionFilename($file)
        );

        if ($status === 206) {
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }

        self::stream($path, $start, $length);
        exit;
    }

    private static function notModified(string $etag): bool
    {
        $inm = isset($_SERVER['HTTP_IF_NONE_MATCH'])
            ? sanitize_text_field(wp_unslash($_SERVER['HTTP_IF_NONE_MATCH']))
            : '';

        if ($inm === '') {
            return false;
        }

        // A proxy may weaken the tag (W/"...") or forward several
        // candidates at once; any one of them matching is a hit.
        foreach (explode(',', $inm) as $candidate) {
            if (preg_replace('#^W/#', '', trim($candidate)) === $etag) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve a byte range from the Range header. Returns
     * [start, end, status] with 206 for a partial request or 200
     * for the full body. Exits 416 on an unsatisfiable range.
     *
     * @return array{0:int,1:int,2:int}
     */
    private static function resolveRange(int $size): array
    {
        $start  = 0;
        $end    = $size - 1;
        $header = isset($_SERVER['HTTP_RANGE'])
            ? sanitize_text_field(wp_unslash($_SERVER['HTTP_RANGE']))
            : '';

        // A single byte range only. A multi-range request, or a
        // range with neither end, gets the whole body instead,
        // which RFC 7233 allows a server to do.
        if ($header === '' || !preg_match('/^bytes=(\d*)-(\d*)$/', $header, $m)) {
            return [$start, $end, 200];
        }
        if ($m[1] === '' && $m[2] === '') {
            return [$start, $end, 200];
        }

        if ($m[1] === '') {
            // Suffix range, bytes=-N: the last N bytes of the file.
            $start = max(0, $size - (int) $m[2]);
        } else {
            $start = (int) $m[1];
            if ($m[2] !== '') {
                $end = (int) $m[2];
            }
        }

        $end = min($end, $size - 1);

        if ($start > $end || $start >= $size) {
            status_header(416);
            header('Content-Range: bytes */' . $size);
            exit;
        }

        return [$start, $end, 206];
    }

    private static function stream(string $path, int $start, int $length): void
    {
        // Byte-range streaming of a private attachment in chunks.
        // WP_Filesystem reads whole files into memory and cannot
        // seek, so the raw stream functions are the right tool
        // here; the path was resolved and authorised above.
        // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        $fp = fopen($path, 'rb');

        if ($fp === false) {
            self::notFound();
        }

        if ($start > 0) {
            fseek($fp, $start);
        }

        // A binary file body, copied to the output stream a chunk at a
        // time so a large attachment never sits in memory whole.
        $out = fopen('php://output', 'wb');
        if ($out === false) {
            fclose($fp);
            self::notFound();
        }

        $remaining = $length;
        while ($remaining > 0 && !feof($fp)) {
            $read = $remaining > self::CHUNK ? self::CHUNK : $remaining;
            fwrite($out, (string) fread($fp, $read));
            fflush($out);
            flush();
            $remaining -= $read;
        }

        fclose($out);
        fclose($fp);
        // phpcs:enable
    }

    /**
     * Types the browser may render in place. Everything else
     * downloads.
     *
     * The upload handler already restricts what can be stored, so
     * this is a second line rather than the only one: the media
     * library is shared with the rest of WordPress, and a site that
     * enables SVG through another plugin would otherwise be serving
     * a scriptable document inline from its own origin to whoever
     * holds a forwarded token link. SVG is absent on purpose.
     */
    private const INLINE_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'application/pdf',
    ];

    private static function disposition(string $mime): string
    {
        return in_array($mime, self::INLINE_TYPES, true)
            ? 'inline'
            : 'attachment';
    }

    /**
     * Build the filename portion of Content-Disposition with an
     * ASCII fallback and a UTF-8 encoded form. The fallback runs
     * through sanitize_file_name(), which drops CR, LF and quotes
     * among other characters, so the header cannot be injected.
     */
    private static function dispositionFilename(object $file): string
    {
        $name  = (string) ($file->file_name ?: 'file');
        $clean = sanitize_file_name($name) ?: 'file';

        return 'filename="' . $clean . '"; '
            . "filename*=UTF-8''" . rawurlencode($name);
    }

    private static function notFound(): void
    {
        status_header(404);
        nocache_headers();
        header('Content-Type: text/plain; charset=utf-8');
        echo 'File not found.';
        exit;
    }
}
