<?php
// src/Model/CommercialClient.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\CommercialClientRepository;
use TSSG\Works\Crm\Repository\CompanyRelationRepository;
use TSSG\Works\Crm\Traits\HasContacts;
use TSSG\Works\Utils\ValidationError;

class CommercialClient extends AbstractClient
{
    use HasContacts;

    public const TYPE = 'commercial';

    // -- Field declarations

    protected function editableFields(): array
    {
        return array_merge(parent::editableFields(), [
            'company_name', 'dba', 'ein_tin', 'fax', 'company_type'
        ]);
    }

    protected function fieldTypes(): array
    {
        return array_merge(parent::fieldTypes(), [
            'company_name' => 'text',
            'dba'          => 'text',
            'ein_tin'      => 'text',
            'fax'          => 'text',
        ]);
    }

    protected function fieldConstraints(): array
    {
        return array_merge(parent::fieldConstraints(), [
            'company_name' => ['max_length' => 255],
            'dba'          => ['max_length' => 255],
        ]);
    }

    // -- Display

    protected function setTitle(): void
    {
        $dba     = trim($this->dba          ?? '');
        $company = trim($this->company_name ?? '');

        if ($dba) {
            $this->title = $dba;
        } elseif ($company) {
            $this->title = $company;
        } else {
            $this->title = null;
        }
    }

    // -- Draft promotion

    /**
     * A company name or a DBA, and an email, a phone number or a
     * contact. A contact counts from the moment it is added, so
     * ContactHandler asks the promotion again when one is.
     */
    public function draftNeeds(): array
    {
        $hasName = !empty(trim($this->dba ?? ''))
                || !empty(trim($this->company_name ?? ''));

        $hasContact = !empty(trim($this->email ?? ''))
                   || !empty(trim($this->phone ?? ''))
                   || $this->hasContacts();

        return self::needsList($hasName, $hasContact);
    }

    public function draftNeedPhrases(): array
    {
        return [
            self::NEEDS_NAME    => 'a company name',
            self::NEEDS_CONTACT => 'an email, a phone number or a contact',
        ];
    }

    public function draftNameFields(): array
    {
        return ['company_name', 'dba'];
    }

    // -- Outbound recipient resolution

    /**
     * The primary contact is the go-to for all outbound
     * communication; company email and phone are fallbacks when
     * the primary lacks that channel or no primary exists.
     * Consent follows whichever record supplies the channel, so
     * naming that record is the only override needed: the base
     * derives the address, number, consent state, and verification
     * state from these two. Direct-recipient instances (token
     * flows) skip routing and speak as the company.
     */
    public function emailRecipientRecord(): object
    {
        if ($this->isDirectRecipient()) {
            return $this;
        }

        $primary = $this->primaryContact();

        return trim((string) ($primary?->email ?? '')) !== '' ? $primary : $this;
    }

    public function smsRecipient(): object
    {
        if ($this->isDirectRecipient()) {
            return $this;
        }

        $primary = $this->primaryContact();

        return trim((string) ($primary?->phone ?? '')) !== '' ? $primary : $this;
    }

    /**
     * Whether the primary contact supplies the outbound identity.
     * The name follows the email source: a greeting addressed to
     * the contact must never land in the company inbox. When no
     * email exists on either record (MMS-only sends), the contact's
     * own name still reads best if one is set.
     */
    private function contactSuppliesIdentity(): bool
    {
        $primary = $this->primaryContact();

        if (!$primary) {
            return false;
        }

        if (trim((string) ($primary->email ?? '')) !== '') {
            return true;
        }

        if (trim((string) ($this->email ?? '')) !== '') {
            return false;
        }

        return trim($primary->fullName()) !== '';
    }

    /**
     * The primary contact's actual full name, or '' when there is no
     * named contact. Distinct from Contact::fullName(), which returns
     * an "Unnamed Contact" placeholder; here an unnamed contact reads
     * as no name so callers fall through to the company.
     */
    private function contactName(): string
    {
        $primary = $this->primaryContact();

        if (!$primary) {
            return '';
        }

        $first = trim((string) ($primary->first_name ?? ''));
        $last  = trim((string) ($primary->last_name ?? ''));

        return trim($first . ' ' . $last);
    }

