<?php
// src/Model/AbstractModel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\ImportExport\Move\ImportLinks;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\MessageQueueRepository;
use TSSG\Works\Service\CalendarReconciler;
use TSSG\Works\Service\HasCalendarEntries;
use TSSG\Works\Service\HasScheduledMessages;
use TSSG\Works\Service\HasSmsConsent;
use TSSG\Works\Service\ScheduleReconciler;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\EmailBody;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Utils\Crypt;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Crm\Model\AbstractClient;


/**
 * Core abstract model for all CRM entities.
 *
 * Provides:
 *   - Magic property access via $attributes bag
 *   - Dirty checking (isDirty / isDirtyField)
 *   - Auto create/update via save() with afterSave hook
 *   - Repository auto-wiring with static cache
 *   - Declarative field sanitization via fieldTypes()
 *   - Declarative field validation via fieldConstraints()
 *   - Shared helpers: public tokens, admin name resolution,
 *     client name resolution, text truncation, status labels
 *   - Schedule reconciliation for HasScheduledMessages
 *   - Calendar reconciliation for HasCalendarEntries
 *   - SMS consent transitions for HasSmsConsent
 *   - Lifecycle hooks: delete() cancels queued messages and
 *     forgets calendar entries, restore() reconciles both,
 *     restoreById() goes through restore(), forceDelete()
 *     removes files and queued rows, then the calendar entries
 *     of the record and of the children its delete cascades to,
 *     and re-declares the children it leaves with a NULL key,
 *     and takes the record's name out of a move's record of it
 */
abstract class AbstractModel
{
    protected static string $uploadDir = 'general';

    /**
     * The calendar-entry column that holds this record's id on
     * other subjects' rows, so a hard delete forgets those too.
     * It covers the database cascades PHP never sees: a visit or
     * task dies with its job (fk_service_visit_job, fk_task_job),
     * a meeting with its client (fk_meeting_client). The subjects a
     * SET NULL key leaves behind (a job's meetings, a client's jobs)
     * are re-declared instead. Null for a model no calendar row
     * points at.
     */
    protected static ?string $calendarParentColumn = null;

    /** Seconds promoteFromStored()'s lock may be held, and may be waited for. */
    private const PROMOTE_LOCK_TTL  = 30;
    private const PROMOTE_LOCK_WAIT = 5;

    protected array $attributes = [];
    protected array $original   = [];
    private static array $repos = [];

    /**
     * Records inserted inside the innermost holdingReconciles()
     * scope, whose reminder and calendar reconciles wait for the
     * caller; null outside any scope.
     *
     * @var AbstractModel[]|null
     */
    private static ?array $heldReconciles = null;

    public function __construct(int|array $data = [])
    {
        $this->load($data);
    }

    // -- Magic access

    public function __get(string $key)
    {
        return $this->attributes[$key] ?? null;
    }

