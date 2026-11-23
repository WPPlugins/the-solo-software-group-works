<?php
// src/Components/ShowSelect.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * A page's own choice of what it shows, as one select in its
 * toolbar: the tax year of the 1099 list, the fiscal year of the
 * Year-end and Periods tabs. It is a GET form on the page's own
 * address, submitted on change (paginated-search.js), so the choice
 * is a link a person can keep; without script its Show button
 * submits it. Drawn as a filter is (the label over a filter-select),
 * since it narrows a page the way a filter narrows a list, but it is
 * not a list filter: it carries no tssg-filter class, so the list
 * stack never reads it.
 *
 * With form false it draws the field alone, the label over the
 * select, for a toolbar that is itself the GET form and submits it
 * (the report toolbar's period, year and comparison): no form, no
 * hidden inputs and no Show button of its own.
 *
 * Usage:
 *   <x-tssg.show-select
 *       page="tssg-taxes"
 *       :params="['tab' => '1099s']"
 *       name="year"
 *       label="Tax year"
 *       :options="$taxYears"
 *       :selected="$taxYear" />
 */
class ShowSelect extends Component
{
    public string $page;
    public array $params;
    public string $name;
    public string $label;
    public array $options;
    public string $selected;
    public string $id;
    public bool $form;

    /**
     * @param array<string, string>     $params  the address's other query values, each a hidden input
     * @param array<int|string, string> $options value => label; a plain list of values labels each by itself
     */
    public function __construct(
        string $page,
        string $name,
        string $label,
        array $options,
        string|int $selected = '',
        array $params = [],
        ?string $id = null,
        bool $form = true
    ) {
        $this->page     = $page;
        $this->params   = $params;
        $this->name     = $name;
        $this->label    = $label;
        // The list test is written without array_is_list(): Plugin Check
        // counts it against the 6.4 minimum (review-gate rule 15).
        $this->options  = $options !== [] && $options === array_values($options) ? array_combine($options, $options) : $options;
        $this->selected = (string) $selected;
        $this->id       = $id ?? 'tssg-show-' . $name;
        $this->form     = $form;
    }

    public function render(): string
    {
        return 'admin.components.show-select';
    }
}
