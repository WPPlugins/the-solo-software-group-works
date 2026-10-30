<?php
// src/Controllers/Admin/Preset/PresetListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Preset;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Crm\Model\Preset;

/**
 * Preset list page.
 *
 * Tools > Presets. Standard list with name, use count,
 * last used, creator, and created date.
 */
class PresetListController extends AbstractListController
{
    protected bool $hasDrafts = false;

    protected function modelClass(): string
    {
        return Preset::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.preset.preset-list';
    }

    protected function pageTitle(): string
    {
        return 'Presets';
    }

    protected function menuTitle(): string
    {
        return 'All Presets';
    }

    protected function menuSlug(): string
    {
        return 'tssg-presets-list';
    }

    protected function getSupportedFilters(): array
    {
        return [
            'search'           => 'search',
            'created_at_range' => 'created_at_range',
        ];
    }

    protected function getColumns(): array
    {
        return [
            [
                'key'   => 'name',
                'label' => 'Name',
            ],
            [
                'key'      => 'use_count',
                'label'    => 'Uses',
                'align'    => 'right',
            ],
            [
                'key'      => 'last_used_at',
                'label'    => 'Last Used',
                'callback' => 'lastUsedLabel',
            ],
            [
                'key'      => 'created_by',
                'label'    => 'Created By',
                'callback' => 'creatorName',
            ],
            [
                'key'    => 'created_at',
                'label'  => 'Created',
                'format' => 'date',
            ],
        ];
    }

    protected function getEditSlugPrefix(): string
    {
        return 'tssg-preset-edit';
    }

    protected function getAddNewOptions(): array
    {
        return [
            [
                'label' => 'Preset',
                'slug'  => 'tssg-preset-edit',
            ],
        ];
    }
}
