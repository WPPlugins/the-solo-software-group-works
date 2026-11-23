<?php
// src/Contracts/ScopesLists.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\FilterCollection;

/**
 * A model whose list reads are narrowed to the viewer's own rows
 * below the core tier, the list-side half of RowScoped: a Servicer's
 * trips and receipts (the Books app's), as ListHandler narrows the
 * CRM's visits and logs through their repositories. The model adds
 * its prepared scope filter to the collection it is given and
 * returns it; a viewer who may see every row passes it through
 * untouched. Only the validated class and the current user arrive,
 * so the entry point that read the request keeps its own nonce
 * check.
 */
interface ScopesLists
{
    public static function scopeListFor(FilterCollection $filters, int $userId): FilterCollection;
}
