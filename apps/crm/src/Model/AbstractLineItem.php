<?php
// src/Model/AbstractLineItem.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\Traits\IsOrderedChild;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;

/**
 * Shared base for financial line items (proposal, invoice,
 * preset). Provides computed amount, qty*rate auto-fields,
 * common validators, and ordered-child wrappers.
 */
abstract class AbstractLineItem extends AbstractModel
{
    use IsOrderedChild;

    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'title', 'description', 'use_quantity_rate', 'quantity',
            'rate', 'amount', 'rate_basis'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'title'              => 'text',
            'description'        => 'plaintext',
            'use_quantity_rate'  => 'bool',
            'amount'             => 'money',
            'rate'               => 'money',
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
        ];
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
