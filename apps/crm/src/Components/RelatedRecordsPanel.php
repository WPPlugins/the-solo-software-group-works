<?php
// src/Components/RelatedRecordsPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Sidebar panel listing a client's recent proposals, jobs, and
 * invoices. Groups are pre-built by RelatedRecordsService, so the
 * view is pure presentation.
 */
final class RelatedRecordsPanel extends Component
{
    /** @var array<int, array<string, mixed>> */
    public array $groups;

    /**
     * @param array<int, array<string, mixed>> $groups
     */
    public function __construct(array $groups = [])
    {
        $this->groups = $groups;
    }

    public function render(): string
    {
        return 'admin.components.related-records-panel';
    }
}
