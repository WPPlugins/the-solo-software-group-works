<?php
// src/Providers/CrmItems.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Providers;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\Items;
use TSSG\Works\Crm\Model\Item;
use TSSG\Works\Crm\Repository\ItemRepository;
use TSSG\Works\Events\Billing\ItemSnapshot;

/**
 * The Library's items as another app reads them (CRM_V2.md, section
 * 12): the plain ItemSnapshot core defines, for Books to name the
 * item a posted line was picked from and to say which item an
 * account is mapped to. all() is the catalog as it stands, live
 * items by name, inactive ones among them since a report still names
 * them. find() also answers a trashed item, because a line posted
 * for it outlives it; a draft was never picked on a line, so it is
 * no item here. Reached through Apps::provider(Items::class).
 */
final class CrmItems implements Items
{
    public function all(): array
    {
        return array_map(
            fn(Item $item): ItemSnapshot => $this->snapshot($item),
            array_values((new ItemRepository())->findLive())
        );
    }

    public function find(int $id): ?ItemSnapshot
    {
        $item = $id > 0 ? Item::find($id) : null;

        return $item instanceof Item && !$item->isDraft() ? $this->snapshot($item) : null;
    }

    public function adminUrl(int $id): string
    {
        $item = $id > 0 ? Item::find($id) : null;

        return $item instanceof Item ? $item->adminEditUrl() : '';
    }

    private function snapshot(Item $item): ItemSnapshot
    {
        $unit = trim((string) ($item->unit ?? ''));
        $rate = $item->default_rate;

        return new ItemSnapshot(
            id:          (int) $item->id,
            name:        trim((string) ($item->name ?? '')),
            kind:        (string) ($item->kind ?: Item::KIND_SERVICE),
            unit:        $unit === '' ? null : $unit,
            defaultRate: $rate === null || $rate === '' ? null : number_format((float) $rate, 2, '.', ''),
            taxable:     $item->isTaxable(),
            active:      $item->isActive(),
            trashed:     $item->isDeleted(),
        );
    }
}
