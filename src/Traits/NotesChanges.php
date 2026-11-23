<?php
// src/Traits/NotesChanges.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Traits;

defined('ABSPATH') || exit;

/**
 * What one save changes, noted before the write while original still
 * holds the row as loaded, for the afterSave() that logs and posts
 * once the row is on disk. It began as Books' Account model's
 * arrangement and serves every record whose edits are logged or
 * reposted, in any app: Books' documents, vendors and tax rates, and
 * the CRM's items. A save notes the fields of a given list it moves
 * with their old and new values, whether it promotes the draft, and
 * whether it is the insert, and afterSave() takes the notes once. A
 * value is compared the way holdsValue() compares, so a figure a
 * sanitizer typed ('84.20' read back as 84.2) is no change and a null
 * and an empty string are one value; no float is made on the way.
 */
trait NotesChanges
{
    /** @var array<string, array{0: mixed, 1: mixed}> field => the old and the new value */
    private array $notedChanges = [];

    private bool $notedPromotion = false;

    private bool $notedInsert = false;

    /**
     * Called from setAutoFields(): save() has already cleared the
     * draft flag when the row promotes, and original still holds the
     * row as loaded.
     *
     * @param list<string> $fields
     */
    protected function noteChanges(array $fields): void
    {
        $this->notedChanges   = [];
        $this->notedPromotion = false;

        if (!$this->id) {
            return;
        }

        $this->notedPromotion = $this->isDirtyField('draft') && !$this->isDraft();

        foreach ($fields as $field) {
            $old = $this->original[$field] ?? null;
            $new = $this->attributes[$field] ?? null;

            if (!self::sameValue($old, $new)) {
                $this->notedChanges[$field] = [$old, $new];
            }
        }
    }

    protected function afterCreate(): void
    {
        $this->notedInsert = true;
    }

    /**
     * The notes of the save that just landed, cleared for the next.
     *
     * @return array{insert: bool, promoted: bool, changes: array<string, array{0: mixed, 1: mixed}>}
     */
    protected function takeNotes(): array
    {
        $notes = [
            'insert'   => $this->notedInsert,
            'promoted' => $this->notedPromotion,
            'changes'  => $this->notedChanges,
        ];

        $this->notedInsert    = false;
        $this->notedPromotion = false;
        $this->notedChanges   = [];

        return $notes;
    }

    /**
     * The changed fields as the screens name them, for an Edited
     * description: the model's CHANGE_LABELS entry, else the column
     * humanized, so no column name reaches the activity log.
     *
     * @param array<string, array{0: mixed, 1: mixed}> $changes
     */
    protected function changedFieldLabels(array $changes): string
    {
        $labels = \defined(static::class . '::CHANGE_LABELS') ? (array) static::CHANGE_LABELS : [];
        $names  = [];

        foreach (array_keys($changes) as $field) {
            $names[] = $labels[$field]
                ?? ucfirst(str_replace('_', ' ', (string) preg_replace('/_(id|ref|cents)$/', '', (string) $field)));
        }

        return implode(', ', $names);
    }

    private static function sameValue(mixed $a, mixed $b): bool
    {
        $a = $a === '' ? null : $a;
        $b = $b === '' ? null : $b;

        if ($a === null || $b === null) {
            return $a === $b;
        }

        if (is_numeric($a) && is_numeric($b)) {
            return self::plainNumber((string) $a) === self::plainNumber((string) $b);
        }

        return (string) $a === (string) $b;
    }

    /** '84.20', '84.2' and '084.2' as one string. */
    private static function plainNumber(string $number): string
    {
        $negative = str_starts_with($number, '-');
        $number   = ltrim($number, '-+');

        if (str_contains($number, '.')) {
            $number = rtrim(rtrim($number, '0'), '.');
        }

        $number = ltrim($number, '0');
        if ($number === '' || $number[0] === '.') {
            $number = '0' . $number;
        }

        return ($negative && $number !== '0' ? '-' : '') . $number;
    }
}
