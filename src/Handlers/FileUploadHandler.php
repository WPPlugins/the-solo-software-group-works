<?php
// src/Handlers/FileUploadHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\ServiceLog;
use TSSG\Works\Mail\Drafts;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Utils\ImageProcessor;
use TSSG\Works\Utils\UploadProtection;

/**
 * Handle file uploads with directory organization and image
 * normalization. Validates mime type and size, then runs raster
 * images through ImageProcessor before handing off to WordPress.
 *
 * Private uploads (model attachments) land under a deny-all
 * subtree with a randomized stored filename so the physical path
 * is unguessable; they are served only through the streaming
 * endpoint. Public uploads (branding) keep their original name and
 * a directly served URL.
 *
 * When a model context (model_class + model_id) is supplied the
 * upload and the File-row link happen in one request: the model is
 * resolved before any media is created, and if the link fails the
 * attachment created in this request is deleted, so an orphaned
 * attachment can never persist. With no model context the handler
 * runs the branding (settings) flow: it accepts images only, bounds
 * them to a smaller long edge, and returns the stored URL.
 */
final class FileUploadHandler extends AbstractAjaxHandler
{
    /**
     * Allowed mime types for model (gallery) attachments. Keep in sync
     * with the accept attribute on the file input in
     * file-upload.blade.php. Utils\FileStore holds bytes kept on a
     * record to the same list.
     */
    public const ALLOWED_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    /**
     * What an email's own files may be besides ALLOWED_TYPES: plain
     * text, which a person sends as readily as a PDF, and which the
     * email modal refused until 3.1.1 (Grok's receipt of rc.1).
     * Only a file put on an email (MailItem) takes it: it leaves with
     * the email, and FileStreamController serves it as the text it is
     * (nosniff), so its words are never read as a page.
     */
    public const MAIL_TYPES = ['text/plain'];

    /**
     * Allowed mime types for branding uploads (company logo, profile
     * photo). Images only: they embed in client-facing documents and
     * notification emails where WebP is unreliable, and they pass
     * through the cropper, which rasterizes. Enforced on the no-model
     * path; the client narrows its accept attribute to match.
     */
    private const BRANDING_TYPES = [
        'image/jpeg',
        'image/png',
    ];

    /**
     * Upper bound on accepted upload size. The effective cap is
     * the smaller of this and the host's PHP limit; see maxBytes().
     */
    private const MAX_BYTES_CEILING = 25 * 1024 * 1024;

    protected static function nonceAction(): string
    {
        return 'tssg_file_upload';
    }

    /**
     * Tier follows the posted model's module, except a service
     * log, which posts at the field tier so a Servicer can attach
     * photos to their own visit's log; handle() checks canActOn()
     * on it. Branding uploads (no model context) ride the field
     * tier, the floor every staff role shares: the profile photo
     * is the only branding image a non-admin can persist, since
     * the company fields save through the admin-gated
     * SettingsSaveHandler, and a Servicer's photo is used in
     * their visit reminders. That path takes JPEG and PNG only.
     */
    protected static function capability(): string
    {
        if (self::optionalString('model_class') !== '') {
            return self::capabilityFromPostedFieldModel();
        }

        return Access::CAP_FIELD;
    }

    protected static function actions(): array
    {
        return ['tssg_upload_file' => 'handle'];
    }

    /**
     * Effective upload cap in bytes: the smaller of the ceiling and
     * the host's PHP limit. wp_max_upload_size() already returns the
     * lesser of upload_max_filesize and post_max_size. Surfaced to
     * JS via SharedAssets so client and server enforce one value.
     */
    public static function maxBytes(): int
    {
        return (int) min(self::MAX_BYTES_CEILING, wp_max_upload_size());
    }

    public static function handle(): array
    {
        $file = self::requireUpload('file');

        // wp_handle_upload takes $file by reference and the prefilter
        // rewrites its name, so capture the original up front for the
        // attachment title and display name.
        $originalName = $file['name'];

        // Validate mime type via finfo (server-side, not browser).
        // Branding (no model context) accepts images only; gallery
        // attachments accept the full document set.
        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);

        $hasModelContext = self::optionalString('model_class') !== '';
        $allowed = $hasModelContext ? self::ALLOWED_TYPES : self::BRANDING_TYPES;

        if ($hasModelContext && is_a(trim(self::optionalString('model_class')), MailItem::class, true)) {
            $allowed = array_merge($allowed, self::MAIL_TYPES);
        }

        if (!in_array($mimeType, $allowed, true)) {
            throw new AjaxException('File type not allowed.');
        }

        if ($file['size'] > self::maxBytes()) {
            throw new AjaxException(
                sprintf('File exceeds the maximum size of %s.', size_format(self::maxBytes()))
            );
        }

        $uploadDir = self::optionalKey('upload_dir', 'general');

        // Privacy follows the model context, never the request. A
        // record attachment is private and reachable only through the
        // token stream; a branding image is public because documents
        // and emails load it by URL. Letting the browser choose let a
        // modified request drop an attachment into the served tree.
        $isPrivate = $hasModelContext;

