<?php
// src/Components/VendorSelect.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Model\Vendor;

/**
 * The vendor picker (modules/vendors.md 4 and 7): core's x-tssg.select
 * in remote mode over tssg_af_vendor_search, which answers live
 * vendors by name and alias as the person types, with the New vendor
 * row that opens the quick-add modal (vendors.js, TSSGSearchable's
 * event rows) and, where the host asks for it, the keep-as-typed row
 * the expense editor turns into a payee. The chosen vendor is the
 * select's one option, so the saved value reads before any search.
 * Used by the expense editor, the bill editor and the payment modal;
 * a page that draws it includes partials.vendor-quick-add-modal once.
 */
class VendorSelect extends Component
{
    public const SEARCH_ACTION = 'tssg_af_vendor_search';

    public mixed $model;
    public string $name;
    public string $label;
    public string $header;
    public ?string $hint;
    public bool $disabled;
    public bool $autosave;
    public bool $keepAsTyped;

    /** @var array<int, string> the chosen vendor, or nothing */
    public array $options = [];

    public function __construct(
        mixed   $model,
        string  $name        = 'vendor_id',
        string  $label       = 'Paid to',
        string  $header      = 'Find a vendor',
        ?string $hint        = null,
        bool    $disabled    = false,
        bool    $autosave    = true,
        bool    $keepAsTyped = false
    ) {
        $this->model       = $model;
        $this->name        = $name;
        $this->label       = $label;
        $this->header      = $header;
        $this->hint        = $hint;
        $this->disabled    = $disabled;
        $this->autosave    = $autosave;
        $this->keepAsTyped = $keepAsTyped;

        $vendorId = (int) ($model->{$name} ?? 0);
        $vendor   = $vendorId > 0 ? Vendor::find($vendorId) : null;

        if ($vendor instanceof Vendor) {
            $this->options = [$vendorId => $vendor->displayTitle()];
        }
    }

    /**
     * The event rows: New vendor opens the quick-add modal; the
     * keep-as-typed row hands the typed name to the host.
     *
     * @return list<array{label: string, event: string}>
     */
    public function addNewOptions(): array
    {
        $rows = [['label' => 'New vendor', 'event' => 'vendor']];

        if ($this->keepAsTyped) {
            $rows[] = ['label' => 'Keep the name as typed', 'event' => 'vendor-payee'];
        }

        return $rows;
    }

    public function render(): string
    {
        return 'admin.components.vendor-select';
    }
}
