<?php
// src/Contracts/Items.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

use TSSG\Works\Events\Billing\ItemSnapshot;

/**
 * The catalog of things sold, as an app that does not keep it may
 * read it. The CRM keeps the catalog (CRM_V2.md 12) and implements
 * this over its Item model; Books asks it for an item's name and
 * link, since an invoice line carries only the item's id in its
 * snapshot and Books keeps only the account that id posts to (the
 * Books repo's modules/reports.md 5). No key crosses the two apps'
 * tables, so this interface is the whole of what Books knows about
 * an item.
 *
 * With the CRM absent nothing provides it: Apps::provider() answers
 * null and a report names an item by its id.
 */
interface Items
{
    /** @return list<ItemSnapshot> every live item, by name */
    public function all(): array;

    /** One item, a trashed one included; null for a draft or an id nothing holds. */
    public function find(int $id): ?ItemSnapshot;

    /** The admin URL of the item's own page, or '' when it has none. */
    public function adminUrl(int $id): string;
}
