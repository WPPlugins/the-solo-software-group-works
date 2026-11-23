<?php
// src/Model/File.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\FileRepository;
use TSSG\Works\Utils\Log;

/**
 * Polymorphic file attachment. Linked to any model via
 * attachable_type and attachable_id.
 */
class File extends AbstractModel
{
    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'title' => 'text',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'title'       => ['max_length' => 255],
            'description' => ['max_length' => 1000],
        ];
    }

    // -- Relations

    /** The record the file hangs off, or null when its stored class no longer resolves, which is logged. */
    public function attachable()
    {
        $class = (string) ($this->attachable_type ?? '');

        if ($class === '' || !class_exists($class)) {
            Log::debug('[File] attachable class not found: ' . $class . ' for file ' . (int) $this->id);
            return null;
        }

        return $class::find($this->attachable_id);
    }

    /** MIME types treated as displayable images. */
    private const IMAGE_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

    /**
     * Whether this attachment is a displayable image. Asked by the
     * notifier photo builder and by MMS media selection, so the
     * list lives with the file rather than in either consumer.
     */
    public function isImage(): bool
    {
        return in_array(
            (string) ($this->file_type ?? ''),
            self::IMAGE_TYPES,
            true
        );
    }

    // -- URLs

    /**
     * Authorized streaming URL for this attachment. Token only, no
     * filename in the path: a trailing file extension makes some
     * hosts route the request to the static-file handler instead of
     * WordPress. The download name is carried by the endpoint's
     * Content-Disposition header and the link's download attribute.
     * Falls back to the raw attachment URL for any tokenless row.
     */
    public function url(): string
    {
        $token = trim((string) ($this->access_token ?? ''));

        if ($token === '') {
            return (string) ($this->file_url ?? '');
        }

        return home_url(user_trailingslashit('tssg/file/' . $token));
    }

    // -- Sanitizer override (preserves newlines)

    protected function sanitizeDescription(mixed $value): ?string
    {
        $v = trim(sanitize_textarea_field((string) ($value ?? '')));
        return $v === '' ? null : $v;
    }

    // -- Actions

    public function deleteWithAttachment(): bool
    {
        $this->destroyAttachment();

        return $this->delete();
    }

    /**
     * Permanent delete that also destroys the underlying WP
     * attachment. Used by the cleanup task for soft-deleted
     * files past the retention window.
     */
    public function forceDelete(): bool
    {
        $this->destroyAttachment();

        return parent::forceDelete();
    }

    /**
     * The WordPress attachment goes with the last row that names it.
     * One attachment can hang on two records: a receipt's image is on
     * its inbox item and on the expense drafted from it
     * (AbstractModel::attachFile() with the item's attachment). Until
     * pass 5 of the security review each row destroyed the attachment
     * as it went, so discarding the draft expense took the receipt's
     * only image, and a receipt trashed after its expense posted took
     * the expense's.
     */
    private function destroyAttachment(): void
    {
        $attachmentId = (int) ($this->attachment_id ?? 0);
        if ($attachmentId <= 0) {
            return;
        }

        $repo = self::repo();
        if ($repo instanceof FileRepository && $repo->sharesAttachment($attachmentId, (int) ($this->id ?? 0))) {
            return;
        }

        wp_delete_attachment($attachmentId, true);
    }

    public static function forModel(string $modelClass, int $modelId): array
    {
        return self::repo()->findForModel($modelClass, $modelId);
    }

    /** @return File[] the model's files in upload order, first first */
    public static function forModelInUploadOrder(string $modelClass, int $modelId): array
    {
        return self::repo()->findForModelInUploadOrder($modelClass, $modelId);
    }
    
    /** @return array<int, int>  owner_id => count */
    public static function countByOwners(string $ownerClass, array $ownerIds): array
    {
        return empty($ownerIds)
            ? []
            : (static::repo()?->countByOwners($ownerClass, $ownerIds) ?? []);
    }

    protected static function repositoryClass(): string
    {
        return FileRepository::class;
    }
}
