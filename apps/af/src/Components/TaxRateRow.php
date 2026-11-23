<?php
// src/Components/TaxRateRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Model\TaxRate;

/**
 * One row of the Rates group on the Rates tab (modules/taxes.md 4):
 * the rate's name, linking to its page, with the Default badge on the
 * one a new invoice starts with; today's percentage; and what it is
 * made of ("SC State 6% + Charleston County 3%"). An archived rate
 * says what it was last made of, since nothing is in force on it.
 * $search is what the tab's search box matches: the name, the
 * percentage and the parts, in lower case.
 */
class TaxRateRow extends Component
{
    public TaxRate $rate;
    public string $url;
    public string $percent;
    public string $madeOf;
    public string $search;

    public function __construct(TaxRate $rate)
    {
        $this->rate    = $rate;
        $this->url     = $rate->adminEditUrl();
        $this->percent = $rate->percentLabel();
        $this->madeOf  = $rate->madeOf();

        $this->search = mb_strtolower(trim($rate->displayTitle() . ' ' . $this->percent . ' ' . $this->madeOf));

        if ($this->madeOf === '') {
            $this->madeOf = $rate->isArchived() ? 'Nothing in force' : 'No part in force today';
        }
    }

    public function render(): string
    {
        return 'admin.components.tax-rate-row';
    }
}
