<?php
// src/Model/AbstractLineItem.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\LocksWithParent;
use TSSG\Works\Crm\Service\DocumentTax;
use TSSG\Works\Model\Traits\IsOrderedChild;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;

/**
 * Shared base for financial line items (proposal, invoice,
 * preset). Provides computed amount, qty*rate auto-fields,
 * common validators, and ordered-child wrappers.
 *
 * Per-line tax (CRM_V2.md, section 11): a line is taxable or not,
 * and that switch is the one tax field a person sets. The rate, the
 * amount the line was taxed on and its share of the tax are its
 * document's to compute and are written by DocumentTax::settle(),
 * never typed. line_kind says what made the line, so Books posts a
 * late fee or a billable cost by its kind and never by its title.
 */
abstract class AbstractLineItem extends AbstractModel implements LocksWithParent
{
    use IsOrderedChild;

    /** A line someone typed, or a preset or a proposal filled in. */
    public const KIND_TEXT = 'text';

    /** The late fee task's line; it starts not taxable. */
    public const KIND_LATE_FEE = 'late_fee';

    /** A line made from a Books expense through core's Billables contract. */
    public const KIND_BILLABLE = 'billable';

    /**
     * The Previous Balance line of a recurring invoice: the unpaid
     * balance of the invoice before it, a receivable moved and not a
     * sale (InvoiceLineItem, InvoiceCarryForward).
     */
    public const KIND_CARRY_FORWARD = 'carry_forward';

    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'title', 'description', 'use_quantity_rate', 'quantity',
            'rate', 'amount', 'rate_basis', 'taxable'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'title'              => 'text',
            'description'        => 'plaintext',
            'use_quantity_rate'  => 'bool',
            'taxable'            => 'bool',
            'amount'             => 'money',
            'rate'               => 'money',
            'library_item_id'    => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'title' => ['max_length' => 255],
            'rate_basis' => [
                'in' => fn() => array_keys(self::rateBases()),
                'in_message' => 'Please select a valid rate basis.',
            ],
            'line_kind' => [
                'in' => [self::KIND_TEXT, self::KIND_LATE_FEE, self::KIND_BILLABLE, self::KIND_CARRY_FORWARD],
                'in_message' => 'Please select a valid line kind.',
            ],
        ];
    }

    // -- Tax

    /** Whether the line is charged tax when its document carries a rate. */
    public function isTaxable(): bool
    {
        return (bool) ($this->taxable ?? true);
    }

    public function lineKind(): string
    {
        return (string) ($this->line_kind ?: self::KIND_TEXT);
    }

    public function isLateFee(): bool
    {
        return $this->lineKind() === self::KIND_LATE_FEE;
    }

    /**
     * Whether the line starts not taxable for everyone, exempt client
     * or not: a late fee, which is a finance charge and not a sale.
     * An invoice line adds the previous balance a recurring cycle
     * carries forward (InvoiceLineItem). A person may still switch
     * such a line on.
     */
    public function startsNotTaxable(): bool
    {
        return $this->isLateFee();
    }

    /**
     * What a copy takes from the line it is made from, beside its
     * text and figures: the kind, the switch and the item it was
     * picked from. A line a tax-exempt client forced off says nothing
     * about the work, so its copy starts where a new line would (on,
     * a late fee and a carried previous balance aside) and the copy's
     * own client decides from there (setAutoFields()). The rate and
     * the amounts are the copy's own document's to compute.
     *
     * The item rides here because every copy of a line comes through
     * here: a preset applied or captured, a proposal's lines turned
     * into an invoice's, a recurring cycle, a duplicate, a merge. So
     * a line picked from the Library is still that item on every
     * document made from it (CRM_V2.md, section 12).
     */
    public function copyTaxFrom(self $source): void
    {
        $this->line_kind = $source->lineKind();
        $this->taxable   = DocumentTax::isExempt($source->documentClientId())
            ? ($source->startsNotTaxable() ? 0 : 1)
            : ($source->isTaxable() ? 1 : 0);

        $itemId                = (int) ($source->library_item_id ?? 0);
        $this->library_item_id = $itemId > 0 ? $itemId : null;
    }

    /**
     * The client the line's document bills, whose tax exemption
     * decides whether the line may be taxed. A preset bills nobody,
     * so the default is none.
     */
    public function documentClientId(): ?int
    {
        return null;
    }

    /**
     * How the line's rate reads on a service plan and bills on the
     * invoices generated from it. flat is the amount as entered and
     * the default, so every record outside plans is unaffected.
     */
    public static function rateBases(): array
    {
        return [
            'flat'       => 'Flat',
            'per_visit'  => 'Per visit',
            'per_period' => 'Per period',
        ];
    }

    /**
     * The bases a recurring plan's lines may use. Flat is not one
     * of them: every line on a recurring agreement bills each cycle,
     * so flat would be per_period wearing a label that undercounts
     * the term estimate. One-time money on a plan is the setup fee.
     * Flat stays in rateBases() for validation, legacy rows, and
     * every record type outside plans.
     */
    public static function planRateBases(): array
    {
        $bases = self::rateBases();
        unset($bases['flat']);

        return $bases;
    }

    // -- Computed amount

    public function computeAmount(): float
    {
        if ($this->use_quantity_rate
            && $this->quantity
            && $this->rate
        ) {
            return round(
                (float) $this->quantity * (float) $this->rate,
                2
            );
        }

        return round((float) ($this->amount ?? 0), 2);
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if ($this->use_quantity_rate
            && $this->quantity
            && $this->rate
        ) {
            $this->amount = $this->computeAmount();
        }

        // A new line for a tax-exempt client starts not taxable,
        // whichever path made it (the editor, a copy, the assistant).
        if (!$this->id && DocumentTax::isExempt($this->documentClientId())) {
            $this->taxable = 0;
        }
    }

    // -- Draft promotion

    protected function meetsMinimumCriteria(): bool
    {
        return !empty(trim($this->title ?? ''))
            || !empty(trim($this->description ?? ''))
            || (float) ($this->amount ?? 0) != 0
            || (float) ($this->rate ?? 0) != 0
            || (float) ($this->quantity ?? 0) != 0;
    }

    /**
     * A row the add button created and nobody filled in: no title,
     * no description, and nothing in any of the money fields.
     *
     * The same question drives cleanup on save and the decision to
     * carry a line forward on conversion, so both ask it here rather
     * than each keeping their own idea of empty.
     */
    public function isBlank(): bool
    {
        return !$this->meetsMinimumCriteria();
    }

    // -- Display

    public function displayLabel(): string
    {
        $title = trim((string) ($this->title ?? ''));
        return $title !== '' ? $title : 'New Item';
    }

    // -- Parent lock

    /**
     * Whether the document this line belongs to is closed to
     * editing. A preset never closes, so the default is open;
     * financial subclasses answer from their own parent.
     */
    public function parentIsLocked(): bool
    {
        return false;
    }

    /**
     * Why the parent is closed, phrased for whoever is being
     * refused. Subclasses that lock override it.
     */
    public function parentLockReason(): string
    {
        return 'This line item cannot be edited.';
    }

    /**
     * A closed document keeps its lines: what refuses a new rate on
     * a paid invoice's line refuses taking the line away, which
     * restates the same agreed total. This is what the line
     * handler's delete and the list handler's trash both ask.
     */
    public function deleteRefusal(): ?string
    {
        return $this->parentIsLocked() ? $this->parentLockReason() : parent::deleteRefusal();
    }

    /** And it takes no line back: a line trashed while the document was open stays trashed once it closes. */
    public function restore(): bool
    {
        return !$this->parentIsLocked() && parent::restore();
    }

    // -- Validators (complex, non-declarative)

    /**
     * Refuse every field on a line belonging to a closed document.
     *
     * The parent's own lock never reached here, because a line item
     * is a separate row with its own save path: an accepted
     * proposal or a paid invoice would take a new rate, recompute,
     * and quietly restate a total both parties had already agreed.
     * The edit screen dims a closed document, so this is the hard
     * guard behind that, and it binds the assistant by the same
     * rule.
     */
    public function validateField(string $key, mixed $value): true|ValidationError
    {
        if ($this->parentIsLocked()) {
            return ValidationError::validation(
                field:   $key,
                message: $this->parentLockReason(),
            );
        }

        return parent::validateField($key, $value);
    }

    /**
     * A line for a tax-exempt client cannot be switched to taxable:
     * the editor disables the switch, and this binds the assistant
     * and every other writer by the same rule.
     */
    protected function validateTaxable(mixed $value): true|ValidationError
    {
        if (!filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        $note = DocumentTax::exemptNote($this->documentClientId());

        return $note === null
            ? true
            : ValidationError::validation(field: 'taxable', message: $note);
    }

    protected function validateAmount(mixed $value): true|ValidationError
    {
        if ($value === null || $value === '') {
            return true;
        }

        if (!is_numeric($value)) {
            return ValidationError::validation(
                field:   'amount',
                message: 'Amount must be a number.',
            );
        }

        return true;
    }

    protected function validateQuantity(mixed $value): true|ValidationError
    {
        if ($value === null || $value === '') {
            return true;
        }

        if (!is_numeric($value) || (float) $value < 0) {
            return ValidationError::validation(
                field:   'quantity',
                message: 'Quantity must be a positive number.',
            );
        }

        return true;
    }

    protected function validateRate(mixed $value): true|ValidationError
    {
        if ($value === null || $value === '') {
            return true;
        }

        if (!is_numeric($value)) {
            return ValidationError::validation(
                field:   'rate',
                message: 'Rate must be a number.',
            );
        }

        return true;
    }

    // -- Sanitizer override for quantity (not money type)

    protected function sanitizeQuantity(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $clean = preg_replace('/[^\d.\-]/', '', (string) $value);
        return $clean === '' ? null : (float) $clean;
    }
}
