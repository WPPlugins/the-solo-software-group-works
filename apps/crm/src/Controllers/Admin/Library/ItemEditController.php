<?php
// src/Controllers/Admin/Library/ItemEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Library;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Crm\Controllers\Admin\Preset\PresetListController;
use TSSG\Works\Crm\Model\AbstractLineItem;
use TSSG\Works\Crm\Model\Item;
use TSSG\Works\Crm\Model\ItemActivityLog;
use TSSG\Works\Model\AbstractModel;

/**
 * The item page (CRM_V2.md, section 12), a Works User's: Name,
 * Description, Kind, Rate, Unit, Rate basis, Taxable and Active,
 * every one autosaved through core's ModelSaveHandler against
 * Item::editableFields(). A no-id visit through the signed Add New
 * link creates a draft; the item joins the Library when it has a
 * name, and an unnamed draft is purged with every other abandoned
 * draft, so the page says so once a detail is saved without one.
 *
 * The page asks nothing of another app. Books draws the account an
 * item posts to in a sidebar panel of its own (sidebarPanels()),
 * which this controller neither knows nor loads.
 */
class ItemEditController extends AbstractEditController
{
    protected function modelClass(): string
    {
        return Item::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.item.item-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit Item';
    }

    protected function menuTitle(): string
    {
        return 'New Item';
    }

    protected function menuSlug(): string
    {
        return 'tssg-item-edit';
    }

    protected function listMenuSlug(): ?string
    {
        return PresetListController::SLUG;
    }

    /** Back to the Items tab of the Library. */
    protected function resolveBackUrl(AbstractModel $model): ?string
    {
        return admin_url('admin.php?page=' . PresetListController::SLUG . '&tab=items');
    }

    // -- The page

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var Item $model */
        return [
            'isDraft'          => $model->isDraft(),
            'hasDetails'       => $model->isDraft() && $this->hasDetails($model),
            'kindOptions'      => Item::kinds(),
            'rateBasisOptions' => AbstractLineItem::rateBases(),
            'lastUsed'         => $model->lastUsedLabel(),
            'activity'         => ItemActivityLog::forModel(Item::class, (int) $model->id),
        ];
    }

    /** Whether a draft already holds something a person typed, so losing it is worth a warning. */
    private function hasDetails(Item $item): bool
    {
        return trim((string) ($item->description ?? '')) !== ''
            || trim((string) ($item->unit ?? '')) !== ''
            || ($item->default_rate !== null && $item->default_rate !== '');
    }
}
