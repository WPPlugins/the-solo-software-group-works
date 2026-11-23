<?php
// src/ImportExport/Move/QuickBooksItems.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Crm\Controllers\Admin\Preset\PresetListController;
use TSSG\Works\Crm\Model\Item;
use TSSG\Works\Crm\Repository\ItemRepository;
use TSSG\Works\ImportExport\Move\AbstractMoveCard;
use TSSG\Works\ImportExport\Move\Cells;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\ImportExport\Move\Question;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\ValidationError;

/**
 * The Products and services card of the move from QuickBooks
 * (IMPORT_EXPORT.md, The move): the products and services export, or
 * the INVITEM list of a Desktop file, brought into the Library as
 * items through Item::createFrom(), the path a line saved as an item
 * travels.
 *
 * A service and a non-inventory item come in as written. An inventory
 * item comes in as a product, with a line in the row report: Works
 * does not track stock. A bundle is named and left out, and no record
 * is kept of it: the export names a bundle and not what is in it, and
 * in Works a preset does a bundle's work. The other things a Desktop
 * list holds beside items (a discount, a subtotal, a sales tax item,
 * a payment) are left out as well.
 *
 * The income and expense account names a row carries are kept on its
 * link. Books attaches each item's income account from there once the
 * chart of accounts is in (core's MoveCardRan), so the two cards may
 * be run in either order. This card names no account and no class of
 * Books'.
 */
final class QuickBooksItems extends AbstractMoveCard
{
    public const LIST = 'items';

    private const VIEW = 'admin.modules.move.crm-move-items-result';

    /** QuickBooks Online's type, then the Desktop list file's, => what the row is here. */
    private const TYPES = [
        'service'            => Item::KIND_SERVICE,
        'serv'               => Item::KIND_SERVICE,
        'non inventory'      => Item::KIND_PRODUCT,
        'noninventory'       => Item::KIND_PRODUCT,
        'non inventory part' => Item::KIND_PRODUCT,
        'part'               => Item::KIND_PRODUCT,
        'othc'               => Item::KIND_PRODUCT,
        'other charge'       => Item::KIND_PRODUCT,
        'inventory'          => 'stock',
        'inventory part'     => 'stock',
        'inventory assembly' => 'stock',
        'assembly'           => 'stock',
        'bundle'             => 'bundle',
        'group'              => 'bundle',
        'grp'                => 'bundle',
    ];

    public static function source(): string
    {
        return Move::QUICKBOOKS;
    }

    public static function listKey(): string
    {
        return self::LIST;
    }

    public static function label(): string
    {
        return 'Products and services';
    }

    public static function order(): int
    {
        return 40;
    }

    public static function iifList(): string
    {
        return 'INVITEM';
    }

    public static function whatToExport(): string
    {
        return 'In QuickBooks Online: Sales, Products and services, then the export icon above the list. '
            . 'In QuickBooks Desktop: File, Utilities, Export, Lists to IIF Files, with Item List ticked.';
    }

    public static function guide(): string
    {
        return 'reads the products and services export, or the item list of a Desktop IIF file, into the Library as items: name, description, kind, rate and whether it is taxable. '
            . 'An item whose name the Library already has is matched, not added again. An inventory item comes in as a product, and stock is not tracked. '
            . 'A bundle is named and not imported, since the export does not say what a bundle holds; a preset in the Library does a bundle\'s work, and the result links there. '
            . 'The rows of a Desktop list that are no item (a discount, a subtotal, a sales tax item, a payment) are left out and named too.';
    }

    public static function panel(): string
    {
        return self::VIEW;
    }

    public static function resultView(): string
    {
        return self::VIEW;
    }

    public static function checklist(): array
    {
        return [
            'items' => ['label' => 'Products and services imported', 'complete' => self::standing() !== '', 'order' => 50],
        ];
    }

    /**
     * The bundles a pass met, by name, the rows of the list that are
     * no item, each with what QuickBooks calls it, and the Library's
     * Presets tab where the person may open it.
     */
    public static function panelData(array $run): array
    {
        $bundles = [];
        $others  = [];

        foreach ($run['notes'] as $note) {
            if (($note['kind'] ?? '') === 'bundle') {
                $bundles[] = (string) ($note['name'] ?? '');
            } elseif (($note['kind'] ?? '') === 'other') {
                $type     = trim((string) ($note['type'] ?? ''));
                $others[] = (string) ($note['name'] ?? '') . ($type !== '' ? ' (' . $type . ')' : '');
            }
        }

        return [
            'pass'        => (string) ($run['state']['pass'] ?? self::PASS_CHECK),
            'bundles'     => $bundles,
            'others'      => $others,
            'othersShown' => array_slice($others, 0, 5),
            'othersMore'  => array_slice($others, 5),
            'libraryUrl'  => Apps::opens(PresetListController::SLUG)
                ? admin_url('admin.php?page=' . PresetListController::SLUG . '&tab=presets')
                : '',
        ];
    }

    public static function resultData(array $run): array
    {
        return self::panelData($run);
    }

