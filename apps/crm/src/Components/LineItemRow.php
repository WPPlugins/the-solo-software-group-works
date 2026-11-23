<?php
// src/Components/LineItemRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Crm\Model\AbstractLineItem;
use TSSG\Works\Crm\Model\InvoiceLineItem;
use TSSG\Works\Crm\Model\Item;
use TSSG\Works\Crm\Service\DocumentTax;
use TSSG\Works\Crm\Service\ItemPicker;
use TSSG\Works\Utils\FormatUtils;

/**
 * Single ordered-child row.
 *
 * Pre-formats the amount preview in the constructor so the blade
 * carries no model method calls. The preview is formatted in the
 * document's effective currency so a server re-render matches the
 * client (no flip-flop back to the default currency); pass null
 * to fall back to the site default.
 *
 * On an addendum, change_role drives the read-only / struck /
 * marker chrome. roleViewData() centralizes that mapping so the
 * add-row handler renders an identical row without the component.
 * A null role yields the plain editable row used everywhere else.
 *
 * A financial line carries the taxable switch while tax is on
 * (CRM_V2.md, section 11). taxViewData() answers whether the row
 * shows it and, for a tax-exempt client's document, the sentence
 * the disabled switch reads, for the component and the add-row
 * handlers alike.
 *
 * An invoice's Previous Balance line states another invoice's unpaid
 * balance (InvoiceCarryForward), so its amount, quantity and rate are
 * read-only and the sentence under the amount says which invoice it
 * follows; its wording and its taxable switch stay open.
 *
 * A typed line carries the Item field above its title (CRM_V2.md,
 * section 12): itemViewData() answers whether the row draws it, the
 * item it shows chosen and whether the field is closed, for the
 * component and the handlers' own renders alike.
 */
class LineItemRow extends Component
{
    public object $item;
    public bool $showFinancials;
    public string $newLabel;
    public string $placeholder;
    public ?string $badge;
    public ?string $currency;
    public string $formattedAmount;
    public bool $showRateBasis;
    public array $rateBasisOptions;

    public ?string $changeRole;
    public string $roleTagLabel;
    public string $roleTagClass;
    public string $roleRowClass;
    public bool $roleReadonly;
    public bool $roleShowRemoveToggle;
    public bool $roleShowDelete;
    public string $roleRemoveLabel;
    public string $roleRemoveIcon;
    public string $roleRemoveTargetRole;

    public bool $showTaxable;
    public string $taxExemptNote;
    public bool $amountLocked;
    public string $amountLockNote;

    public bool $showItemField;
    public array $itemOptions;
    public bool $itemFieldClosed;

    /** @var array<string, string> the exemption sentence per document, read once per request */
    private static array $exemptNotes = [];

    public function __construct(
        object  $item,
        bool    $showFinancials = true,
        string  $newLabel       = 'New Item',
        string  $placeholder    = 'Enter title',
        ?string $badge          = null,
        ?string $currency       = null,
        ?string $changeRole     = null,
        bool    $showRateBasis  = false,
        bool    $allRateBases   = false
    ) {
        $this->item           = $item;
        $this->showFinancials = $showFinancials;
        $this->newLabel       = $newLabel;
        $this->placeholder    = $placeholder;
        $this->badge          = $badge;
        $this->currency       = $currency;
        $this->changeRole     = $changeRole;

        // Service plan rows carry a rate basis so a line can bill
        // per visit or per billing period. Flat is not offered on
        // plans: every plan line bills each cycle, so a stored flat
        // basis (the table default, or a legacy row) presents as
        // per_period, which is what it actually did. In-memory only;
        // nothing persists until the user picks a segment.
        //
        // Preset rows pass allRateBases: a preset also fills quotes
        // and invoices, where flat is the normal basis, so all three
        // are offered and a stored flat shows as flat.
        $this->showRateBasis    = $showRateBasis;
        $this->rateBasisOptions = match (true) {
            !$showRateBasis => [],
            $allRateBases   => AbstractLineItem::rateBases(),
            default         => AbstractLineItem::planRateBases(),
        };

        if ($showRateBasis && !$allRateBases && ($item->rate_basis ?: 'flat') === 'flat') {
            $item->rate_basis = 'per_period';
        }

        $this->formattedAmount = $showFinancials
            ? FormatUtils::currency((float) ($item->amount ?? 0), $currency)
            : '';

        $role = self::roleViewData($changeRole);
        $this->roleTagLabel         = $role['roleTagLabel'];
        $this->roleTagClass         = $role['roleTagClass'];
        $this->roleRowClass         = $role['roleRowClass'];
        $this->roleReadonly         = $role['roleReadonly'];
        $this->roleShowRemoveToggle = $role['roleShowRemoveToggle'];
        $this->roleShowDelete       = $role['roleShowDelete'];
        $this->roleRemoveLabel      = $role['roleRemoveLabel'];
        $this->roleRemoveIcon       = $role['roleRemoveIcon'];
        $this->roleRemoveTargetRole = $role['roleRemoveTargetRole'];

        $tax = $showFinancials ? self::taxViewData($item) : ['showTaxable' => false, 'taxExemptNote' => ''];
        $this->showTaxable   = $tax['showTaxable'];
        $this->taxExemptNote = $tax['taxExemptNote'];

        $this->amountLockNote = $item instanceof InvoiceLineItem ? $item->carriedNote() : '';
        $this->amountLocked   = $this->amountLockNote !== '';

        $picked = self::itemViewData($item);
        $this->showItemField   = $picked['showItemField'];
        $this->itemOptions     = $picked['itemOptions'];
        $this->itemFieldClosed = $picked['itemFieldClosed'];
    }

