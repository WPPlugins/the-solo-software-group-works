<?php
// src/Model/Item.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\ItemRepository;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Traits\NotesChanges;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;

/**
 * A thing the business sells (CRM_V2.md, section 12): a name, whether
 * it is a service or a product, the rate it usually goes for, the
 * unit that rate is for and whether it is usually taxed. A line of an
 * invoice, a proposal or a preset may be picked from one, which
 * fills the line and leaves it the line's own: choosing an item
 * never locks a line, and editing an item never moves a line already
 * written.
 *
 * The row Add New creates is a draft that its name promotes
 * (meetsMinimumCriteria()); a rate is not asked, since a thing priced
 * on the day is still an item. A name is unique among live items,
 * compared trimmed and without case, so the picker never offers two
 * things a person cannot tell apart. Active takes an item out of the
 * picker and touches no line that names it.
 *
 * Created, edited, trashed and restored are logged (ItemActivityLog),
 * an edit naming its fields and a moved rate both rates. A draft logs
 * nothing: it is on no list until it has a name. An item made whole
 * in one step, from a line, from a suggestion or by the assistant,
 * comes through createFrom(), which says where it came from.
 */
class Item extends AbstractModel
{
    use NotesChanges;

    public const KIND_SERVICE = 'service';
    public const KIND_PRODUCT = 'product';

    /** The longest name an item takes, the column's width. */
    public const NAME_MAX = 150;

    /** Where an item made in one step came from, for its Created row. */
    public const SOURCE_PAGE       = 'page';
    public const SOURCE_LINE       = 'line';
    public const SOURCE_SUGGESTION = 'suggestion';
    public const SOURCE_ASSISTANT  = 'assistant';
    public const SOURCE_IMPORT     = 'import';

    /** The fields whose change the activity log names. */
    private const LOGGED_FIELDS = ['name', 'kind', 'default_rate', 'unit', 'rate_basis', 'taxable', 'active'];

    /** The logged fields as the item page names them. */
    public const CHANGE_LABELS = [
        'name'         => 'Name',
        'kind'         => 'Kind',
        'default_rate' => 'Rate',
        'unit'         => 'Unit',
        'rate_basis'   => 'Rate basis',
        'taxable'      => 'Taxable',
        'active'       => 'Active',
    ];

    /** @var array<int, ?string> the page's last-used times, by item id; null for an item no line names */
    private static array $seededLastUsed = [];

    /** @var string where the item being inserted came from, for the one Created row */
    private string $creationSource = '';

    // -- Field declarations

    protected function displayTitleField(): string
    {
        return 'name';
    }

    public function modelLabel(): string
    {
        return 'Item';
    }

    protected function editableFields(): array
    {
        return [
            'name', 'description', 'kind', 'default_rate', 'unit',
            'rate_basis', 'taxable', 'active',
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'name'         => 'text',
            'description'  => 'plaintext',
            'kind'         => 'text',
            'unit'         => 'text',
            'default_rate' => 'money',
            'rate_basis'   => 'text',
            'taxable'      => 'bool',
            'active'       => 'bool',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'name' => [
                'required'         => true,
                'required_message' => 'Give the item a name.',
                'max_length'       => self::NAME_MAX,
            ],
            'unit' => ['max_length' => 30],
            'kind' => [
                'in'         => fn() => array_keys(self::kinds()),
                'in_message' => 'An item is a service or a product.',
            ],
            'rate_basis' => [
                'in'         => fn() => array_keys(AbstractLineItem::rateBases()),
                'in_message' => 'Please select a valid rate basis.',
            ],
            'default_rate' => [
                'min_value'     => 0,
                'range_message' => 'A rate cannot be below zero.',
            ],
        ];
    }

    /** @return array<string, string> kind => label */
    public static function kinds(): array
    {
        return [
            self::KIND_SERVICE => 'Service',
            self::KIND_PRODUCT => 'Product',
        ];
    }

    // -- Sanitizers

    /** A unit is a short label or nothing; the column holds NULL for none. */
    protected function sanitizeUnit(mixed $value): ?string
    {
        $unit = sanitize_text_field((string) ($value ?? ''));

        return $unit === '' ? null : $unit;
    }

    // -- Validation

    /**
     * A name is unique among live items. The refusal is the field's
     * own, so the page shows it under Name and stores nothing.
     */
    public function validateName(mixed $value): true|ValidationError
    {
        $declared = $this->validateByConstraints('name', $value, $this->fieldConstraints()['name']);
        if ($declared !== true) {
            return $declared;
        }

        $name = trim((string) ($value ?? ''));

        return static::repo()?->nameTaken($name, $this->id ? (int) $this->id : null)
            ? ValidationError::validation('name', self::nameTakenMessage($name))
            : true;
    }

