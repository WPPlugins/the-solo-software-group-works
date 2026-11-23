<?php
// src/Traits/CarriesDocumentTax.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Service\DocumentTax;
use TSSG\Works\Utils\CalculationUtils;

/**
 * What an invoice and a proposal share about tax (CRM_V2.md, section
 * 11): one rate for the document, as a percentage and, where the
 * rate is a named one, its key. The model owns the two hooks so the
 * rules bind every writer alike: the edit screen, a copy, the late
 * fee task, the assistant. DocumentTax holds the rules themselves.
 *
 * The consuming model calls noteTaxBeforeSave() from setAutoFields()
 * and settleTaxAfterSave() from afterSave(), and says how its totals
 * are recomputed.
 */
trait CarriesDocumentTax
{
    use NamesTaxRate;

    /**
     * The client the row held before a save that moved it, for
     * afterSave(): save() copies the new values over the loaded ones
     * before that hook runs. False when the client did not move.
     */
    private int|false|null $taxClientBefore = false;

    /** Whether the last save moved the tax (a new client's rate or exemption), so the screen redraws its tax controls. */
    private bool $taxMovedWithClient = false;

    /** Recompute this document's totals, which settles its lines' tax. */
    abstract protected function recomputeTaxTotals(): void;

    public function taxMovedWithClient(): bool
    {
        return $this->taxMovedWithClient;
    }

    protected function noteTaxBeforeSave(): void
    {
        $before = $this->original['client_id'] ?? null;

        $this->taxClientBefore = $this->id && $this->isDirtyField('client_id')
            ? ((int) $before > 0 ? (int) $before : null)
            : false;

        $rateBefore = [(string) ($this->tax_rate ?? ''), (string) ($this->tax_rate_ref ?? '')];

        DocumentTax::beforeSave($this, $before);

        $this->taxMovedWithClient = $this->taxClientBefore !== false
            && $rateBefore !== [(string) ($this->tax_rate ?? ''), (string) ($this->tax_rate_ref ?? '')];
    }

    /**
     * After a save that moved the client: the new client's rule goes
     * onto the lines and the totals follow. The recompute saves this
     * record again, which finds the client settled and stops there.
     */
    protected function settleTaxAfterSave(): void
    {
        if ($this->taxClientBefore === false) {
            return;
        }

        $before                = $this->taxClientBefore;
        $this->taxClientBefore = false;
        $rateMoved             = $this->taxMovedWithClient;

        if (DocumentTax::applyClientRule($this, $before) || $rateMoved) {
            $this->recomputeTaxTotals();
            $this->taxMovedWithClient = true;
        }
    }

    // -- Sanitizers and validators

    /** A percentage keeps four decimals, as the column does, so 8.375 is stored as typed. */
    protected function sanitizeTaxRate(mixed $value): string
    {
        return CalculationUtils::percentString($value);
    }
}
