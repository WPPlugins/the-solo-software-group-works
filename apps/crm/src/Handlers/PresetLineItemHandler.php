<?php
// src/Handlers/PresetLineItemHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Components\LineItemRow;
use TSSG\Works\Crm\Model\AbstractLineItem;
use TSSG\Works\Crm\Model\PresetLineItem;
use TSSG\Works\Crm\Traits\AppliesLibraryItems;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Handlers\AbstractLineItemHandler;

/**
 * Preset line item operations. No totals recomputation;
 * presets carry items as-is for apply.
 */
final class PresetLineItemHandler extends AbstractLineItemHandler
{
    use AppliesLibraryItems;

    protected static function nonceAction(): string
    {
        return 'tssg_preset_line_item';
    }

    protected static function actions(): array
    {
        return ['tssg_preset_line_item' => 'route'];
    }

    protected static function childModelClass(): string
    {
        return PresetLineItem::class;
    }

    protected static function parentIdName(): string
    {
        return 'preset_id';
    }

    protected static function childIdName(): string
    {
        return 'item_id';
    }

    protected static function maxChildren(): int
    {
        return 100;
    }

    protected static function childLabel(): string
    {
        return 'line item';
    }

    /** The Item field's two routes; a preset's lines have no other. */
    protected static function customRoutes(string $actionType): ?array
    {
        return self::itemRoute($actionType);
    }

    protected static function afterSave(object $child, string $field, array $payload): array
    {
        $payload['amount'] = $child->computeAmount();
        return $payload;
    }

    /**
     * A new preset row carries the rate basis control, with all
     * three bases (a preset also fills quotes and invoices), the
     * same as the rows the editor renders on load. Only a build
     * that carries service plans shows it: nothing else reads the
     * basis.
     */
    protected static function renderNewRow(object $child): string
    {
        return tssg_works_render_view('admin.components.line-item-row', array_merge([
            'item'             => $child,
            'showFinancials'   => static::showFinancials(),
            'newLabel'         => ucfirst(static::childLabel()),
            'placeholder'      => 'e.g. Standard mow',
            'formattedAmount'  => FormatUtils::currency((float) ($child->amount ?? 0)),
            'badge'            => null,
            'showRateBasis'    => Access::carries(Access::FEATURE_SERVICE_PLANS),
            'rateBasisOptions' => AbstractLineItem::rateBases(),
        ], LineItemRow::taxViewData($child), LineItemRow::itemViewData($child)));
    }
}