    public function __set(string $key, $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function __isset(string $key): bool
    {
        return isset($this->attributes[$key]);
    }

    // -- Data

    public function toArray(): array
    {
        return $this->attributes;
    }

    /**
     * Columns excluded from persistence. Override in models
     * with MySQL GENERATED or virtual attributes.
     */
    public static function persistExclude(): array
    {
        return [];
    }

    /**
     * Fields the field-level autosave endpoints may write on
     * this model. Default deny: a field absent from the list
     * is rejected before sanitization, so a request cannot
     * name an arbitrary column.
     *
     * Third declarative map alongside fieldTypes() and
     * fieldConstraints(). Anything a dedicated action handler
     * or a service owns -- totals, tokens, timestamps,
     * attribution -- stays off, because those paths carry the
     * activity logging this one does not.
     */
    protected function editableFields(): array
    {
        return [];
    }

    /**
     * Whether the autosave path may write this field.
     */
    public function isFieldEditable(string $field): bool
    {
        return in_array($field, $this->editableFields(), true);
    }

    public function isDirty(): bool
    {
        return $this->attributes !== $this->original;
    }

    /**
     * Whether a specific field changed since last load/save.
     */
    public function isDirtyField(string $field): bool
    {
        return ($this->attributes[$field] ?? null)
            !== ($this->original[$field] ?? null);
    }

    /**
     * Of a row of column values ready to persist, the ones an UPDATE
     * writes: those that moved since the record was loaded or last
     * saved, and any the loaded row never carried or toArray() made
     * up. A column that did not move stays out of the statement, so
     * a save cannot put back a value another request changed after
     * this one read the row (AUTOSAVE.md, Two saves at once).
     */
    public function changedColumns(array $data): array
    {
        $changed = [];

        foreach ($data as $column => $value) {
            if (!array_key_exists($column, $this->original)
                || !array_key_exists($column, $this->attributes)
                || $this->attributes[$column] !== $this->original[$column]
            ) {
                $changed[$column] = $value;
            }
        }

        return $changed;
    }

    /**
     * Whether the field already holds this sanitized value, so
     * writing it would change nothing.
     *
     * Rows arrive as raw strings ('150.00', '1') while numeric
     * sanitizers return typed values (150.0, 1), so a strict
     * compare reports every save as a change. A loose == goes too
     * far the other way and treats null and 0 as equal. Empty
     * string and null are the same here. A value its sanitizer
     * typed as a number compares by value; anything else, text
     * that happens to look numeric included ('0042' is not '42'),
     * compares as a string.
     */
    public function holdsValue(string $field, mixed $value): bool
    {
        $stored = $this->attributes[$field] ?? null;
        $stored = $stored === '' ? null : $stored;
        $value  = $value === '' ? null : $value;

        if ($stored === null || $value === null) {
            return $stored === $value;
        }

        if ((is_int($value) || is_float($value)) && is_numeric($stored)) {
            return (float) $stored === (float) $value;
        }

        return (string) $stored === (string) $value;
    }

    public function isDraft(): bool
    {
        return (bool) ($this->attributes['draft'] ?? false);
    }
    
    public function isDeleted(): bool
    {
        $val = $this->attributes['deleted_at'] ?? null;
        return $val !== null && $val !== '0000-00-00 00:00:00';
    }

    /**
     * Whether this draft is one somebody is meant to come back to,
     * so the daily cleanup of abandoned drafts passes it over. No
     * draft is by default: one left unfinished for a day is an
     * abandoned form. A model answers true for a draft that waits on
     * purpose (Books' copy of a repeat held for review, an expense
     * the assistant drafted), which until pass 5 of the security
     * review was deleted with the abandoned ones a day after it was
     * made, and the bill it stood for never existed.
     */
    public function isKeptDraft(): bool
    {
        return false;
    }

    /**
     * Minimum viable data check for draft promotion.
     * Override in concrete models with model-specific rules.
     * Returns false means the record stays a draft.
     *
     * Presence check only, not validation. Validation runs
     * per-field on autosave, independently of draft status.
     */
    protected function meetsMinimumCriteria(): bool
    {
        return false;
    }

    /**
     * Load model from ID (queries repo) or raw row array.
     */
    protected function load(int|array $data): bool
    {
        $row = null;

        if (is_int($data)) {
            $row = $this->repo()?->findRaw($data);
        } elseif (is_array($data)) {
            $row = $data;
        }

        if (!$row) {
            $this->attributes = [];
            $this->original   = [];
            return false;
        }

        $this->attributes = $row;
        $this->original   = $row;

        return true;
    }

    // =========================================================
    //  Validation
    // =========================================================

    /**
     * Dispatches to validate{Field}() if it exists, then
     * falls through to declarative fieldConstraints(), then
     * passes (no validator = valid).
     *
     * @return true|ValidationError
     */
    public function validateField(string $key, mixed $value): true|ValidationError
    {
        $method = 'validate' . str_replace('_', '', ucwords($key, '_'));

        if (method_exists($this, $method)) {
            return $this->$method($value);
        }

        $constraints = $this->fieldConstraints();
        if (isset($constraints[$key])) {
            return $this->validateByConstraints($key, $value, $constraints[$key]);
        }

        return true;
    }

    /**
     * Declarative validation rules per field. Override in
     * concrete models. Supported keys:
     *
     *   'required'     => true
     *   'max_length'   => int
     *   'min_value'    => float
     *   'max_value'    => float
     *   'date'         => true
     *   'in'           => callable returning allowed values
     *   'message'      => string (generic override)
     *   '*_message'    => string (per-rule override)
     */
    protected function fieldConstraints(): array
    {
        return [];
    }

    /**
     * Apply declarative constraint rules to a field value.
     */
    protected function validateByConstraints(
        string $field,
        mixed $value,
        array $rules
    ): true|ValidationError {
        $empty = $value === null || trim((string) $value) === '';

        if ($empty) {
            if (!empty($rules['required'])) {
                return ValidationError::validation(
                    field: $field,
                    message: $rules['required_message']
                        ?? ucfirst(str_replace('_', ' ', $field)) . ' is required.',
                );
            }
            return true;
        }

        if (isset($rules['max_length'])) {
            $max = (int) $rules['max_length'];
            if (mb_strlen((string) $value, 'UTF-8') > $max) {
                return ValidationError::validation(
                    field: $field,
                    message: $rules['max_length_message']
                        ?? ucfirst(str_replace('_', ' ', $field))
                        . ' may not exceed ' . number_format($max) . ' characters.',
                );
            }
        }

        if (isset($rules['min_value']) || isset($rules['max_value'])) {
            $num = (float) $value;
            $min = $rules['min_value'] ?? null;
            $max = $rules['max_value'] ?? null;

            if (($min !== null && $num < $min) || ($max !== null && $num > $max)) {
                return ValidationError::validation(
                    field: $field,
                    message: $rules['range_message']
                        ?? ucfirst(str_replace('_', ' ', $field)) . ' is out of range.',
                );
            }
        }

        if (!empty($rules['date'])) {
            if (strtotime((string) $value) === false) {
                return ValidationError::validation(
                    field: $field,
                    message: $rules['date_message']
                        ?? 'Please enter a valid date.',
                );
            }
        }

        if (isset($rules['in'])) {
            $allowed = is_callable($rules['in'])
                ? ($rules['in'])()
                : (array) $rules['in'];

            if (!in_array($value, $allowed, true)) {
                return ValidationError::validation(
                    field: $field,
                    message: $rules['in_message']
                        ?? 'Please select a valid option.',
                );
            }
        }

        return true;
    }

    // =========================================================
    //  Sanitization
    // =========================================================

    /**
     * Sanitize a field value before storage.
     *
     * Priority: specific sanitize{Field}() override, then
     * declarative fieldTypes() map, then the _id foreign-key
     * convention, then type-sniff default.
     */
    public function sanitizeField(string $key, mixed $value): mixed
    {
        $method = $this->fieldSanitizerMethod($key);

        if (method_exists($this, $method)) {
            return $this->$method($value);
        }

        $types = $this->fieldTypes();
        if (isset($types[$key])) {
            return $types[$key] === 'email_body'
                ? $this->sanitizeAsEmailBody($key, $value)
                : $this->sanitizeByType($types[$key], $value);
        }

        // Undeclared foreign keys resolve as fk so a cleared picker
        // stores NULL. The string default would store '', which an
        // unsigned column coerces to 0, and every _id column carries
        // a foreign key that rejects it. An _id column holding a
        // string declares its own type in fieldTypes() above.
        if (str_ends_with($key, '_id')) {
            return $this->sanitizeAsFk($value);
        }

        return match (true) {
            $value === null  => null,
            is_bool($value)  => (int) $value,
            is_int($value)   => $value,
            is_float($value) => $value,
            default          => wp_strip_all_tags(trim((string) $value)),
        };
    }

    /** Whether fieldTypes() declares $key as html (rich text). */
    public function isHtmlField(string $key): bool
    {
        return ($this->fieldTypes()[$key] ?? '') === 'html';
    }

    /**
     * Whether fieldTypes() declares $key as an email's body, which
     * is cleaned against the body the record already holds
     * (EmailBody::clean()) wherever it is read or assigned.
     */
    public function isEmailBodyField(string $key): bool
    {
        return ($this->fieldTypes()[$key] ?? '') === 'email_body';
    }

    /** The field as the record was loaded or last saved, '' for none. */
    public function storedText(string $key): string
    {
        $stored = $this->original[$key] ?? '';

        return is_scalar($stored) ? (string) $stored : '';
    }

    /** Whether fieldTypes() declares $key as plaintext (multi-line, tags stripped). */
    public function isPlaintextField(string $key): bool
    {
        return ($this->fieldTypes()[$key] ?? '') === 'plaintext';
    }

    /**
     * Whether sanitizeField() has neither a sanitize{Field}()
     * override nor a fieldTypes() entry for $key, so the value
     * reaches its wp_strip_all_tags() default (or the _id rule).
     */
    public function isUndeclaredField(string $key): bool
    {
        return !method_exists($this, $this->fieldSanitizerMethod($key))
            && !isset($this->fieldTypes()[$key]);
    }

    /** Name of the per-field override sanitizeField() looks for. */
    private function fieldSanitizerMethod(string $key): string
    {
        return 'sanitize' . str_replace('_', '', ucwords($key, '_'));
    }

    /**
     * Declarative field-type map. Override in concrete models.
     *
     * Supported types: money, bool, nullable_bool, date,
     * text, plaintext, html, currency_code, fk, positive_int,
     * count, email. And email_body, which sanitizeField() answers
     * itself, since cleaning one needs the field's stored value.
     */
    protected function fieldTypes(): array
    {
        return [];
    }

    /**
     * Route a value through the type-specific sanitizer.
     */
    protected function sanitizeByType(string $type, mixed $value): mixed
    {
        return match ($type) {
            'money'         => $this->sanitizeAsMoney($value),
            'bool'          => $value ? 1 : 0,
            'nullable_bool' => ($value === null || $value === '')
                                   ? null : ($value ? 1 : 0),
            'date'          => $this->sanitizeAsDate($value),
            'text'          => $this->sanitizeAsText($value),
            'plaintext'     => $this->sanitizeAsPlaintext($value),
            'html'          => $this->sanitizeAsHtml($value),
            'currency_code' => $this->sanitizeAsCurrencyCode($value),
            'fk'            => $this->sanitizeAsFk($value),
            'positive_int'  => $this->sanitizeAsPositiveInt($value),
            'count'         => max(0, (int) ($value ?? 0)),
            'email'         => $this->sanitizeAsEmail($value),
            default         => wp_strip_all_tags(trim((string) $value)),
        };
    }

    // -- Type sanitizers

    /**
     * Strip currency formatting and round to 2 decimals.
     */
    protected function sanitizeAsMoney(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return FormatUtils::parseAmount($value);
    }

    protected function sanitizeAsDate(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return ($v === '' || strtotime($v) === false) ? null : $v;
    }

    /**
     * Single-line text via sanitize_text_field.
     */
    protected function sanitizeAsText(mixed $value): ?string
    {
        $v = trim(sanitize_text_field((string) ($value ?? '')));
        return $v === '' ? null : $v;
    }

    /**
     * Multi-line plain text, all tags stripped.
     */
    protected function sanitizeAsPlaintext(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return $v === '' ? null : wp_strip_all_tags($v);
    }

    /**
     * Rich text preserving safe HTML subset.
     */
    protected function sanitizeAsHtml(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return $v === '' ? null : wp_kses_post($v);
    }

    /**
     * An email's body: markup, cleaned block by block against the
     * body stored now, so a save changes no more than the person
     * changed (EmailBody::clean()).
     */
    protected function sanitizeAsEmailBody(string $key, mixed $value): ?string
    {
        $v = EmailBody::clean((string) ($value ?? ''), $this->storedText($key));

        return $v === '' ? null : $v;
    }

    protected function sanitizeAsCurrencyCode(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return $v === '' ? null : strtoupper($v);
    }

    /**
     * Foreign key: positive int or null.
     */
    protected function sanitizeAsFk(mixed $value): ?int
    {
        $v = (int) ($value ?? 0);
        return $v > 0 ? $v : null;
    }

    /**
     * Positive integer or null. For day counts, reminder
     * intervals, and similar optional numeric fields.
     */
    protected function sanitizeAsPositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $v = (int) $value;
        return $v > 0 ? $v : null;
    }

