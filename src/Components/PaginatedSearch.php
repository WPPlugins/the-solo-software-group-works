<?php
// src/Components/PaginatedSearch.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * The standard list search: one box, with the clear button while it
 * holds words. Under its own id, #paginated-search-input, the list
 * stack's script runs it against ListHandler. A page that reads its
 * rows itself, a list read whole or drawn in pages by its own handler,
 * gives the box another `inputId` and runs it from its own script,
 * with the same look (components.css): the Mailboxes page and the Team tab
 * (MAIL.md, decisions 191 and 197).
 */
class PaginatedSearch extends Component
{
    public $placeholder;
    public $currentSearch;
    public string $inputId;

    public function __construct($placeholder = 'Search...', $buttonText = 'Search', $currentSearch = '', string $inputId = 'paginated-search-input')
    {
        $this->placeholder   = $placeholder;
        $this->currentSearch = $currentSearch;
        $this->inputId       = $inputId;
    }

    public function render()
    {
        return 'admin.components.paginated-search';
    }
}