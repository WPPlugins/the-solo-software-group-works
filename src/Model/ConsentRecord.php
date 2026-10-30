<?php
// src/Model/ConsentRecord.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\ConsentRecordRepository;

/**
 * One consent event, written once and never changed.
 *
 * Written by ConsentLedger and nothing else. Read-only from the
 * UI: delete and forceDelete both refuse, and no retention task
 * touches the table, because a consent record has to outlive both
 * the client row and the four-year TCPA window.
 *
 * Identity fields are a snapshot, not a reference. subject_id and
 * client_id are plain integers with no foreign key, so a purged
 * client leaves the evidence standing.
 */
class ConsentRecord extends AbstractModel
{
    public const TYPE_SMS           = 'sms';
    public const TYPE_SMS_MARKETING = 'sms_marketing';
    public const TYPE_MARKETING     = 'marketing';

    public const EVENT_GRANTED = 'granted';
    public const EVENT_REVOKED = 'revoked';

    public const METHOD_TOKEN_LINK       = 'token_link';
    public const METHOD_INBOUND_SMS      = 'inbound_sms';
    public const METHOD_OPTIN_LINK       = 'optin_link';
    public const METHOD_UNSUBSCRIBE_LINK = 'unsubscribe_link';
    public const METHOD_NUMBER_CHANGED   = 'number_changed';
    public const METHOD_STAFF_PROFILE    = 'staff_profile';
    public const METHOD_ADMIN_ATTESTED   = 'admin_attested';
    public const METHOD_CLIENT_PAGE      = 'client_page';

    public const SUBJECT_CLIENT  = 'client';
    public const SUBJECT_CONTACT = 'contact';
    public const SUBJECT_USER    = 'user';

    /**
     * What was agreed to. Three values rather than a type paired
     * with a tier: the row is read by a human answering a
     * complaint, and combining two fields to get one fact is how
     * that answer goes wrong.
     */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_SMS           => 'Service texts',
            self::TYPE_SMS_MARKETING => 'Promotional texts',
            self::TYPE_MARKETING     => 'Marketing email',
        ];
    }

    public static function eventLabels(): array
    {
        return [
            self::EVENT_GRANTED => 'Granted',
            self::EVENT_REVOKED => 'Revoked',
        ];
    }

    /**
     * How the event was captured, phrased as evidence rather than
     * as a code path. These strings are read by someone answering
     * a complaint, so they describe what the subscriber did.
     */
    public static function methodLabels(): array
    {
        return [
            self::METHOD_TOKEN_LINK       => 'Opt-in form from emailed link',
            self::METHOD_INBOUND_SMS      => 'Keyword replied by text',
            self::METHOD_OPTIN_LINK       => 'Subscription page',
            self::METHOD_UNSUBSCRIBE_LINK => 'Unsubscribe page',
            self::METHOD_NUMBER_CHANGED   => 'Phone number changed',
            self::METHOD_STAFF_PROFILE    => 'Ticked on own profile',
            self::METHOD_ADMIN_ATTESTED   => 'Given at intake, under business attestation',
            self::METHOD_CLIENT_PAGE      => 'Opt-in box on a client page',
        ];
    }

    public static function subjectLabels(): array
    {
        return [
            self::SUBJECT_CLIENT  => 'Client',
            self::SUBJECT_CONTACT => 'Contact',
            self::SUBJECT_USER    => 'Team member',
        ];
    }

    public function typeLabel(): string
    {
        return self::typeLabels()[$this->consent_type] ?? 'Unknown';
    }

    public function eventLabel(): string
    {
        return self::eventLabels()[$this->event] ?? 'Granted';
    }

    public function methodLabel(): string
    {
        return self::methodLabels()[$this->method] ?? 'Unknown';
    }

    public function subjectLabel(): string
    {
        return self::subjectLabels()[$this->subject_type] ?? 'Client';
    }

    /**
     * Badge class for the event column.
     *
     * Reuses the inbound log's opted-in and opted-out colours
     * rather than adding a near-identical pair. Granted and
     * revoked are the same two states under different names, and
     * one definition cannot drift from the other.
     */
    public function eventBadgeClass(): string
    {
        return $this->event === self::EVENT_REVOKED
            ? 'tssg-badge-action-opted_out'
            : 'tssg-badge-action-opted_in';
    }

    public function formattedOccurredAt(): string
    {
        return $this->occurred_at
            ? gmdate('M j, Y g:i A', strtotime($this->occurred_at))
            : '--';
    }

    /** Who the event concerns, falling back through the snapshot. */
    public function subjectDisplay(): string
    {
        $name = trim((string) ($this->subject_name ?? ''));
        if ($name !== '') {
            return $name;
        }

        $email = trim((string) ($this->subject_email ?? ''));
        if ($email !== '') {
            return $email;
        }

        $phone = trim((string) ($this->subject_phone ?? ''));

        return $phone !== '' ? $phone : 'Unknown';
    }

    /** The channel address consent was given for. */
    public function contactPoint(): string
    {
        return $this->consent_type === self::TYPE_MARKETING
            ? trim((string) ($this->subject_email ?? ''))
            : trim((string) ($this->subject_phone ?? ''));
    }

    public function getTitle(): string
    {
        return $this->eventLabel() . ': ' . $this->subjectDisplay();
    }

    // -- Write-once guards

    public function delete(): bool
    {
        return false;
    }

    public function forceDelete(): bool
    {
        return false;
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Filters for the Logs hub Consent tab

    public static function getAvailableFilters(): array
    {
        return ['consent_type', 'event', 'method', 'subject_type'];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'consent_type' => self::typeLabels(),
            'event'        => self::eventLabels(),
            'method'       => self::methodLabels(),
            'subject_type' => self::subjectLabels(),
            default        => [],
        };
    }

    protected static function repositoryClass(): string
    {
        return ConsentRecordRepository::class;
    }
}