    public static function nameTakenMessage(string $name): string
    {
        return 'An item named ' . $name . ' already exists.';
    }

    // -- Making one whole

    /**
     * An item made in one step, already named: from a line (Save this
     * line as an item), from a suggestion or by the assistant. The
     * name passes the page's own rules, so a second item of a name is
     * refused here as it is there, and the Created row says where the
     * item came from.
     *
     * @param array<string, mixed> $fields name, and any of description, kind, default_rate, unit, rate_basis, taxable
     */
    public static function createFrom(array $fields, string $source): self|ValidationError
    {
        $item = new self();

        foreach (['name', 'description', 'kind', 'default_rate', 'unit', 'rate_basis', 'taxable'] as $field) {
            if (!array_key_exists($field, $fields)) {
                continue;
            }

            $value  = $item->sanitizeField($field, $fields[$field]);
            $result = $item->validateField($field, $value);
            if ($result instanceof ValidationError && $result->blocksSave()) {
                return $result;
            }

            $item->$field = $value;
        }

        if (trim((string) ($item->name ?? '')) === '') {
            return ValidationError::validation('name', 'Give the item a name.');
        }

        $item->creationSource = $source;

        return $item->save() ? $item : ValidationError::system('name');
    }

    // -- Labels

    /** The header's title: the name, or New Item until one is typed. */
    public function displayTitle(): string
    {
        $name = trim((string) ($this->name ?? ''));

        return $name !== '' ? $name : 'New Item';
    }

    public function kindLabel(): string
    {
        return self::kinds()[(string) ($this->kind ?? '')] ?? '';
    }

    /** '$45.00 per hour', '$45.00', or '' for a thing priced on the day: the rate with its unit beside it. */
    public function rateLabel(): string
    {
        if ($this->default_rate === null || $this->default_rate === '') {
            return '';
        }

        $unit = trim((string) ($this->unit ?? ''));

        return FormatUtils::currency((float) $this->default_rate) . ($unit !== '' ? ' per ' . $unit : '');
    }

    /** 'Lawn Mowing ($45.00 per visit)': the name with its rate, as the Item field lists and shows it. */
    public function pickerLabel(): string
    {
        $rate = $this->rateLabel();

        return $this->displayTitle() . ($rate !== '' ? ' (' . $rate . ')' : '');
    }

    public function taxableLabel(): string
    {
        return $this->isTaxable() ? 'Yes' : 'No';
    }

    public function activeLabel(): string
    {
        return $this->isActive() ? 'Active' : 'Inactive';
    }

    /** The Last used cell: the day the newest line named the item, or Never. */
    public function lastUsedLabel(): string
    {
        $used = $this->lastUsedAt();

        return $used !== null ? FormatUtils::date($used) : 'Never';
    }

