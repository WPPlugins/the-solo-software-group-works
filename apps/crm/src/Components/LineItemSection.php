<?php
// src/Components/LineItemSection.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Section wrapper for ordered-child lists (line items,
 * tasks). Renders the section shell with JS config data
 * attributes, list container, empty state, and add button.
 * Row content is passed via the default slot.
 */
class LineItemSection extends Component
{
    public string $title;
    public string $sectionId;
    public string $ajaxAction;
    public string $parentIdName;
    public int $parentId;
    public string $childIdName;
    public string $newLabel;
    public string $addLabel;
    public bool $empty;
    public bool $locked;
    public ?string $hint;

    public function __construct(
        string  $title,
        string  $sectionId,
        string  $ajaxAction,
        string  $parentIdName,
        int     $parentId,
        string  $childIdName = 'item_id',
        string  $newLabel    = 'New Item',
        string  $addLabel    = 'Line Item',
        bool    $empty       = true,
        bool    $locked      = false,
        ?string $hint        = null
    ) {
        $this->title        = $title;
        $this->sectionId    = $sectionId;
        $this->ajaxAction   = $ajaxAction;
        $this->parentIdName = $parentIdName;
        $this->parentId     = $parentId;
        $this->childIdName  = $childIdName;
        $this->newLabel     = $newLabel;
        $this->addLabel     = $addLabel;
        $this->empty        = $empty;
        $this->locked       = $locked;
        $this->hint         = $hint;
    }

    public function render(): string
    {
        return 'admin.components.line-item-section';
    }
}
