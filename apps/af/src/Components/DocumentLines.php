<?php
// src/Components/DocumentLines.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Expenses\AccountOptions;
use TSSG\Works\Af\Expenses\PartyJobs;
use TSSG\Works\Af\Expenses\RowData;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\Party;
use TSSG\Works\Utils\FormatUtils;

/**
 * The line cards of an expense and a bill (modules/expenses.md 4 and
 * 7): core's line-items-core.js contract (the section's data
 * attributes, .tssg-line-item cards with [data-li-field] inputs, Add,
 * delete with undo, drag reorder and the qty x rate toggle) with the
 * Category picker in the item picker's place. An expense has one card
 * and Split adds a second; a bill's cards carry Qty x rate and Add
 * job. The card is partials.document-line, which the two line
 * handlers render for a new card through rowData(), so the page and
 * the handler draw the same markup.
 */
class DocumentLines extends Component
{
    public const KIND_EXPENSE = 'expense';
    public const KIND_BILL    = 'bill';

    public mixed $document;
    public string $kind;

    /** @var list<object> ExpenseLine[] or BillLine[] */
    public array $lines;

    public bool $locked;
    public string $title;
    public ?string $hint;
    public string $sectionId;
    public string $ajaxAction;
    public string $parentIdName;
    public string $childIdName = 'line_id';
    public string $addLabel;
    public bool $showTotal;
    public string $total;

    public function __construct(
        mixed   $document,
        string  $kind,
        array   $lines,
        bool    $locked = false,
        ?string $title  = null,
        ?string $hint   = null
    ) {
        $isBill = $kind === self::KIND_BILL;

        $this->document     = $document;
        $this->kind         = $isBill ? self::KIND_BILL : self::KIND_EXPENSE;
        $this->lines        = array_values($lines);
        $this->locked       = $locked;
        $this->title        = $title ?? ($isBill ? 'Lines' : 'What it was for');
        $this->hint         = $hint;
        $this->sectionId    = 'tssg-document-lines';
        $this->ajaxAction   = $isBill ? 'tssg_af_bill_line' : 'tssg_af_expense_line';
        $this->parentIdName = $isBill ? 'bill_id' : 'expense_id';
        $this->addLabel     = $isBill ? 'Add line' : 'Split';
        $this->showTotal    = !$isBill;
        $this->total        = FormatUtils::currency($document->total()->toDecimal(), $document->currency());
    }

    /** The variables one card renders with, for the view's loop. */
    public function lineData(object $line): array
    {
        return self::rowData($line, $this->kind, $this->locked);
    }

    /**
     * The variables one card renders with, for the view and for the
     * line handlers' renderNewRow(): the line, the categories, the
     * figures formatted and, on a bill, the Qty x rate and Add job
     * fields' state.
     *
     * @return array<string, mixed>
     */
    public static function rowData(object $line, string $kind, bool $locked = false): array
    {
        $currency = AfSettings::currency();
        $isBill   = $kind === self::KIND_BILL;
        $amount   = trim((string) ($line->amount ?? ''));
        $client   = (int) ($line->client_ref ?? 0);
        $job      = (int) ($line->job_ref ?? 0);

        $data = [
            'line'            => $line,
            'kind'            => $isBill ? self::KIND_BILL : self::KIND_EXPENSE,
            'isBill'          => $isBill,
            'locked'          => $locked,
            'categories'      => AccountOptions::categoryGroups(),
            'categoryName'    => RowData::accountName((int) ($line->account_id ?? 0)),
            'amount'          => $amount === '' || $amount === '0.00' ? '' : $amount,
            'formattedAmount' => FormatUtils::currency($amount === '' ? '0' : $amount, $currency),
            'placeholder'     => $isBill ? 'e.g. Framing lumber' : 'e.g. Lumber',
            'useQtyRate'      => $isBill && !empty($line->use_quantity_rate),
            'quantity'        => $isBill ? trim((string) ($line->quantity ?? '')) : '',
            'rate'            => $isBill ? trim((string) ($line->rate ?? '')) : '',
            'hasJob'          => $isBill && ($client > 0 || $job > 0),
            'clientOptions'   => [],
            'jobOptions'      => [],
        ];

        if ($isBill && $client > 0) {
            $party                 = Apps::provider(Party::class);
            $snapshot              = $party instanceof Party ? $party->find($client) : null;
            $data['clientOptions'] = $snapshot !== null ? [$client => $snapshot->displayName] : [];
            foreach ((new PartyJobs())->optionsFor($client) as $option) {
                $data['jobOptions'][(int) $option['value']] = (string) $option['label'];
            }
        }

        return $data;
    }

    public function render(): string
    {
        return 'admin.components.document-lines';
    }
}