    /** The item's own page, for the short record routes and the assistant's links. */
    public function adminEditUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-item-edit&id=' . (int) $this->id) : '';
    }

    // -- State

    public function isTaxable(): bool
    {
        return !empty($this->taxable);
    }

    public function isActive(): bool
    {
        return !empty($this->active);
    }

    /** A name promotes the draft; until then the row is the item page's alone. */
    protected function meetsMinimumCriteria(): bool
    {
        return trim((string) ($this->name ?? '')) !== '';
    }

    // -- Figures

    /** When a line last named the item: the page's seed, or one read of this item's own. */
    public function lastUsedAt(): ?string
    {
        $id = (int) ($this->id ?? 0);

        if (!array_key_exists($id, self::$seededLastUsed)) {
            self::$seededLastUsed[$id] = static::repo()?->lastUsedByItems([$id])[$id] ?? null;
        }

        return self::$seededLastUsed[$id];
    }

    /**
     * Seed a page of rows in one grouped read; an id no line names is
     * seeded null so its row draws Never without asking again.
     *
     * @param array<int, string> $used item id => datetime
     * @param int[] $ids every id on the page
     */
    public static function seedLastUsed(array $used, array $ids = []): void
    {
        foreach ($ids as $id) {
            self::$seededLastUsed[(int) $id] = null;
        }
        foreach ($used as $id => $at) {
            self::$seededLastUsed[(int) $id] = (string) $at;
        }
    }

    // -- Trash

    public function delete(): bool
    {
        if (!parent::delete()) {
            return false;
        }

        if (!$this->isDraft()) {
            ItemActivityLog::recordAdmin($this, ItemActivityLog::ACTION_TRASHED, 'Trashed ' . $this->displayTitle());
        }

        return true;
    }

    /**
     * A name is unique among live items, so an item whose name was
     * given to another while it sat in the trash stays there, and
     * the list reports it as not restored, until one of the two is
     * renamed.
     */
    public function restore(): bool
    {
        if (static::repo()?->nameTaken((string) ($this->name ?? ''), (int) $this->id)) {
            return false;
        }

        if (!parent::restore()) {
            return false;
        }

        ItemActivityLog::recordAdmin($this, ItemActivityLog::ACTION_RESTORED, 'Restored ' . $this->displayTitle() . ' from the trash');

        return true;
    }

    /**
     * An item goes to the trash freely and leaves it for good only
     * once no line of an invoice or a proposal names it. Deleting
     * it would clear the item from every such line (the key is SET
     * NULL), so documents already sent would read as changed and
     * the ledger would no longer know what was sold. The refusal is
     * the trash view's, where a delete is for good: a live item
     * answers nothing here and is trashed as any record is.
     */
    public function deleteRefusal(): ?string
    {
        if (!$this->isDeleted()) {
            return null;
        }

        $lines = $this->linesNaming();
        if ($lines === 0) {
            return null;
        }

        return $this->displayTitle() . ' is on ' . $lines . ($lines === 1 ? ' line' : ' lines')
            . ' of invoices and proposals, so it stays in the trash. It is out of the picker there.';
    }

    /**
     * The same rule where no one is asked: the daily cleanup of the
     * trash (CleanupSoftDeletedRecords) and any other caller keep an
     * item a document line names.
     */
    public function forceDelete(): bool
    {
        return $this->linesNaming() === 0 && parent::forceDelete();
    }

    private function linesNaming(): int
    {
        $repo = static::repo();

        return $repo instanceof ItemRepository ? $repo->linesNaming((int) $this->id) : 0;
    }

    // -- Activity

    protected function setAutoFields(): void
    {
        parent::setAutoFields();
        $this->noteChanges(self::LOGGED_FIELDS);
    }

    /**
     * Created is logged when the name promotes the draft, or on the
     * insert of an item made whole (createFrom()). The assistant's
     * is the exception: its create action writes the Created row
     * itself, marked as the assistant's, and one row is enough. An
     * edit of a logged field names it, and a moved rate carries both
     * rates. A draft logs nothing.
     */
    protected function afterSave(): void
    {
        $notes = $this->takeNotes();
        if ($this->isDraft()) {
            return;
        }

        if ($notes['insert'] || $notes['promoted']) {
            $source               = $notes['insert'] && $this->creationSource !== '' ? $this->creationSource : self::SOURCE_PAGE;
            $this->creationSource = '';

            if ($source !== self::SOURCE_ASSISTANT) {
                ItemActivityLog::recordAdmin(
                    $this,
                    ItemActivityLog::ACTION_CREATED,
                    'Created ' . $this->displayTitle(),
                    ['source' => $source]
                );
            }

            return;
        }

        if ($notes['changes'] === []) {
            return;
        }

        ItemActivityLog::recordAdmin(
            $this,
            ItemActivityLog::ACTION_EDITED,
            'Edited ' . $this->displayTitle() . ': ' . $this->describeChanges($notes['changes']),
            ['changes' => $notes['changes']]
        );
    }

    /**
     * 'Rate from $45.00 to $50.00, Unit': each changed field by its
     * label, the rate with what it was and what it is.
     *
     * @param array<string, array{0: mixed, 1: mixed}> $changes
     */
    private function describeChanges(array $changes): string
    {
        $parts = [];

        if (isset($changes['default_rate'])) {
            [$old, $new] = $changes['default_rate'];
            $parts[]     = 'Rate from ' . self::rateText($old) . ' to ' . self::rateText($new);
            unset($changes['default_rate']);
        }

        if ($changes !== []) {
            $parts[] = $this->changedFieldLabels($changes);
        }

        return implode(', ', $parts);
    }

    private static function rateText(mixed $rate): string
    {
        return $rate === null || $rate === '' ? 'none' : FormatUtils::currency((float) $rate);
    }

    // -- Filters

    /** The Items tab's one filter beside search: Active or Inactive. */
    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'active' => ['1' => 'Active', '0' => 'Inactive'],
            default  => [],
        };
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return ItemRepository::class;
    }
}
