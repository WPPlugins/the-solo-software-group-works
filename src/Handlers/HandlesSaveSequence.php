<?php
// src/Handlers/HandlesSaveSequence.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\EmailBody;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\ValidationError;

/**
 * Save-sequence helpers for handlers that autosave model
 * fields via sanitize -> validate -> set -> save.
 *
 * Mixed into AbstractAjaxHandler subclasses that need
 * field-level autosave alongside other non-save actions
 * (e.g. add, delete, reorder). Handlers that ONLY do
 * field saves (ModelSaveHandler, AddressSaveHandler,
 * SettingsSaveHandler, UserSettingsSaveHandler) also use
 * this trait directly instead of going through a
 * now-eliminated AbstractSaveHandler.
 */
trait HandlesSaveSequence
{
    /**
     * Sanitize, validate, set, save. Throws on blocking
     * validation error (400) or persist failure (500).
     * Returns true on success or a non-blocking warning
     * the caller can fold into the success payload via
     * mergeWarning().
     */
    protected static function runSaveSequence(
        object $model,
        string $field,
        mixed  $value
    ): true|ValidationError {
        static::assertFieldEditable($model, $field);

        $sanitized = $model->sanitizeField($field, $value);
        $result    = $model->validateField($field, $sanitized);

        if ($result instanceof ValidationError && $result->blocksSave()) {
            static::throwFromValidationError($result);
        }

        $model->$field = $sanitized;

        if (!$model->save()) {
            static::throwFromValidationError(
                ValidationError::system($field),
                500
            );
        }

        // A draft this save left a draft may still be ready: a save
        // that ran beside this one wrote a field this one never read.
        if ($model instanceof AbstractModel && $model->isDraft()) {
            $model->promoteFromStored();
        }

        return ($result instanceof ValidationError) ? $result : true;
    }

    /**
     * The posted autosave value after a type-aware first pass:
     * wp_kses_post for a field the model declares html or an
     * email's body, wp_strip_all_tags for one it declares
     * plaintext or leaves undeclared (sanitizeField() strips tags
     * and nothing else for both, and it keeps a bare "<" and
     * percent signs that sanitize_textarea_field would not),
     * sanitize_textarea_field for everything else. An email's body
     * is then held against the stored one (EmailBody::clean()), so
     * the value this answers is the one the record will hold, with
     * the bytes of every block the person left alone. The model's
     * sanitizeField() narrows further inside runSaveSequence() and
     * is idempotent over this pass. Null when no value was posted.
     * Read through the dispatch trait's helpers, like every other
     * request value.
     */
    protected static function postedFieldValue(AbstractModel $model, string $field): mixed
    {
        if (!self::hasPosted('value')) {
            return null;
        }

        if ($model->isEmailBodyField($field)) {
            return EmailBody::clean(self::optionalHtml('value'), $model->storedText($field));
        }

        if ($model->isHtmlField($field)) {
            return self::optionalHtml('value');
        }

        if ($model->isPlaintextField($field) || $model->isUndeclaredField($field)) {
            return self::optionalPlain('value');
        }

        return self::optionalTextarea('value');
    }

    /**
     * Reject a field the model does not declare editable.
     *
     * The field name arrives in the request, so without this
     * every real column on the model is writable through the
     * autosave endpoints, around the services that own
     * validation and activity logging.
     *
     * The message is deliberately distinct from a validation
     * failure: a field missing from editableFields() is a gap
     * in the declaration, not bad input. The rejected class and
     * field go to Log::debug so the gap is findable under
     * WP_DEBUG rather than surfacing later as a field that
     * silently stopped saving. No request value is logged.
     */
    protected static function assertFieldEditable(
        object $model,
        string $field
    ): void {
        if ($model instanceof AbstractModel && $model->isFieldEditable($field)) {
            return;
        }

        Log::debug(sprintf(
            '[TSSG autosave] %s does not declare "%s" as editable.',
            get_class($model),
            $field
        ));

        static::throwFromValidationError(
            ValidationError::system($field, 'This field is not editable here.')
        );
    }

    protected static function throwFromValidationError(
        ValidationError $err,
        int $statusCode = 400
    ): never {
        throw new AjaxException(
            $err->message,
            $statusCode,
            $err->toArray()
        );
    }

    /**
     * Errors not tied to a specific field. Produces
     * field='__global' so the JS layer renders at the
     * page level, not next to an input.
     */
    protected static function throwGlobal(
        string $message,
        int $statusCode = 400
    ): never {
        static::throwFromValidationError(
            ValidationError::system('__global', $message),
            $statusCode
        );
    }

    protected static function mergeWarning(
        array $payload,
        true|ValidationError $result
    ): array {
        if ($result instanceof ValidationError && $result->isWarning()) {
            $payload['warning'] = $result->toArray();
        }
        return $payload;
    }
}
