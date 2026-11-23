<?php
// src/Events/Billing/PartySnapshot.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

/**
 * A client as the other side of a billing document: what a
 * statement header, a balance panel or a receivable row needs, and
 * nothing from the client's notes, pipeline or history. The
 * display name is decoded once, as UserSettings::displayName()
 * does for people, so a template prints it as is. taxRateRef is
 * the client's own tax rate where they carry one (a client in
 * another jurisdiction), the key TaxRates::rates() answers as ref;
 * it stays out of the fingerprint, because the rate a document
 * charged is the document's own.
 */
final class PartySnapshot extends AbstractSnapshot
{
    /** @param list<string> $billingAddressLines */
    public function __construct(
        public readonly int $id,
        public readonly string $displayName,
        public readonly bool $isBusiness,
        public readonly ?string $email,
        public readonly array $billingAddressLines,
        public readonly bool $taxExempt,
        public readonly ?string $taxRateRef = null,
    ) {
    }

    public function fingerprint(): array
    {
        return [
            'id'           => $this->id,
            'display_name' => $this->displayName,
            'is_business'  => $this->isBusiness,
        ];
    }
}
