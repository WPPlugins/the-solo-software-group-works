<?php
// src/Handlers/FileActionHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\File;
use TSSG\Works\Crm\Model\ServiceLog;
use TSSG\Works\Utils\ValidationError;

/**
 * File association operations: detach a file from its model
 * (soft delete, reversible within the retention window),
 * re-attach a detached file, and update a file's
 * title/description metadata.
 *
 * The upload itself (multipart, mime validation, storage, and
 * linking the File row) lives in FileUploadHandler.
 */
final class FileActionHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_file_action';
    }

    /**
     * Tier follows the file's parent record. Detach and
     * reattach post model_class and act through that model,
     * whose detachFile() and reattachFile() match the file on
     * attachable_type as well as its id, so the posted class is
     * the parent. updateMeta loads the file by id alone, so its
     * parent is read off the file row's attachable_type and a
     * posted model_class is ignored: honoring it would let a
     * forged class pick the tier for any file. A service log's
     * files sit at the field tier, so a Servicer can manage the
     * photos on their own visit's log; each action then checks
     * canActOn() on the log. Unresolvable input fails closed.
     */
    protected static function capability(): string
    {
        if (self::dispatchedAction() !== 'tssg_update_file_meta') {
            return self::capabilityFromPostedFieldModel();
        }

        $fileId = self::optionalInt('file_id');
        $file   = $fileId > 0 ? File::find($fileId) : null;

        return $file
            ? Access::capabilityForFieldPath((string) $file->attachable_type)
            : Access::CAP_ADMIN;
    }

    protected static function actions(): array
    {
        return [
            'tssg_detach_file'      => 'detach',
            'tssg_reattach_file'    => 'reattach',
            'tssg_update_file_meta' => 'updateMeta',
        ];
    }

    public static function detach(): array
    {
        $modelClass = self::requireModelClass();
        $modelId    = self::requireInt('model_id');
        $fileId     = self::requireInt('file_id');

        $model = self::requireParent($modelClass, $modelId);

        if (!$model->detachFile($fileId)) {
            throw new AjaxException('Failed to remove file.');
        }

        return ['message' => 'File removed.'];
    }

    public static function reattach(): array
    {
        $modelClass = self::requireModelClass();
        $modelId    = self::requireInt('model_id');
        $fileId     = self::requireInt('file_id');

        $model = self::requireParent($modelClass, $modelId);

        if (!$model->reattachFile($fileId)) {
            throw new AjaxException('Failed to restore file.');
        }

        return ['message' => 'File restored.'];
    }

    public static function updateMeta(): array
    {
        $fileId = self::requireInt('file_id');

        $file = File::find($fileId);
        if (!$file) {
            throw new AjaxException('File not found.', 404);
        }

        // The tier came off attachable_type, so a service log's
        // file is checked against the log it belongs to.
        if (is_a((string) $file->attachable_type, ServiceLog::class, true)) {
            self::requireFeature(Access::FEATURE_SERVICES);

            $log = ServiceLog::find((int) $file->attachable_id);

            if (!$log || !Access::canActOn($log, 'log')) {
                throw new AjaxException('You do not have permission to do that.', 403);
            }

            if ($log->isDeleted()) {
                throw new AjaxException('This log is in the trash.', 409);
            }
        }

        $rawTitle       = self::optionalString('title');
        $sanitizedTitle = $file->sanitizeField('title', $rawTitle);
        $titleResult    = $file->validateField('title', $sanitizedTitle);

        if ($titleResult instanceof ValidationError && $titleResult->blocksSave()) {
            throw new AjaxException(
                $titleResult->message,
                400,
                $titleResult->toArray()
            );
        }

        $rawDesc       = self::optionalTextarea('description');
        $sanitizedDesc = $file->sanitizeField('description', $rawDesc);
        $descResult    = $file->validateField('description', $sanitizedDesc);

        if ($descResult instanceof ValidationError && $descResult->blocksSave()) {
            throw new AjaxException(
                $descResult->message,
                400,
                $descResult->toArray()
            );
        }

        $file->title       = $sanitizedTitle;
        $file->description = $sanitizedDesc;

        if (!$file->save()) {
            throw new AjaxException('Failed to update file.', 500);
        }

        return [
            'title'       => $file->title,
            'description' => $file->description,
        ];
    }

    /**
     * The posted parent of a detach or reattach. A service log is
     * refused when it is missing exactly as when it is someone
     * else's, the same 403 in the same words, ahead of the trash
     * check, so a Servicer cannot probe which log ids exist.
     */
    private static function requireParent(string $modelClass, int $modelId): object
    {
        $model = $modelClass::find($modelId);

        if (is_a($modelClass, ServiceLog::class, true) || $model instanceof ServiceLog) {
            self::assertCanLog($model);

            return $model;
        }

        if (!$model) {
            throw new AjaxException('Model not found.', 404);
        }

        return $model;
    }

    /**
     * A service log's files are written at the field tier, so
     * the log itself has to be one the caller may log on, and one
     * not in the trash (read-only until it is restored). It is a
     * visit write, so a lapsed license refuses it as
     * ServiceLogHandler does. A missing log ($model null) is refused
     * in the words someone else's gets.
     */
    private static function assertCanLog(?object $model): void
    {
        self::requireFeature(Access::FEATURE_SERVICES);

        if (!$model instanceof ServiceLog || !Access::canActOn($model, 'log')) {
            throw new AjaxException('You do not have permission to do that.', 403);
        }

        if ($model->isDeleted()) {
            throw new AjaxException('This log is in the trash.', 409);
        }
    }
}
