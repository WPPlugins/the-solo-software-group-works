<?php
// src/Components/FilterDropdown.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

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

    public function __construct(
        ?string $id,
        string $name,
        string $label = '',
        array $options = [],
        string $selected = '',
        string $placeholder = 'All',
        bool $persist = true,
        string $class = ''
    ) {
        $this->id = $id ?? 'filter-' . uniqid();
        $this->name = $name;
        $this->label = $label;
        $this->options = $options;
        $this->selected = $selected;
        $this->placeholder = $placeholder;
        $this->persist = $persist;
        $this->extraClass = $class;
    }

    public function render()
    {
        return 'admin.components.filter-dropdown';
    }
}