    /**
     * Greeting name for the company persona (no contact identity).
     * "Acme Corp Team" reads naturally in both "Hello {name}," and
     * "Hi {name}," far better than greeting a company as a person.
     * Falls back to the bare title if there is nothing to suffix.
     */
    private function companyPersonaName(): string
    {
        $title = trim((string) ($this->title ?? ''));

        return $title !== '' ? $title . ' Team' : '';
    }

    public function recipientName(): string
    {
        if ($this->isDirectRecipient()) {
            return $this->companyPersonaName() ?: parent::recipientName();
        }

        if ($this->contactSuppliesIdentity()) {
            $name = trim($this->primaryContact()->fullName());

            if ($name !== '') {
                return $name;
            }
        }

        return $this->companyPersonaName();
    }

    /**
     * Greeting addresses the primary contact by full name whenever a
     * named contact exists, regardless of which record supplies the
     * send address -- a contact on file is the person to greet, even
     * when mail routes to the company inbox. Only a contactless
     * company falls back to the "Acme Corp Team" persona.
     */
    public function recipientGreetingName(): string
    {
        if ($this->isDirectRecipient()) {
            return $this->companyPersonaName() ?: parent::recipientName();
        }

        $name = $this->contactName();

        return $name !== '' ? $name : $this->companyPersonaName();
    }

    /**
     * First name for the {client_first_name} tag. Follows the same
     * named-contact rule as the greeting: the primary contact's first
     * name when one exists, otherwise the company-team persona so the
     * tag never renders empty.
     */
    public function recipientFirstName(): string
    {
        if ($this->isDirectRecipient()) {
            return $this->companyPersonaName() ?: parent::recipientFirstName();
        }

        $primary = $this->primaryContact();
        $first   = $primary ? trim((string) ($primary->first_name ?? '')) : '';

        return $first !== '' ? $first : $this->companyPersonaName();
    }

    /**
     * Identity for admin-facing notifications: the contact and the
     * company together ("Jane Smith of Acme Corp") so the business
     * sees who acted and on which account at a glance. A contactless
     * company is just the company name (no greeting persona here),
     * and a contact with no company falls back to the contact name.
     */
    public function recipientFullLabel(): string
    {
        if ($this->isDirectRecipient()) {
            return $this->companyPersonaName() ?: parent::recipientName();
        }

        $contact = $this->contactName();
        $company = trim((string) ($this->title ?? ''));

        if ($contact !== '' && $company !== '') {
            return $contact . ' of ' . $company;
        }

        if ($contact !== '') {
            return $contact;
        }

        return $company !== '' ? $company : $this->recipientName();
    }

    public function recipientLastName(): string
    {
        if ($this->isDirectRecipient()) {
            return parent::recipientLastName();
        }

        if ($this->contactSuppliesIdentity()) {
            return trim((string) ($this->primaryContact()->last_name ?? ''));
        }

        return '';
    }

    // -- Lookups

    public static function companyTypes(): array
    {
        return [
            'llc'         => 'LLC',
            'corporation' => 'Corporation',
            'partnership' => 'Partnership',
            'sole'        => 'Sole Proprietorship',
            'government'  => 'Government Agency',
            'other'       => 'Other',
        ];
    }

    public function relations(): array
    {
        if (!$this->id) {
            return [];
        }

        return CompanyRelation::repo()
            ?->findByClientId($this->id) ?? [];
    }

    // -- Validators (complex logic)

    protected function validateEinTin(mixed $value): true|ValidationError
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        $digits = preg_replace('/\D+/', '', $value);

        if (strlen($digits) !== 9) {
            return ValidationError::warning(
                'ein_tin',
                'EIN/TIN typically has exactly 9 digits -- saved anyway.'
            );
        }

        return true;
    }

    protected function validateFax(mixed $value): true|ValidationError
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        $digits = preg_replace('/\D+/', '', $value);

        if (strlen($digits) < 10 || strlen($digits) > 15) {
            return ValidationError::validation(
                field: 'fax',
                message: 'Fax number must be 10-15 digits.',
            );
        }

        return true;
    }

    protected function validateCompanyType(mixed $value): true|ValidationError
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        if (!array_key_exists($value, self::companyTypes())) {
            return ValidationError::validation(
                field: 'company_type',
                message: 'Please select a valid company type.',
            );
        }

        return true;
    }

    // -- Sanitizer override for company_type (sanitize_key)

    protected function sanitizeCompanyType(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return $v === '' ? null : sanitize_key($v);
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return CommercialClientRepository::class;
    }
}