        // Gallery mode is signalled by a model context. Resolve the
        // model before anything is created so a bad context fails
        // without leaving a stored file behind.
        $model = null;
        if ($hasModelContext) {
            $modelClass = self::requireModelClass();
            $modelId    = self::requireInt('model_id');

            // A record of an app that keeps its files to staff takes
            // a file only from a person who may enter that app, the
            // door its own handlers meet in doDispatch().
            if (!Access::mayReachFiles($modelClass)) {
                throw new AjaxException('You do not have access to the app this record belongs to.', 403);
            }

            $model = $modelClass::find($modelId);

            if (is_a($modelClass, ServiceLog::class, true) || $model instanceof ServiceLog) {
                // A log photo is a visit write, which a lapsed
                // license refuses as ServiceLogHandler does. A missing
                // log is refused as someone else's is, in the same
                // words, so a Servicer cannot probe which ids exist.
                self::requireFeature(Access::FEATURE_SERVICES);

                if (!$model || !Access::canActOn($model, 'log')) {
                    throw new AjaxException('You do not have permission to do that.', 403);
                }

                if ($model->isDeleted()) {
                    throw new AjaxException('This log is in the trash.', 409);
                }
            } else {
                // Every other record answers for its own rows too: a
                // receipt or a trip takes a file from the Servicer it
                // belongs to, and from nobody else below the core tier.
                $model = self::requireEditable($modelClass, $modelId);
            }

            // An email's files together are held to what one email
            // may carry (MAIL.md, Part 10), before a byte is stored.
            if ($model instanceof MailItem && Drafts::bytesOf($model) + (int) $file['size'] > Drafts::MOST_BYTES) {
                throw new AjaxException('The files on this email would come to more than 25 MB. This one was not added.');
            }
        }

        if ($isPrivate) {
            UploadProtection::ensure();
        }

        $base = $isPrivate ? 'private/' : '';

        $dirFilter = function ($dirs) use ($uploadDir, $base) {
            $subdir         = '/tssg-works/' . $base . $uploadDir;
            $dirs['path']   = $dirs['basedir'] . $subdir;
            $dirs['url']    = $dirs['baseurl'] . $subdir;
            $dirs['subdir'] = $subdir;
            return $dirs;
        };
        add_filter('upload_dir', $dirFilter);

        // Randomize the stored filename for private files so the
        // physical path is unguessable on any host.
        $nameFilter = null;
        if ($isPrivate) {
            $extension  = pathinfo($originalName, PATHINFO_EXTENSION);
            $randomName = bin2hex(random_bytes(16))
                        . ($extension ? '.' . strtolower($extension) : '');

            $nameFilter = function ($f) use ($randomName) {
                $f['name'] = $randomName;
                return $f;
            };
            add_filter('wp_handle_upload_prefilter', $nameFilter);
        }

        // An admin helper, absent on front-end requests; core's own
        // pattern is to load it and call it at once.
        if (!function_exists('wp_handle_upload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $upload = wp_handle_upload($file, ['test_form' => false]);

        if ($nameFilter) {
            remove_filter('wp_handle_upload_prefilter', $nameFilter);
        }
        remove_filter('upload_dir', $dirFilter);

        if (isset($upload['error'])) {
            throw new AjaxException($upload['error'], 500);
        }

        // Normalize the stored image in place: downscale, recompress,
        // strip EXIF, auto-orient. Branding images are bound to a
        // smaller long edge than module attachments. Non-image and
        // pass-through types are left untouched. The path and extension
        // are preserved, so the upload URL stays valid.
        $edge = $model ? ImageProcessor::MAX_EDGE : ImageProcessor::BRANDING_MAX_EDGE;
        ImageProcessor::process($upload['file'], (string) $mimeType, $edge, $edge);

        $attachmentId = wp_insert_attachment([
            'post_mime_type' => $mimeType,
            'post_title'     => sanitize_file_name(pathinfo($originalName, PATHINFO_FILENAME)),
            'post_content'   => '',
            'post_status'    => 'inherit',
        ], $upload['file']);

        if (is_wp_error($attachmentId)) {
            throw new AjaxException('Failed to create attachment.', 500);
        }

        $attachData = ImageProcessor::generateAttachmentMetadata($attachmentId, $upload['file']);
        wp_update_attachment_metadata($attachmentId, $attachData);

        // Branding (settings) flow: no model to link, return the URL.
        if (!$model) {
            return [
                'url'           => $upload['url'],
                'attachment_id' => $attachmentId,
                'type'          => $mimeType,
            ];
        }

        // Gallery flow: link the File row in the same request. On
        // failure delete the attachment just created so nothing is
        // left orphaned.
        $fileRow = $model->attachFile($attachmentId);
        if (!$fileRow) {
            wp_delete_attachment($attachmentId, true);
            throw new AjaxException('Failed to attach file.', 500);
        }

        return [
            'id'   => $fileRow->id,
            'name' => $fileRow->file_name,
            'url'  => $fileRow->url(),
            'type' => $fileRow->file_type,
            'size' => $fileRow->file_size ?? 0,
        ];
    }
}
