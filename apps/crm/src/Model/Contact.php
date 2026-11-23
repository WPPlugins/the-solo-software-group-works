<?php
// src/Model/Contact.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\ContactRepository;
use TSSG\Works\Service\HasSmsConsent;
use TSSG\Works\Service\TracksSmsConsent;
use TSSG\Works\Crm\Traits\HasMarketingConsent;
use TSSG\Works\Crm\Traits\ResetsEmailVerification;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;

/**
 * Contact -- a person associated with a commercial client.
 *
 * Each contact verifies its own email and holds its own SMS
 * consent tier. One contact per client can be marked as primary,
 * and that contact is usually the number a commercial client's
 * texts actually reach, so its tier is what gates those sends.
 */
final class Contact extends AbstractModel implements HasSmsConsent
{
    use HasMarketingConsent;
    use ResetsEmailVerification;
    use TracksSmsConsent;

    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'first_name', 'last_name', 'title', 'email', 'phone',
            'fax'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'first_name' => 'text',
            'last_name'  => 'text',
            'title'      => 'text',
            'email'      => 'email',
            'phone'      => 'text',
            'fax'        => 'text',
            'is_primary' => 'bool',
            'marketing_optin' => 'bool',
            'sort_order'  => 'count',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'first_name' => ['max_length' => 100],
            'last_name'  => ['max_length' => 100],
            'title'      => ['max_length' => 100],
        ];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    protected function setAutoFields(): void
    {
        parent::setAutoFields();
        $this->setCleanPhone();
        $this->resetVerificationIfEmailChanged();
        $this->ensurePublicToken();
        $this->ensureMarketingOptinDefault();
    }

    /**
     * Digits only, matching the clients table and every consumer
     * of the column. Inbound keyword matching compares digits, so
     * a contact without this is unreachable by a STOP sent from
     * its own handset.
     */
    protected function setCleanPhone(): void
    {
        $this->phone_clean = !empty($this->phone)
            ? preg_replace('/\D+/', '', $this->phone)
            : null;
    }

    /**
     * A contact speaks for itself: it holds the number, so its
     * own tier is the one that gates a send to it.
     */
    public function recipientSmsConsentTier(): string
    {
        return $this->smsConsentTier();
    }

    // -- Display

    public function fullName(): string
    {
        $first = $this->first_name ?? '';
        $last  = $this->last_name  ?? '';
        $name  = trim("$first $last");

        return $name ?: 'Unnamed Contact';
    }

    public function displayLabel(): string
    {
        $name  = $this->fullName();
        $title = $this->title ?? '';

        if ($title && $name !== 'Unnamed Contact') {
            return "$name ($title)";
        }

        return $name;
    }

    public function isPrimary(): bool
    {
        return (bool) ($this->is_primary ?? false);
    }

    // -- A record's contact

    /**
     * The contact a record of $clientId names, or null where it is
     * another client's, in the trash or gone. A document's Attention
     * line, its recipient and the save of its contact all read
     * through here: the picker offers the client's own contacts, and
     * a contact id posted beside it sent one client's invoice to
     * another client's contact (security pass 5, R8a F5, R11 4).
     */
    public static function ofClient(mixed $contactId, mixed $clientId): ?self
    {
        $contactId = (int) $contactId;
        $clientId  = (int) $clientId;
        if ($contactId <= 0 || $clientId <= 0) {
            return null;
        }

        $contact = self::find($contactId);

        return ($contact instanceof self && !$contact->isDeleted() && (int) $contact->client_id === $clientId)
            ? $contact
            : null;
    }

    // -- Validators (complex, non-declarative)

    protected function validateEmail(mixed $value): true|ValidationError
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        if (filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) {
            return ValidationError::validation(
                field: 'email',
                message: 'Please enter a valid email address.',
            );
        }

        return true;
    }

    protected function validatePhone(mixed $value): true|ValidationError
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        $digits = preg_replace('/\D+/', '', $value);

        if (strlen($digits) < 10) {
            return ValidationError::validation(
                field: 'phone',
                message: 'Phone number must contain at least 10 digits.',
            );
        }

        if (strlen($digits) > 15) {
            return ValidationError::validation(
                field: 'phone',
                message: 'Phone number is too long.',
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

    // -- Repo

    protected static function repositoryClass(): string
    {
        return ContactRepository::class;
    }
}
