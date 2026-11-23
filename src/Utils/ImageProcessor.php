<?php
// src/Utils/ImageProcessor.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * Server-side image handling for uploads.
 *
 * Two jobs, both shared by every upload path (admin gallery,
 * testimonial photos, branding) so the behaviour lives in one place:
 *
 * 1. process() downscales an oversize raster image in place. An image
 *    already within the long-edge cap is left untouched after a cheap
 *    dimension check, since the client downscales most uploads and
 *    re-encoding it server-side would be wasted compute. When the image
 *    is larger it is auto-oriented, resized, recompressed, and stripped
 *    of metadata; the path and extension do not change, so the caller's
 *    stored URL stays valid. This runs through the WordPress image
 *    editor, so it follows the host's backend with no backend-specific
 *    code. JPEG and PNG are processed; GIF and WebP pass through
 *    untouched so animation is never flattened.
 *
 * 2. generateAttachmentMetadata() builds the attachment metadata
 *    without the WordPress intermediate sub-sizes, which no plugin
 *    surface reads (every image renders full through File::url()).
 *
 * Both are best-effort: an unsupported file or a missing image
 * backend leaves the original rather than failing an upload that has
 * already passed MIME and size validation.
 */
final class ImageProcessor
{
    /** Longest edge kept after downscale, in pixels. */
    public const MAX_EDGE = 2048;

    /**
     * Longest edge for branding images (company logo, profile photo).
     * Smaller than module attachments: branding renders small on
     * documents and emails, so a tighter cap keeps the file light.
     * Applied server-side on the branding path via process().
     */
    public const BRANDING_MAX_EDGE = 600;

    /**
     * Exact square edge for the profile photo. Applied client-side by
     * the cropper so every avatar is uniform; localized to the cropper,
     * not used by process() (the server only bounds the long edge).
     */
    public const AVATAR_EDGE = 512;

    /** Re-encode quality for lossy output. */
    public const QUALITY = 82;

    /** Mime types this routine re-encodes. */
    private const PROCESSED_TYPES = [
        'image/jpeg',
        'image/png',
    ];

    /**
     * Downscale, auto-orient, strip metadata, and recompress an image
     * in place. Returns true when the file was re-encoded, false when
     * the type is passed through or the host could not process it.
     */
    public static function process(
        string $absPath,
        string $mimeType,
        int $maxWidth = self::MAX_EDGE,
        int $maxHeight = self::MAX_EDGE
    ): bool {
        if (!in_array($mimeType, self::PROCESSED_TYPES, true)) {
            return false;
        }

        // Cheap header read. The client downscales most uploads, so the
        // image usually already fits; skip the decode and re-encode in
        // that case and leave the file untouched. Anything that arrives
        // larger (a browser that could not downscale, or a direct API
        // upload) still gets resized below.
        $dimensions = @getimagesize($absPath);
        if (
            is_array($dimensions)
            && $dimensions[0] <= $maxWidth
            && $dimensions[1] <= $maxHeight
        ) {
            return false;
        }

        $editor = wp_get_image_editor($absPath);
        if (is_wp_error($editor)) {
            return false;
        }

        // Bake EXIF orientation into the pixels before the re-encode
        // strips the metadata, so a phone photo is not stored sideways.
        $editor->maybe_exif_rotate();
        $editor->resize($maxWidth, $maxHeight, false);
        $editor->set_quality(self::QUALITY);

        $saved = $editor->save($absPath);

        return !is_wp_error($saved);
    }

    /**
     * Run a decode under bounds, for a file a stranger may have sent
     * (a receipt mailed in, a statement uploaded): ImageMagick is held
     * to decodeLimits() for the call and given its own limits back
     * after it, since they belong to the PHP process and the next
     * request it serves is somebody else's upload. A limit is only
     * ever lowered: where the host already allows less, the host's
     * figure stands. No time limit is among them: ImageMagick counts
     * its seconds from when the process first used it, so one set
     * here would fail every image a long-lived worker handled
     * afterwards.
     *
     * @template T
     * @param  callable(): T $decode
     * @return T
     */
    public static function bounded(callable $decode): mixed
    {
        if (!class_exists('Imagick')) {
            return $decode();
        }

        $before = [];
        foreach (self::decodeLimits() as $type => $limit) {
            try {
                $current = (int) \Imagick::getResourceLimit($type);
                if ($current > 0 && $current <= $limit) {
                    continue;
                }

                \Imagick::setResourceLimit($type, $limit);
                $before[$type] = $current;
            } catch (\Throwable) {
                unset($before[$type]);
            }
        }

        try {
            return $decode();
        } finally {
            foreach ($before as $type => $limit) {
                try {
                    \Imagick::setResourceLimit($type, $limit);
                } catch (\Throwable) {
                    // The limit stays as bounded; nothing to report.
                }
            }
        }
    }

    /**
     * What one bounded decode may take: memory and mapped memory in
     * bytes, the pixels of one image held in memory before its cache
     * goes to disk, and the disk that cache may take. ImageMagick
     * refuses a decode that needs more than the three together, so
     * there is room for a phone's photo or twelve pages of a
     * statement and none for a file built to exhaust the host (a
     * 400-megapixel canvas is refused; the host's own policy file may
     * be stricter, and is never loosened here).
     *
     * @return array<int, int>
     */
    private static function decodeLimits(): array
    {
        return [
            \Imagick::RESOURCETYPE_MEMORY => 268435456,
            \Imagick::RESOURCETYPE_MAP    => 536870912,
            \Imagick::RESOURCETYPE_AREA   => 64000000,
            \Imagick::RESOURCETYPE_DISK   => 1073741824,
        ];
    }

    /**
     * Generate attachment metadata without the WordPress intermediate
     * sub-sizes. The gallery, lightbox, and email paths all render the
     * full image through File::url(), so the thumbnail/medium/large
     * copies WordPress would write per upload are never read; skipping
     * them shortens the post-upload phase and saves disk. Scoped to
     * this one call, so regular Media Library uploads are unaffected.
     *
     * A PDF has sub-sizes of its own: WordPress draws its first page
     * as a preview (fallback_intermediate_image_sizes), which hands
     * the file to ImageMagick and Ghostscript. Nothing reads that
     * preview either, and a PDF kept here can come from a stranger
     * (a receipt mailed in), so that list is emptied for the call as
     * well and no stored file is opened by a decoder to make one
     * (SECURITY.md, rule 31).
     */
    public static function generateAttachmentMetadata(int $attachmentId, string $file): array
    {
        $suppress = static function (): array {
            return [];
        };

        add_filter('intermediate_image_sizes_advanced', $suppress);
        add_filter('fallback_intermediate_image_sizes', $suppress);
        // An admin helper, absent on front-end and cron requests; core's
        // own pattern is to load it and call it at once.
        if (!function_exists('wp_generate_attachment_metadata')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }
        $meta = wp_generate_attachment_metadata($attachmentId, $file);
        remove_filter('intermediate_image_sizes_advanced', $suppress);
        remove_filter('fallback_intermediate_image_sizes', $suppress);

        return is_array($meta) ? $meta : [];
    }
}
