<?php
// src/Components/FilterDropdown.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * One filter of a list: its label and a dropdown whose first choice is
 * any value (placeholder). On a list page it carries tssg-filter, the
 * hook paginated-search.js reads every filter by. list false leaves
 * the hook off, for a dropdown that is no list page's own (the
 * picker's filters sheet, FilterPanel's sheet), and any other
 * attribute lands on the select, where its script reads it.
 */
class FilterDropdown extends Component
{
    public string $id;
    public string $name;
    public string $label;
    public array $options;
    public string $selected;
    public string $placeholder;
    public bool $persist = true;
    public string $extraClass = '';
    public bool $list = true;

    public function __construct(
        ?string $id,
        string $name,
        string $label = '',
        array $options = [],
        string $selected = '',
        string $placeholder = 'All',
        bool $persist = true,
        string $class = '',
        bool $list = true
    ) {
        $this->id = $id ?? 'filter-' . uniqid();
        $this->name = $name;
        $this->label = $label;
        $this->options = $options;
        $this->selected = $selected;
        $this->placeholder = $placeholder;
        $this->persist = $persist;
        $this->extraClass = $class;
        $this->list = $list;
    }

    public function render()
    {
        return 'admin.components.filter-dropdown';
    }
}