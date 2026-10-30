<?php
// src/Components/LineItemRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Crm\Model\AbstractLineItem;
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