    protected function sanitizeAsEmail(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return $v === '' ? null : sanitize_email($v);
    }

    // =========================================================
    //  Shared display helpers
    // =========================================================

    /**
     * Status label resolved from statuses() when the model
     * defines that method. Falls back to ucfirst of raw value.
     */
    public function statusLabel(): string
    {
        if (method_exists(static::class, 'statuses')) {
            return static::statuses()[$this->status]
                ?? ucfirst((string) ($this->status ?? ''));
        }

        return ucfirst((string) ($this->status ?? ''));
    }

    /**
     * Display-safe title with fallback label. Override
     * displayTitleField() for models whose primary field
     * is not 'title' (e.g. Preset uses 'name').
     */
    public function displayTitle(): string
    {
        $field = $this->displayTitleField();
        $value = trim((string) ($this->$field ?? ''));
        return $value !== '' ? $value : ('Untitled ' . $this->modelLabel());
    }

    /**
     * The attribute used as the display title.
     * Override for models whose primary field differs.
     */
    protected function displayTitleField(): string
    {
        return 'title';
    }

    /**
     * Human label for this model type. Used in displayTitle
     * fallback and generateDefaultTitle. Override in STI
     * models to return typeLabel() for dynamic labels.
     */
    public function modelLabel(): string
    {
        $class = (new \ReflectionClass(static::class))->getShortName();
        // Strip "Abstract" prefix for cleaner labels
        $label = preg_replace('/^Abstract/', '', $class);
        // CamelCase to words
        return trim(preg_replace('/([a-z])([A-Z])/', '$1 $2', $label));
    }

