<?php
// src/Components/PaginatedSearch.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

class PaginatedSearch extends Component
{
    public $placeholder;
    public $currentSearch;

    public function __construct($placeholder = 'Search...', $buttonText = 'Search', $currentSearch = '')
    {
        $this->placeholder   = $placeholder;
        $this->currentSearch = $currentSearch;
    }

    public function render()
    {
        return 'admin.components.paginated-search';
    }
}