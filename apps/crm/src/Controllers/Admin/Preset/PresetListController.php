<?php
// src/Controllers/Admin/Preset/PresetListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Preset;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractController;
use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Crm\Model\Item;
use TSSG\Works\Crm\Model\Preset;
use TSSG\Works\Crm\Repository\ItemRepository;
use TSSG\Works\Crm\Repository\PresetLineItemRepository;
use TSSG\Works\Crm\Service\ItemSuggestions;
use TSSG\Works\Utils\Pagination\PaginatedResult;

/**
 * The Library (CRM_V2.md, section 12): one page, two tabs, the way
 * CampaignListController draws Campaigns and Promo Codes. Items is
 * the catalog of things sold and comes first; Presets is the list
 * this page was before it had a second tab, unchanged.
 *
 * The page's slug is tssg-library-list. It answered tssg-presets-list
 * until the Library, so that slug stays registered for one release as
 * a hidden page that only redirects to the Presets tab: a bookmark
 * and a link in an old message still land.
 *
 * Items have a Drafts view, since an item is a draft until it has a
 * name; presets promote at once and have none. An item's Last used
 * cell is a figure read for the page of rows in one query, not a
 * column, and the heading still sorts: ItemRepository works the
 * order out from the lines (ItemRepository::findPaginated()).
 */
class PresetListController extends AbstractListController
{
    public const SLUG = 'tssg-library-list';

    /** What the page answered before it was the Library; redirects for one release. */
    public const OLD_SLUG = 'tssg-presets-list';

    protected function viewPath(): string
    {
        return 'admin.modules.preset.preset-list';
    }

    protected function pageTitle(): string
    {
        return 'Library';
    }

    protected function menuTitle(): string
    {
        return 'Library';
    }

    protected function menuSlug(): string
    {
        return self::SLUG;
    }

    protected function getAddNewOptions(): array
    {
        return [
            ['label' => 'Item',   'slug' => 'tssg-item-edit'],
            ['label' => 'Preset', 'slug' => 'tssg-preset-edit'],
        ];
    }

    /**
     * Suggestions, the way back to the panel a Works Admin hid: on
     * the Items tab, while it is hidden and a suggestion waits.
     * item-suggestions.js answers the button.
     */
    protected function getListActions(): array
    {
        if ($this->activeTabKey() !== 'items' || !ItemSuggestions::hidden() || ItemSuggestions::top() === []) {
            return [];
        }

        return [
            [
                'id'    => 'tssg-item-suggestions-show',
                'label' => 'Suggestions',
                'icon'  => 'dashicons-lightbulb',
                'cap'   => Access::CAP_ADMIN,
            ],
        ];
    }

    protected function tabs(): array
    {
        return [
            'items' => [
                'label'             => 'Items',
                'modelClass'        => Item::class,
                'editSlugPrefix'    => 'tssg-item-edit',
                'rowTemplate'       => null,
                'showDrafts'        => true,
                'showTrash'         => true,
                'emptyMessage'      => 'No items yet. Add what you sell and pick it on a line.',
                'searchPlaceholder' => 'Search items...',
                'defaultSort'       => ['field' => 'name', 'dir' => 'ASC'],
                'filters' => [
                    'search' => 'search',
                    'active' => 'active',
                ],
                'columns' => [
                    ['key' => 'name', 'label' => 'Name', 'callback' => 'displayTitle'],
                    ['key' => 'kind', 'label' => 'Kind', 'callback' => 'kindLabel'],
                    ['key' => 'default_rate', 'label' => 'Rate', 'callback' => 'rateLabel', 'align' => 'right'],
                    ['key' => 'taxable', 'label' => 'Taxable', 'callback' => 'taxableLabel'],
                    ['key' => 'active', 'label' => 'Active', 'callback' => 'activeLabel'],
                    ['key' => ItemRepository::SORT_LAST_USED, 'label' => 'Last Used', 'callback' => 'lastUsedLabel'],
                ],
            ],

            'presets' => [
                'label'             => 'Presets',
                'modelClass'        => Preset::class,
                'editSlugPrefix'    => 'tssg-preset-edit',
                'rowTemplate'       => null,
                'showDrafts'        => false,
                'showTrash'         => true,
                'emptyMessage'      => 'No presets yet. Save a whole proposal, job or invoice to start the next one from.',
                'searchPlaceholder' => 'Search presets...',
                'filters' => [
                    'search'           => 'search',
                    'created_at_range' => 'created_at_range',
                ],
                'columns' => [
                    ['key' => 'name', 'label' => 'Name'],
                    ['key' => 'lines', 'label' => 'Lines', 'callback' => 'linesLabel', 'sortable' => false],
                    ['key' => 'lines_total', 'label' => 'Total', 'callback' => 'linesTotalLabel', 'align' => 'right', 'sortable' => false],
                    ['key' => 'use_count', 'label' => 'Uses', 'align' => 'right'],
                    ['key' => 'last_used_at', 'label' => 'Last Used', 'callback' => 'lastUsedLabel'],
                    ['key' => 'created_by', 'label' => 'Created By', 'callback' => 'creatorName'],
                    ['key' => 'created_at', 'label' => 'Created', 'format' => 'date'],
                ],
            ],
        ];
    }

    /**
     * The Items tab's Last used cells and the Presets tab's Lines and
     * Total, each seeded for the page of rows in one grouped read so
     * no row asks for its own.
     */
    protected function afterDataLoaded(PaginatedResult $result, array $viewData): array
    {
        if ($this->activeTabKey() === 'items') {
            $ids = array_map(static fn(Item $item): int => (int) $item->id, $result->items);
            Item::seedLastUsed((new ItemRepository())->lastUsedByItems($ids), $ids);
        } else {
            $ids = array_map(static fn(Preset $preset): int => (int) $preset->id, $result->items);
            Preset::seedLineFigures((new PresetLineItemRepository())->figuresByPresets($ids), $ids);
        }

        return [
            'itemsLabel' => $this->activeTabKey() === 'items' ? 'items' : 'presets',
        ];
    }

    // -- The old slug

    /**
     * Registers the Library, then the slug it had as Presets: a
     * hidden page nobody is shown, whose only answer is the redirect
     * below.
     */
    public function register(): void
    {
        parent::register();

        add_submenu_page(
            AbstractController::HIDDEN_PARENT,
            $this->pageTitle(),
            '',
            $this->capability(),
            self::OLD_SLUG,
            '__return_null'
        );

        add_action('admin_init', [$this, 'redirectOldSlug']);
    }

    /** The old address opens the Presets tab, which is the list it was. */
    public function redirectOldSlug(): void
    {
        if (!is_admin() || wp_doing_ajax() || ($GLOBALS['plugin_page'] ?? '') !== self::OLD_SLUG) {
            return;
        }

        wp_safe_redirect(admin_url('admin.php?page=' . self::SLUG . '&tab=presets'), 301);
        exit;
    }
}
