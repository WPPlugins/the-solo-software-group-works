<?php
// src/Components/MergeTagPicker.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Searchable merge tag picker dropdown.
 *
 * Renders a grouped, filterable dropdown of available
 * merge tags. Clicking a tag inserts it at the cursor
 * position in the target textarea.
 *
 * Usage:
 *   <x-tssg.merge-tag-picker
 *       :tags="$mergeTags"
 *       target="body_html"
 *   />
 */
class MergeTagPicker extends Component
{
    public array  $tags;
    public string $target;
    public string $label;

    public function __construct(
        array  $tags,
        string $target,
        string $label =
            'Search or select a field to insert'
    ) {
        $this->tags   = $tags;
        $this->target = $target;
        $this->label  = $label;
    }

    public function tagCount(): int
    {
        $count = 0;
        foreach ($this->tags as $group) {
            $count += count($group);
        }
        return $count;
    }

    public function render(): string
    {
        return 'admin.components.merge-tag-picker';
    }
}
