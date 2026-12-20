<?php
// src/Utils/FileStore.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

use TSSG\Works\Handlers\FileUploadHandler;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\File;

/**
 * Bytes kept as one of a record's files, where the files system keeps
 * every record's: under the private uploads, by a name nobody can
 * guess, shown and removed like a file a person uploaded. It is the
 * one way bytes Works did not take from an upload become a file: a
 * file an email carried, saved to a record (MAIL.md, Part 11, Photos
 * to a record) or carried on by a forward (Mail\Drafts).
 *
 * A file is held to the rules an upload to a record is held to
 * (FileUploadHandler): its type as its own bytes prove it, one of the
 * types an upload takes, and no larger than an upload may be. What
 * its sender called it picks nothing, and the stored name's ending
 * follows the proved type. The bytes are kept as they came. Nothing
 * opens a picture to make it smaller: the file may be a stranger's,
 * and what is kept is what arrived.
 */
final class FileStore
{
    /**
     * Stores bytes as one of $owner's files, in the folder an upload
     * to that record lands in. Null for a type an upload would refuse,
     * a file larger than an upload may be, a record that is not saved
     * yet, or a write that failed, which leaves nothing behind.
     */
    public static function fromBytes(string $name, string $bytes, AbstractModel $owner): ?File
    {
        if ($bytes === '' || (int) ($owner->id ?? 0) <= 0 || strlen($bytes) > FileUploadHandler::maxBytes()) {
            return null;
        }

        $type = (string) finfo_buffer(finfo_open(FILEINFO_MIME_TYPE), $bytes);

        if (!in_array($type, FileUploadHandler::ALLOWED_TYPES, true)) {
            return null;
        }

        $extension = (string) wp_get_default_extension_for_mime_type($type);

        if ($extension === '') {
            return null;
        }

        UploadProtection::ensure();

        // The folder x-tssg.file-upload names for a record, its class's
        // short name, so a kept file sits beside the record's uploads.
        $folder = strtolower(basename(str_replace('\\', '/', get_class($owner))));
        $place  = static function (array $dirs) use ($folder): array {
            $subdir         = '/tssg-works/private/' . $folder;
            $dirs['path']   = $dirs['basedir'] . $subdir;
            $dirs['url']    = $dirs['baseurl'] . $subdir;
            $dirs['subdir'] = $subdir;

            return $dirs;
        };

        add_filter('upload_dir', $place);
        $stored = wp_upload_bits(bin2hex(random_bytes(16)) . '.' . $extension, null, $bytes);
        remove_filter('upload_dir', $place);

        if (!empty($stored['error'])) {
            Log::debug('[FileStore] a file was not kept: ' . (string) $stored['error']);

            return null;
        }

        $path         = (string) $stored['file'];
        $attachmentId = wp_insert_attachment([
            'post_mime_type' => $type,
            'post_title'     => sanitize_file_name((string) pathinfo($name, PATHINFO_FILENAME)) ?: 'attachment',
            'post_content'   => '',
            'post_status'    => 'inherit',
        ], $path);

        if (is_wp_error($attachmentId) || (int) $attachmentId <= 0) {
            wp_delete_file($path);

            return null;
        }

        $file = $owner->attachFile((int) $attachmentId);

        if (!$file instanceof File) {
            wp_delete_attachment((int) $attachmentId, true);

            return null;
        }

        return $file;
    }
}
