<?php
// src/Utils/Validation/ValidationError.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * ValidationError — a typed, serializable error object.
 *
 * Created by validate{Field}() methods on models.
 * Returned directly up to ModelSaveHandler.
 * Serialized to JSON for JS consumption.
 * Consumed by Blade components for SSR display.
 *
 * Never stored on the model — created, used, discarded.
 *
 * Types:
 *   'validation' — field value failed a rule (most common)
 *   'system'     — unexpected internal failure (db error, etc.)
 *   'network'    — AJAX/transport failure (set JS-side only)
 *
 * Levels:
 *   'error'   — blocks save, must be corrected
 *   'warning' — save proceeds, user is informed
 *   'info'    — informational only, no action needed
 */
final class ValidationError
{
    public function __construct(
        public readonly string $field,
        public readonly string $message,
        public readonly string $type  = 'validation',
        public readonly string $level = 'error',
    ) {}

    // ── Factory methods ────────────────────────────────────────────────────

    /**
     * Standard validation failure — field value did not pass a rule.
     * This is the one you'll use 95% of the time.
     *
     * @param string $field   Field name (e.g. 'email')
     * @param string $message Human-readable error (e.g. 'Enter a valid email address')
     * @param string $level   'error' | 'warning' | 'info'
     */
    public static function validation(
        string $field,
        string $message,
        string $level = 'error'
    ): self {
        return new self(
            field:   $field,
            message: $message,
            type:    'validation',
            level:   $level,
        );
    }

    /**
     * System-level failure — something broke internally (not the user's fault).
     * Use when a save fails at the DB layer, a repo throws, etc.
     *
     * @param string $field   Field that was being processed
     * @param string $message Error description (can be generic for production)
     */
    public static function system(
        string $field,
        string $message = 'An unexpected error occurred. Please try again.'
    ): self {
        return new self(
            field:   $field,
            message: $message,
            type:    'system',
            level:   'error',
        );
    }

    /**
     * Warning — value is saved but user should be made aware.
     * e.g. "Phone number looks unusual — saved anyway."
     *
     * @param string $field
     * @param string $message
     */
    public static function warning(
        string $field,
        string $message
    ): self {
        return new self(
            field:   $field,
            message: $message,
            type:    'validation',
            level:   'warning',
        );
    }

    // ── Serialization ──────────────────────────────────────────────────────

    /**
     * Serialize to array for wp_send_json_error() / wp_send_json_success().
     * Shape mirrors what JS ValidationError expects on the frontend.
     *
     * {
     *   "field":   "email",
     *   "message": "Enter a valid email address.",
     *   "type":    "validation",
     *   "level":   "error"
     * }
     */
    public function toArray(): array
    {
        return [
            'field'   => $this->field,
            'message' => $this->message,
            'type'    => $this->type,
            'level'   => $this->level,
        ];
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /** True if this error should block a save from proceeding */
    public function blocksSave(): bool
    {
        return $this->level === 'error';
    }

    /** True if level is warning (save proceeds, user is informed) */
    public function isWarning(): bool
    {
        return $this->level === 'warning';
    }
}