    protected static function columns(): array
    {
        return [
            'name'            => 'Product/Service Name',
            'description'     => 'Sales Description',
            'type'            => 'Type',
            'rate'            => 'Sales Price / Rate',
            'taxable'         => 'Taxable',
            'income_account'  => 'Income Account',
            'expense_account' => 'Expense Account',
            'hidden'          => 'Inactive',
        ];
    }

    protected static function synonyms(): array
    {
        return [
            'name'                 => 'name',
            'product service'      => 'name',
            'product service name' => 'name',
            'item'                 => 'name',
            'item name'            => 'name',
            'description'          => 'description',
            'desc'                 => 'description',
            'memo description'     => 'description',
            'invitemtype'          => 'type',
            'item type'            => 'type',
            'price'                => 'rate',
            'rate'                 => 'rate',
            'sales price'          => 'rate',
            'price rate'           => 'rate',
            'accnt'                => 'income_account',
            'account'              => 'income_account',
            'cogsaccnt'            => 'expense_account',
            'cogs account'         => 'expense_account',
            'hidden'               => 'hidden',
        ];
    }

    protected static function expects(): array
    {
        return ['name'];
    }

    public function normalize(string $key, string $raw): array
    {
        if ($key === 'rate') {
            $amount = Cells::amount($raw);

            return ['value' => $amount, 'warning' => $amount === null ? 'The rate "' . trim($raw) . '" could not be read, so the item has none' : null];
        }

        if ($key === 'taxable' || $key === 'hidden') {
            $yes = Cells::yes($raw);

            return ['value' => $yes === null ? null : ($yes ? '1' : '0'), 'warning' => null];
        }

        return parent::normalize($key, $raw);
    }

    // -- The loop's questions

    protected function nameOf(array $fields): string
    {
        return (string) ($fields['name'] ?? '');
    }

    /** A bundle, and the rows of a list file that are no item at all. */
    protected function leftOut(array $fields): ?string
    {
        $kind = self::kindOf($fields);

        if ($kind === 'bundle') {
            return 'Bundles are not imported. Rebuild it as a preset in the Library';
        }

        return $kind === '' ? 'A ' . ($fields['type'] ?? 'row of this type') . ' is not an item' : null;
    }

    protected function existing(array $fields): AbstractModel|Question|null
    {
        return (new ItemRepository())->findByName($this->nameOf($fields));
    }

    protected function create(array $fields, array &$warnings): ?AbstractModel
    {
        $kind = self::kindOf($fields);

        $made = Item::createFrom(array_filter([
            'name'         => mb_substr($this->nameOf($fields), 0, Item::NAME_MAX),
            'description'  => (string) ($fields['description'] ?? ''),
            'kind'         => $kind === 'stock' ? Item::KIND_PRODUCT : $kind,
            'default_rate' => (string) ($fields['rate'] ?? ''),
            'taxable'      => (string) ($fields['taxable'] ?? ''),
        ], static fn(string $v): bool => $v !== ''), Item::SOURCE_IMPORT);

        if ($made instanceof ValidationError) {
            $warnings[] = $made->message;

            return null;
        }

        if ($kind === 'stock') {
            $warnings[] = 'An inventory item in QuickBooks. It came in as a product; Works does not track stock';
        }
        if (($fields['hidden'] ?? '') === '1') {
            $made->active = 0;
            $made->save();
        }

        return $made;
    }

    /** A matched item takes the description and the rate it lacks. */
    protected function fill(AbstractModel $record, array $fields, array &$warnings): bool
    {
        $wrote = false;

        if (trim((string) ($record->description ?? '')) === '' && ($fields['description'] ?? '') !== '') {
            $record->description = $record->sanitizeField('description', $fields['description']);
            $wrote               = true;
        }

        if (($record->default_rate === null || $record->default_rate === '') && ($fields['rate'] ?? '') !== '') {
            $record->default_rate = $fields['rate'];
            $wrote                = true;
        }

        return $wrote && $record->save();
    }

    /** The account names the row carries, for the app that keeps the books. */
    protected function carried(array $fields): array
    {
        return array_filter([
            'income_account'  => (string) ($fields['income_account'] ?? ''),
            'expense_account' => (string) ($fields['expense_account'] ?? ''),
        ]);
    }

    /**
     * What the card leaves out, for its panel: the bundles a pass
     * met, and the rows of a list that are no item at all, so Check
     * says which rows its Left out figure counts.
     */
    protected function observe(array $fields, string $outcome, ?AbstractModel $record): void
    {
        if ($outcome !== self::LEFT) {
            return;
        }

        $kind = self::kindOf($fields);

        if ($kind === 'bundle') {
            $this->note('bundle', ['name' => $this->nameOf($fields)]);
        } elseif ($kind === '') {
            $this->note('other', ['name' => $this->nameOf($fields), 'type' => (string) ($fields['type'] ?? '')]);
        }
    }

    /**
     * What a row is: a service or a product, 'stock' for an inventory
     * item, 'bundle' for a bundle, '' for a row that is no item. A row
     * that says nothing of its type is a service, as an item made by
     * hand is.
     */
    private static function kindOf(array $fields): string
    {
        $type = Cells::header((string) ($fields['type'] ?? ''));

        return $type === '' ? Item::KIND_SERVICE : (self::TYPES[$type] ?? '');
    }
}