    /**
     * Resolve a client's display name from a client_id FK.
     * Safe to call on any model that stores client_id.
     */
    public function clientName(): string
    {
        if (!$this->client_id) {
            return '';
        }

        $client = AbstractClient::resolveById((int) $this->client_id);
        return $client ? ((string) ($client->title ?? '')) : '';
    }

    /**
     * Resolve an admin user's display name. Uses the CRM
     * UserSettings override with WP fallback.
     */
    protected function resolveAdminName(?int $userId): string
    {
        if (!$userId) {
            return '';
        }

        return UserSettings::displayName($userId);
    }

    /**
     * Truncate text with ellipsis for list column display.
     */
    protected function truncateText(string $text, int $length = 80): string
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) <= $length) {
            return $text;
        }

        return mb_substr($text, 0, $length) . '...';
    }

    // =========================================================
    //  Public token
    // =========================================================

    /**
     * Generate a cryptographically random public token.
     * Returns the token string; caller stores it on the
     * appropriate attribute.
     */
    public function generatePublicToken(): string
    {
        return Crypt::urlToken();
    }

    // =========================================================
    //  File management
    // =========================================================

    public function files(): array
    {
        if (!$this->id) {
            return [];
        }

        return File::forModel(static::class, $this->id);
    }

    public function hasFiles(): bool
    {
        return !empty($this->files());
    }

    /**
     * Whether this record already holds the content a preset would
     * create. Drives the apply-preset bar's retirement. Models that
     * support presets (proposals, invoices, jobs) override this; the
     * default is false so records without a preset concept never
     * suppress the bar on content grounds.
     */
    public function hasPresetableContent(): bool
    {
        return false;
    }

    public function attachFile(int $attachmentId): ?File
    {
        $attachment = get_post($attachmentId);

        if (!$attachment) {
            return null;
        }

        $attachedPath = get_attached_file($attachmentId);
        $extension    = $attachedPath ? pathinfo($attachedPath, PATHINFO_EXTENSION) : '';
        $title        = get_the_title($attachmentId);

        $file = new File();
        $file->attachable_type = static::class;
        $file->attachable_id   = $this->id;
        $file->attachment_id   = $attachmentId;
        $file->file_name       = $title !== ''
            ? $title . ($extension ? '.' . $extension : '')
            : basename($attachment->guid);
        $file->file_url        = wp_get_attachment_url($attachmentId);
        $file->file_type       = get_post_mime_type($attachmentId);
        $file->file_size       = $attachedPath ? filesize($attachedPath) : 0;
        $file->uploaded_by     = get_current_user_id();
        $file->upload_dir      = static::$uploadDir;
        $file->access_token    = $this->generatePublicToken();

        return $file->save() ? $file : null;
    }

    /**
     * Soft-delete one of this record's files, matched on the class
     * attachFile() stamps as well as the id: FileActionHandler
     * derives the tier from the posted model_class, so matching the
     * id alone let one model's request detach another model's file
     * with the same id.
     */
    public function detachFile(int $fileId): bool
    {
        $file = File::find($fileId);

        if (!$file
            || (int) $file->attachable_id !== (int) $this->id
            || (string) $file->attachable_type !== static::class
        ) {
            return false;
        }

        return $file->delete();
    }
    
    /**
     * Reverse detachFile while the file is still soft-deleted,
     * before the cleanup task purges the attachment.
     */
    public function reattachFile(int $fileId): bool
    {
        $file = File::find($fileId);

        if (!$file
            || (int) $file->attachable_id !== (int) $this->id
            || (string) $file->attachable_type !== static::class
        ) {
            return false;
        }

        return $file->restore();
    }

    // =========================================================
    //  Auto fields
    // =========================================================

    protected function setAutoFields(): void
    {
        if (!$this->id) {
            $this->created_at = current_time('mysql');
        }
        $this->updated_at = current_time('mysql');
    }

    // =========================================================
    //  CRUD
    // =========================================================

    /**
     * Soft delete, cancelling anything still queued against the
     * record. Left in place, a trashed record's reminders would
     * still go out: the worker's existence check passes, because
     * find() returns trashed rows. The cancelled rows carry
     * MessageQueue::CANCEL_SUPERSEDED, so a restore revives them:
     * the reconciler's own rows through ScheduleReconciler::
     * reconcile(), and the rows written directly (a testimonial or
     * survey request, a campaign send, an import welcome) through
     * MessageQueueRepository::reviveCascadeCancelled().
     *
     * The record's own calendar entries go with it, each uid
     * keeping its highest SEQUENCE as a floor, so the restore's
     * rows continue it (CalendarReconciler::forget()). Its children
     * keep theirs: the calendar's read query hides a row whose
     * job or client is in the trash, and a restore needs nothing
     * re-declared for them.
     *
     * softDelete() reports true on a row that was already in the
     * trash; the cancel and the forget are then no-ops.
     */
    /**
     * Why this record may not be deleted, as the sentence the person
     * reads, or null when it may (LISTS.md, Bulk Actions Bar). The list
     * handler answers with it before a delete; a model that refuses
     * checks it in its own delete() too.
     */
    public function deleteRefusal(): ?string
    {
        return null;
    }

    /**
     * Why the generic autosave may not change this record as it stands,
     * as the sentence the person reads, or null when it may
     * (ModelSaveHandler asks it before it reads the field). A record
     * whose page draws it read-only answers here, so a save aimed at
     * it by id is refused as its page is: Books' archived accounts,
     * vendors, bank accounts, tax agencies and rates (security pass 5,
     * R2 K5, R3 N7).
     */
    public function fieldSaveRefusal(): ?string
    {
        return null;
    }

    public function delete(): bool
    {
        $deleted = $this->repo()?->softDelete($this->id) ?? false;

        if ($deleted) {
            $this->cascadeCancelQueued();

            if ($this instanceof HasCalendarEntries) {
                CalendarReconciler::forget(static::class, [(int) $this->id]);
            }
        }

        return $deleted;
    }

    /**
     * Bring a soft-deleted record back. Every restore path lands
     * here, restoreById() included, so a subclass that has to do
     * more on restore overrides this one method.
     *
     * False, with nothing else done, when the repository changed
     * no row. On success the instance stops reading as trashed
     * without turning dirty, the queued rows delete() cancelled
     * that no schedule declares are put back (any model can be a
     * queue subject, a campaign or a client among them), and its
     * message schedules and calendar entries are reconciled.
     * Neither reconcile compares fingerprints as save() does:
     * delete() cancelled the queued rows and forgot the calendar
     * ones, so nothing the record declares changed, yet both still
     * have to converge.
     */
    public function restore(): bool
    {
        if (!($this->repo()?->restore((int) $this->id) ?? false)) {
            return false;
        }

        $this->attributes['deleted_at'] = null;
        $this->original['deleted_at']   = null;

        (new MessageQueueRepository())->reviveCascadeCancelled(
            static::class,
            (int) $this->id,
            current_time('Y-m-d')
        );

        if ($this instanceof HasScheduledMessages) {
            try {
                ScheduleReconciler::reconcile($this);
            } catch (\Throwable $e) {
                Log::debug('[ScheduleReconciler] ' . $e->getMessage());
            }
        }

        if ($this instanceof HasCalendarEntries) {
            CalendarReconciler::reconcileOrRetry($this);
        }

        return true;
    }

    /**
     * Restore a soft-deleted record by ID (static), for callers
     * holding only the id of a trashed row.
     *
     * findAny() includes trashed rows and hydrates the concrete
     * subclass, so the instance restore() and any override of it
     * run here too.
     */
    public static function restoreById(int $id): bool
    {
        return static::findAny($id)?->restore() ?? false;
    }

    /**
     * Hard delete. Files and queued messages are dealt with while
     * the row still exists; the calendar entries only once the
     * delete has gone through, so a refused delete leaves the
     * record on the calendar. A record a move brought in then loses
     * its name in the record of that move and keeps its key there, so
     * no name outlives the record and the row is not brought in
     * again unasked (MOVE.md, The record).
     */
    public function forceDelete(): bool
    {
        $this->cascadeDeleteFiles();
        $this->cascadeCancelQueued();

        $deleted = $this->repo()?->hardDelete($this->id) ?? false;

        if ($deleted) {
            $this->cascadeForgetCalendar();
            ImportLinks::forget(static::class, (int) $this->id);
        }

        return $deleted;
    }

    /**
     * Cancel anything still queued against this record before the
     * row disappears: the pending rows, and the failed ones still
     * under their retry ceiling, which the worker would otherwise
     * send on its next attempt (it loads a trashed subject, and the
     * gates do not read deleted_at). The worker's subject-existence
     * check would eventually catch a gone record's rows, but only on
     * its next pass and only after logging the row as cancelled for
     * a record nobody can look up any more.
     *
     * Matching is on the stored subject_model, which MessageQueue
     * writes as the concrete class name, so a model that is never
     * a queue subject simply matches nothing. The rows carry the
     * schedule's own cancel stamp (MessageQueue::CANCEL_SUPERSEDED),
     * so should the record come back, restore() revives them: its
     * reconcile the rows a schedule declares, and
     * reviveCascadeCancelled() the unmanaged rows still due.
     */
    protected function cascadeCancelQueued(): void
    {
        if (!$this->id) {
            return;
        }

        $queue = new MessageQueueRepository();

        $queue->cancelForSubject(static::class, (int) $this->id, MessageQueue::CANCEL_SUPERSEDED);
        $queue->cancelRetryableForSubject(static::class, (int) $this->id, MessageQueue::CANCEL_SUPERSEDED);
    }

    /**
     * Forget the calendar entries of a record that is gone for
     * good, and those of the children its foreign keys took with
     * it ($calendarParentColumn). The database cascade removes a
     * job's visits and tasks, or a client's meetings, without a
     * line of PHP running for them, so nothing else would. The
     * daily orphan sweep catches anything this misses.
     *
     * The children a SET NULL key keeps (a job's meetings, and a
     * client's jobs with their visits, tasks and projects) are
     * re-declared, so their rows drop the id of a parent that is
     * gone rather than wait for the daily re-declare to find them
     * and count the change as drift.
     */
    protected function cascadeForgetCalendar(): void
    {
        if (!$this->id) {
            return;
        }

        if ($this instanceof HasCalendarEntries) {
            CalendarReconciler::forget(static::class, [(int) $this->id], true);
        }

        if (static::$calendarParentColumn !== null) {
            CalendarReconciler::forgetChildren(static::$calendarParentColumn, (int) $this->id);
            CalendarReconciler::redeclareSurvivors(static::$calendarParentColumn, (int) $this->id);
        }
    }

    protected function cascadeDeleteFiles(): void
    {
        if (!$this->id) {
            return;
        }

        foreach ($this->files() as $file) {
            $file->deleteWithAttachment();
        }
    }

    public function save(): bool
    {
        $wasDraft = $this->isDraft();
        $isNew    = !$this->id;

        if ($wasDraft && $this->meetsMinimumCriteria()) {
            $this->attributes['draft'] = 0;
        }

        // Pre-save schedule fingerprint for change detection
        $beforeFingerprint = null;
        if ($this instanceof HasScheduledMessages && $this->id) {
            $beforeFingerprint = $this->scheduleFingerprintBefore();
        }

        // And the calendar's, the same way
        $beforeCalendar = null;
        if ($this instanceof HasCalendarEntries && $this->id) {
            $beforeCalendar = $this->calendarFingerprintBefore();
        }

        $this->setAutoFields();

        // SMS consent moves inside this write, not a second one.
        // original still holds the row as loaded, so this is the
        // last point at which the old number can be compared with
        // the new one; the assignment below overwrites it and a
        // hook in afterSave() would compare a value with itself.
        $consentEvents = $this instanceof HasSmsConsent
            ? $this->applySmsConsentOnSave()
            : [];

        $repo = $this->repo();
        if (!$repo) {
            return false;
        }

        if ($this->id) {
            $saved = $repo->update($this);

            if ($saved && $wasDraft && !$this->isDraft()) {
                do_action('tssg_draft_promoted', $this);
            }
        } else {
            $saved = $repo->create($this);

            if ($saved) {
                $this->afterCreate();
            }
        }

        if (!$saved) {
            return false;
        }

        $this->original = $this->attributes;

        // Evidence only once the row is on disk. A ledger entry
        // for a save that failed asserts something that never
        // happened, and the ledger is never purged.
        if ($consentEvents !== []) {
            $this->flushSmsConsentEvents($consentEvents);
        }

        if ($isNew && self::$heldReconciles !== null) {
            self::$heldReconciles[] = $this;
        } else {
            $this->reconcileAfterSave($beforeFingerprint, $beforeCalendar, $isNew);
        }

        $this->afterSave();

        return true;
    }

    /**
     * Converge the record's queued messages and calendar rows on
     * what it now declares, each only when its fingerprint moved
     * (or there was none before, an insert). A record just inserted
     * holds no calendar rows, so the calendar reconcile reads none
     * back ($isNew).
     */
    private function reconcileAfterSave(?string $beforeFingerprint, ?string $beforeCalendar, bool $isNew): void
    {
        if ($this instanceof HasScheduledMessages) {
            $afterFingerprint = $this->scheduleFingerprint();
            if ($beforeFingerprint === null || $beforeFingerprint !== $afterFingerprint) {
                try {
                    ScheduleReconciler::reconcile($this);
                } catch (\Throwable $e) {
                    Log::debug('[ScheduleReconciler] ' . $e->getMessage());
                }
            }
        }

        // reconcileOrRetry() never throws: a write that fails puts
        // the record on the retry list ReconcileCalendar drains.
        if ($this instanceof HasCalendarEntries
            && ($beforeCalendar === null || $beforeCalendar !== $this->calendarFingerprint())
        ) {
            CalendarReconciler::reconcileOrRetry($this, $isNew);
        }
    }

    /**
     * Run $write with the reminder and calendar reconciles of every
     * record it inserts held back, and return those records, for a
     * caller that inserts many rows under a lock and converges them
     * in batches once the lock is released (ServiceVisitService's
     * generator: ScheduleReconciler::reconcileMany() and
     * CalendarReconciler::reconcileNew()). An update inside the
     * scope reconciles as it always does. Scopes nest, each with its
     * own list. If $write throws, the records it had inserted are
     * reconciled one by one before the throw goes on, so none is
     * left without its reminders or rows.
     *
     * @return AbstractModel[]
     */
    public static function holdingReconciles(callable $write): array
    {
        $outer = self::$heldReconciles;
        self::$heldReconciles = [];

        try {
            $write();
            $held = self::$heldReconciles;
        } catch (\Throwable $e) {
            $held = self::$heldReconciles;
            self::$heldReconciles = $outer;

            foreach ($held as $model) {
                $model->reconcileAfterSave(null, null, true);
            }

            throw $e;
        } finally {
            self::$heldReconciles = $outer;
        }

        return $held;
    }

    /**
     * Promote a draft that now meets its minimum criteria, firing
     * the standard tssg_draft_promoted hook via save(). Returns
     * whether the record is active afterward: true when already
     * active or just promoted, false when still a draft short of
     * its criteria.
     *
     * Lets a caller that changed a related record (e.g. adding a
     * commercial client's primary contact) settle the parent's
     * draft state at that moment instead of waiting for its next
     * direct field save.
     */
    public function promoteIfReady(): bool
    {
        if (!$this->isDraft()) {
            return true;
        }

        if (!$this->meetsMinimumCriteria()) {
            return false;
        }

        $this->save();

        return !$this->isDraft();
    }

    /**
     * Promote a draft on what its row holds now, not on what this
     * object read before it saved. Two saves of one draft that
     * overlap each read the row without the other's field, so neither
     * finds the criteria met, though the row meets them once both
     * have landed; the record then stayed a draft and the cleanup
     * took it a day later (AUTOSAVE.md, Two saves at once).
     *
     * The row is read again and taken as this object's state. When
     * it is ready the promotion runs under a lock and from a second
     * read, so of two requests that arrive here together one
     * promotes, through save() and every hook a promotion fires, and
     * the other finds it done. True when the record is no longer a
     * draft.
     */
    public function promoteFromStored(): bool
    {
        if (!$this->isDraft() || !$this->id) {
            return !$this->isDraft();
        }

        if (!$this->reload() || !$this->isDraft()) {
            return !$this->isDraft();
        }
        if (!$this->meetsMinimumCriteria()) {
            return false;
        }

        $lock = 'tssg_works_promote_' . md5(static::class . ':' . (int) $this->id);
        if (!Lock::acquire($lock, self::PROMOTE_LOCK_TTL, self::PROMOTE_LOCK_WAIT)) {
            return false;
        }

        try {
            return $this->reload() && $this->promoteIfReady();
        } finally {
            Lock::release($lock);
        }
    }

    /** Take the row as stored for this object's state; false, and nothing changed, when it is gone. */
    private function reload(): bool
    {
        $row = static::repo()?->findRaw((int) $this->id);

        return is_array($row) && $this->load($row);
    }

    /**
     * Called once after a successful INSERT. Override in
     * traits or concrete models to seed related records.
     */
    protected function afterCreate(): void {}

    /**
     * Called after every successful save (create or update).
     * Used by traits like HasTitleOwnership to reset flags.
     */
    protected function afterSave(): void {}

    // =========================================================
    //  Static repo wrappers
    // =========================================================

    public static function find(int $id): ?self
    {
        return self::repo()?->find($id);
    }

    /**
     * Find by primary key without type scope, resolving the
     * correct subclass for shared (STI) tables. Mirrors find()
     * but does not constrain to the calling class's type, so
     * list-page operations can act on any subtype in the table.
     */
    public static function findAny(int $id): ?self
    {
        return self::repo()?->findAny($id);
    }

    public static function all(): array
    {
        return self::repo()?->all() ?? [];
    }

    /**
     * Find a record by id resolved to its correct subclass.
     * Concrete models inherit the plain find; STI parents
     * override, since their concrete repos type-scope find()
     * and cannot see sibling rows.
     */
    public static function resolveById(?int $id): ?self
    {
        return $id ? static::find($id) : null;
    }

    public static function repo(): ?AbstractRepository
    {
        try {
            $repoClass = static::repositoryClass();

            if (!class_exists($repoClass)) {
                Log::debug('[AbstractModel] Repo class missing: ' . $repoClass);
                return null;
            }

            if (!isset(self::$repos[$repoClass])) {
                self::$repos[$repoClass] = new $repoClass();
            }

            return self::$repos[$repoClass];
        } catch (\Throwable $e) {
            Log::debug('[AbstractModel] Repo instantiation failed: ' . $e->getMessage());
            return null;
        }
    }

    // =========================================================
    //  Filter metadata
    // =========================================================

    public static function getAvailableFilters(): array
    {
        return [];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return [];
    }

    abstract protected static function repositoryClass(): string;
}
