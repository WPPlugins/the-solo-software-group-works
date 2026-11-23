<?php
// src/Model/InboxItem.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Repository\InboxItemRepository;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Contracts\ScopesLists;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\FilterCollection;

/**
 * A receipt that arrived by the receipt inbox, the camera or the field
 * tier and waits to become an expense (modules/expenses.md 5). The
 * attachments are core files rows attached to the item; the
 * assistant's reading is stored as JSON for the person to accept, and
 * written once by the reader and again only by a person's Read now.
 * Never a draft; Trash from the worklist sets deleted_at and Ignore is
 * a status. A Servicer acts on the items they submitted and nobody
 * else's (RowScoped) and sees only those on the worklist
 * (ScopesLists); everyone at the core tier acts on every row. The
 * reading column carries the model's fields and, under notes, what
 * the inbox had to say about the delivery (an attachment it could not
 * read). The model ships in every edition; the worklist that reads it
 * is paid (round C).
 */
class InboxItem extends AbstractModel implements RowScoped, ScopesLists
{
    /** The private upload directory the receipts land in (ReceiptFiles). */
    public const UPLOAD_DIR = 'receipts';

    protected static string $uploadDir = self::UPLOAD_DIR;

    public const SOURCE_EMAIL  = 'email';
    public const SOURCE_CAMERA = 'camera';
    public const SOURCE_FIELD  = 'field';
    public const SOURCE_UPLOAD = 'upload';

    public const SOURCE_LABELS = [
        self::SOURCE_EMAIL  => 'Email',
        self::SOURCE_CAMERA => 'Camera',
        self::SOURCE_FIELD  => 'Field capture',
        self::SOURCE_UPLOAD => 'Upload',
    ];

    public const STATUS_NEW     = 'new';
    public const STATUS_DRAFTED = 'drafted';
    public const STATUS_DONE    = 'done';
    public const STATUS_IGNORED = 'ignored';

    public const STATUS_LABELS = [
        self::STATUS_NEW     => 'New',
        self::STATUS_DRAFTED => 'Drafted',
        self::STATUS_DONE    => 'Done',
        self::STATUS_IGNORED => 'Ignored',
    ];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'source'       => 'plaintext',
            'message_id'   => 'text',
            'from_address' => 'text',
            'subject'      => 'text',
            'received_at'  => 'date',
            'text_excerpt' => 'plaintext',
            'submitted_by' => 'fk',
            'status'       => 'plaintext',
            'reading'      => 'plaintext',
            'expense_id'   => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'message_id'   => ['max_length' => 255],
            'from_address' => ['max_length' => 255],
            'subject'      => ['max_length' => 255],
            'source'       => ['in' => fn() => array_keys(self::SOURCE_LABELS)],
            'status'       => ['in' => fn() => array_keys(self::STATUS_LABELS)],
        ];
    }

    /** Nothing autosaves on an item: the worklist's actions move it. */
    protected function editableFields(): array
    {
        return [];
    }

    protected function displayTitleField(): string
    {
        return 'subject';
    }

    // -- The reading

    /**
     * The assistant's reading as stored, an empty array while the item
     * reads "Not read yet".
     *
     * @return array<string, mixed>
     */
    public function reading(): array
    {
        $raw = trim((string) ($this->reading ?? ''));
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** A reading with a vendor or a total; the notes alone are not one. */
    public function hasReading(): bool
    {
        $reading = $this->reading();

        return trim((string) ($reading['vendor_name'] ?? '')) !== '' || trim((string) ($reading['total'] ?? '')) !== '';
    }

    /** The model's fields stored, the inbox's notes kept beside them. */
    public function setReading(array $fields): void
    {
        $notes = $this->notes();
        unset($fields['notes']);

        $this->reading = wp_json_encode($notes === [] ? $fields : $fields + ['notes' => $notes]);
    }

    /** @return list<string> what the inbox had to say about the delivery */
    public function notes(): array
    {
        $notes = $this->reading()['notes'] ?? [];

        return is_array($notes) ? array_values(array_map('strval', $notes)) : [];
    }

    public function addNote(string $note): void
    {
        $reading          = $this->reading();
        $reading['notes'] = array_values(array_unique(array_merge($this->notes(), [$note])));

        $this->reading = wp_json_encode($reading);
    }

    /** A receipt has no page of its own: its route opens the worklist. */
    public function adminEditUrl(): string
    {
        return admin_url('admin.php?page=tssg-receipts-review');
    }

    /** The expense drafted from this item, while it stands. */
    public function expense(): ?Expense
    {
        $id = (int) ($this->expense_id ?? 0);

        return $id > 0 ? Expense::find($id) : null;
    }

    // -- State

    public static function statuses(): array
    {
        return self::STATUS_LABELS;
    }

    public function sourceLabel(): string
    {
        return self::SOURCE_LABELS[(string) ($this->source ?? '')] ?? '';
    }

    /** New or drafted: still on the worklist. */
    public function isWaiting(): bool
    {
        return in_array($this->status, [self::STATUS_NEW, self::STATUS_DRAFTED], true);
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Row rules

    /** The core tier acts on every item; the field tier on the items it submitted (modules/expenses.md 11). */
    public function canActOn(string $ability, int $userId): bool
    {
        if (Access::isCrmUser($userId)) {
            return true;
        }

        return (int) ($this->submitted_by ?? 0) === $userId;
    }

    /** The worklist narrowed to the items a field-tier viewer submitted; the core tier reads every row (modules/expenses.md 11). */
    public static function scopeListFor(FilterCollection $filters, int $userId): FilterCollection
    {
        return (new InboxItemRepository())->scopeToSubmitter($filters, $userId);
    }

    // -- Model wrappers (cached repo access)

    public static function findByMessageId(string $messageId): ?InboxItem
    {
        return static::repo()?->findByMessageId($messageId);
    }

    public static function findByExpense(int $expenseId): ?InboxItem
    {
        return static::repo()?->findByExpense($expenseId);
    }

    // -- Filters

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status' => self::STATUS_LABELS,
            'source' => self::SOURCE_LABELS,
            default  => [],
        };
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return InboxItemRepository::class;
    }
}
