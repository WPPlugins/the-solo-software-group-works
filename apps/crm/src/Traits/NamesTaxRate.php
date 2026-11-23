<?php
// src/Traits/NamesTaxRate.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Service\DocumentTax;
use TSSG\Works\Utils\ValidationError;

/**
 * The tax_rate_ref field of a record that may name a tax rate: an
 * invoice, a proposal, a preset, a client (CRM_V2.md, section 11).
 * The key is the provider's own (TaxRates::rates(), ref), stored with
 * no foreign key across apps, so the one check is that a key a person
 * sets names a rate on offer today. A record keeps a key it already
 * holds after its rate is archived: an issued invoice keeps what it
 * charged.
 */
trait NamesTaxRate
{
    /** The key is kept as given, cut to the column; blank is no named rate. */
    protected function sanitizeTaxRateRef(mixed $value): ?string
    {
        $ref = substr(sanitize_text_field((string) ($value ?? '')), 0, 64);

        return $ref !== '' ? $ref : null;
    }

    protected function validateTaxRateRef(mixed $value): true|ValidationError
    {
        return DocumentTax::isKnownRef($this->sanitizeTaxRateRef($value))
            ? true
            : ValidationError::validation(field: 'tax_rate_ref', message: 'Choose a tax rate from the list.');
    }
}