    /**
     * The Item field of a row: drawn on a line somebody typed, with
     * the item the line names as its one option (the rest arrive by
     * search), and closed where the line takes no item. A trashed
     * item still shows by name, since the line still names it. The
     * option is the item's name alone: the search lists each item
     * with its rate so two of like names read apart, but a line is a
     * copy that may bill at another rate, and the catalog's beside
     * it would read as the line's.
     *
     * @return array{showItemField: bool, itemOptions: array<int, string>, itemFieldClosed: bool}
     */
    public static function itemViewData(object $item): array
    {
        if (!$item instanceof AbstractLineItem || $item->lineKind() !== AbstractLineItem::KIND_TEXT) {
            return ['showItemField' => false, 'itemOptions' => [], 'itemFieldClosed' => true];
        }

        $itemId  = (int) ($item->library_item_id ?? 0);
        $picked  = $itemId > 0 ? Item::findAny($itemId) : null;

        return [
            'showItemField'   => true,
            'itemOptions'     => $picked instanceof Item ? [$itemId => $picked->displayTitle()] : [],
            'itemFieldClosed' => ItemPicker::refusal($item) !== null,
        ];
    }

    /**
     * Whether a row shows the taxable switch, and the sentence that
     * explains a disabled one ("Maria Chen is tax exempt."). Only a
     * financial line item has the switch, and only while tax is on.
     * The document's client is read once per document, not per row.
     *
     * @return array{showTaxable: bool, taxExemptNote: string}
     */
    public static function taxViewData(object $item): array
    {
        if (!$item instanceof AbstractLineItem || !DocumentTax::isEnabled()) {
            return ['showTaxable' => false, 'taxExemptNote' => ''];
        }

        $document = get_class($item) . ':' . (int) ($item->invoice_id ?? $item->proposal_id ?? 0);

        self::$exemptNotes[$document] ??= (string) DocumentTax::exemptNote($item->documentClientId());

        return ['showTaxable' => true, 'taxExemptNote' => self::$exemptNotes[$document]];
    }

    /**
     * Map a change_role to the row's display flags. Shared by the
     * component and the add-row handler so both render the same
     * chrome. A null role (originals, invoices, presets, tasks)
     * yields the plain editable row.
     *
     * @return array<string,mixed>
     */
    public static function roleViewData(?string $role): array
    {
        $readonly = $role === 'carried' || $role === 'removed';

        $label = match ($role) {
            'carried' => 'Carried',
            'added'   => 'Added',
            'removed' => 'Removed',
            default   => '',
        };

        return [
            'roleTagLabel'         => $label,
            'roleTagClass'         => $role ? 'tssg-line-item__role-tag--' . $role : '',
            'roleRowClass'         => $role ? ' tssg-line-item--' . $role : '',
            'roleReadonly'         => $readonly,
            'roleShowRemoveToggle' => $readonly,
            'roleShowDelete'       => !$readonly,
            'roleRemoveLabel'      => $role === 'removed' ? 'Restore line' : 'Remove line',
            'roleRemoveIcon'       => $role === 'removed' ? 'dashicons-undo' : 'dashicons-minus',
            'roleRemoveTargetRole' => $role === 'removed' ? 'carried' : 'removed',
        ];
    }

    public function render(): string
    {
        return 'admin.components.line-item-row';
    }
}
