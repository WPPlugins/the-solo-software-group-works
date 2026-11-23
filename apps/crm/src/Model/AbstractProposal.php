<?php
// src/Model/AbstractProposal.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Data\Currencies;
use TSSG\Works\Model\Traits\HasCurrency;
use TSSG\Works\Model\Traits\HasReferenceNumber;
use TSSG\Works\Model\Traits\HasTitleOwnership;
use TSSG\Works\Crm\Repository\AbstractProposalRepository;
use TSSG\Works\Service\HasScheduledMessages;
use TSSG\Works\Crm\Service\DocumentTax;
use TSSG\Works\Crm\Service\ProposalService;
use TSSG\Works\Crm\Traits\CarriesDocumentTax;
use TSSG\Works\Crm\Traits\NamesClientContact;
use TSSG\Works\Service\SchedulesMessages;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ActivityLog;

/**
 * Abstract Proposal -- shared base for Quote, Estimate,
 * CustomProposal.
 *
 * Single DB table with a type discriminator. Handles status
 * transitions, total computation from line items, public
 * token generation, addendum chain traversal, and reference
 * number generation.
 */
abstract class AbstractProposal extends AbstractModel implements HasScheduledMessages
{
    use HasDateFilter;
    use HasTitleOwnership;
    use HasReferenceNumber;
    use HasCurrency;
    use SchedulesMessages;
    use CarriesDocumentTax;
    use NamesClientContact;

    protected static string $uploadDir = 'proposals';

    /** Set by setAutoFields() when this save moved a sent proposal to revised. */
    private bool $revisedThisSave = false;

    /** Concrete subclasses set this */
    public const TYPE = '';

    // -- Status constants

    public const STATUS_DRAFT    = 'draft';
    public const STATUS_SENT     = 'sent';
    public const STATUS_VIEWED   = 'viewed';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_REVISED  = 'revised';
    public const STATUS_EXPIRED  = 'expired';
    
    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'title', 'client_id', 'contact_id', 'personal_note',
            'start_date', 'end_date', 'description', 'terms_override',
            'expiry_date', 'expiry_reminder_days', 'followup_days'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'description'        => 'plaintext',
            'personal_note'      => 'plaintext',
            'terms_override'     => 'html',
            'reject_reason'      => 'plaintext',
            'currency'           => 'currency_code',
            'start_date'         => 'date',
            'end_date'           => 'date',
            'expiry_date'        => 'date',
            'discount_is_percent' => 'bool',
            'deposit_is_percent' => 'bool',
            'discount_amount'    => 'money',
            'deposit_amount'     => 'money',
            'subtotal'           => 'money',
            'tax_amount'         => 'money',
            'total'              => 'money',
            'prepared_by'        => 'fk',
            'client_id'          => 'fk',
            'contact_id'         => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'title'         => ['max_length' => 255],
            'description'   => ['max_length' => 50000],
            'personal_note' => ['max_length' => 5000],
            'status' => [
                'in' => fn() => array_keys(self::statuses()),
                'in_message' => 'Please select a valid status.',
            ],
            'tax_rate' => [
                'min_value' => 0,
                'max_value' => 100,
                'range_message' => 'Tax rate must be between 0 and 100 (e.g. 8.5 for 8.5%).',
            ],
            'expiry_date' => ['date' => true, 'date_message' => 'Please enter a valid expiration date.'],
        ];
    }

    // -- HasReferenceNumber config

    protected function referencePrefix(): string
    {
        return match ($this->type) {
            'quote'        => 'QUO',
            'estimate'     => 'EST',
            'custom'       => 'PROP',
            'service_plan' => 'PLAN',
            default        => 'PROP',
        };
    }

    // -- Model label (STI type-aware)

    public function modelLabel(): string
    {
        return $this->typeLabel();
    }

    // -- Lookup

    /**
     * STI factory: instantiate the correct subclass from a
     * raw DB row.
     */
    public static function fromRow(array $row): static
    {
        return match ($row['type'] ?? '') {
            Estimate::TYPE       => new Estimate($row),
            CustomProposal::TYPE => new CustomProposal($row),
            ServicePlan::TYPE    => new ServicePlan($row),
            default              => new Quote($row),
        };
    }

    public static function resolveById(?int $id): ?self
    {
        if (!$id) {
            return null;
        }

        $repo = Quote::repo();
        if (!$repo) {
            return null;
        }

        $row = $repo->findActiveRawById($id);
        return $row ? self::fromRow($row) : null;
    }

    // -- Display helpers

    /**
     * Label for the sidebar info panel's total row. A plan's line
     * items are rate estimates until the visits bill, so its figure
     * reads as an estimate rather than a fixed total.
     */
    public function totalInfoLabel(): string
    {
        return $this->type === ServicePlan::TYPE ? 'Est. Total' : 'Total';
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            Quote::TYPE          => 'Quote',
            Estimate::TYPE       => 'Estimate',
            CustomProposal::TYPE => 'Custom Proposal',
            ServicePlan::TYPE    => 'Service Plan',
            default              => ucfirst($this->type ?? ''),
        };
    }

    /**
     * Client-facing noun for the document, used in client
     * notifications so the recipient sees "your quote" rather
     * than the internal title. Custom proposals read as the
     * generic "proposal". Service plans sign as agreements, so
     * the trade word leads.
     */
    public function documentNoun(): string
    {
        return match ($this->type) {
            Quote::TYPE       => 'quote',
            Estimate::TYPE    => 'estimate',
            ServicePlan::TYPE => 'service agreement',
            default           => 'proposal',
        };
    }

    public function preparerName(): string
    {
        $id = (int) ($this->prepared_by ?? 0);
        return $id > 0 ? $this->resolveAdminName($id) : '';
    }

    // -- Type behavior flags (override in subclasses)

    public function requiresSignature(): bool
    {
        return true;
    }

    public function requiresLineItems(): bool
    {
        return true;
    }

    /**
     * Deposit modes this type offers beyond none. An empty array
     * means the type carries no deposit at all, which is what the
     * edit controller checks before seeding deposit defaults.
     */
    public function depositModes(): array
    {
        return $this->requiresLineItems()
            ? ['flat', 'percent']
            : ['flat'];
    }

    /**
     * Settings key suffix for type-specific terms.
     */
    public function getTermsSettingKey(): string
    {
        // At draft creation the terms seed runs before the type
        // attribute is persisted, so $this->type can be empty and would
        // otherwise always resolve to the general key. Fall back to the
        // class type constant.
        $type = $this->type ?: static::TYPE;

        return match ($type) {
            'quote'        => SettingKeys::TERMS_QUOTE,
            'estimate'     => SettingKeys::TERMS_ESTIMATE,
            'custom'       => SettingKeys::TERMS_CUSTOM,
            'service_plan' => SettingKeys::TERMS_SERVICE_PLAN,
            default        => SettingKeys::TERMS_GENERAL,
        };
    }

    /**
     * Resolved terms: per-proposal override, then
     * type-specific setting, then general terms.
     */
    public function defaultTerms(): string
    {
        $typeTerms = Settings::string($this->getTermsSettingKey(), '');
        if (!empty(trim($typeTerms))) {
            return $typeTerms;
        }

        return Settings::string(SettingKeys::TERMS_GENERAL, '');
    }

    // -- Seeded defaults

    /**
     * The value a new draft is given for a field: the site
     * defaults AbstractProposalEditController::afterPrefill() and
     * setAutoFields() seed at creation. Null for a field nothing
     * seeds. A preset fills a field still holding this value as
     * if it were empty, and undoing that apply puts it back.
     * Dates count from the day the draft was created, which is
     * the day afterPrefill() seeded them.
     */
    public function seededDefault(string $field): mixed
    {
        return match ($field) {
            'terms_override'       => $this->defaultTerms(),
            'tax_rate'             => $this->seededTaxRate(),
            'expiry_reminder_days' => self::positiveOr(
                Settings::int(SettingKeys::DEFAULT_EXPIRY_REMINDER_DAYS, 2), 2
            ),
            'followup_days'        => self::positiveOr(
                Settings::int(SettingKeys::DEFAULT_FOLLOWUP_DAYS, 7), 7
            ),
            'expiry_date'          => self::seededExpiryDate($this->creationDate()),
            'end_date'             => $this->creationDate(),
            default                => null,
        };
    }

    /**
     * The local date this record was created, or today for one not
     * saved yet. created_at is stamped with the site's local time.
     */
    private function creationDate(): string
    {
        $created = (string) ($this->created_at ?? '');

        return $created !== '' ? substr($created, 0, 10) : current_time('Y-m-d');
    }

    /**
     * Whether a field still holds its seeded default, so a preset
     * may replace it. A field with no seeded default never does.
     */
    public function holdsSeededDefault(string $field): bool
    {
        $default = $this->seededDefault($field);
        $current = $this->$field ?? null;

        if ($default === null || $current === null || $current === '') {
            return false;
        }

        return match ($field) {
            'tax_rate'       => abs((float) $current - (float) $default) < 0.00005,
            'terms_override' => trim((string) $current) === trim((string) $default),
            default          => (string) $current === (string) $default,
        };
    }

    /**
     * Tax rate a draft starts with: its client's own where they
     * carry one, else the business default, none while tax is off
     * (DocumentTax, which seeds it on the first save).
     */
    private function seededTaxRate(): float
    {
        return (float) DocumentTax::forClient($this->client_id ? (int) $this->client_id : null)['rate'];
    }

    /**
     * Expiry a draft created on $created starts with. A "No
     * default" setting (0) still gets 30 days, which is what
     * setAutoFields() seeds on the first save.
     */
    private static function seededExpiryDate(string $created): string
    {
        $days = self::positiveOr(Settings::int(SettingKeys::DEFAULT_EXPIRY_DAYS, 30), 30);

        return gmdate('Y-m-d', strtotime('+' . $days . ' days', strtotime($created)));
    }

    private static function positiveOr(int $value, int $fallback): int
    {
        return $value > 0 ? $value : $fallback;
    }

    // -- Status helpers

    public static function statuses(): array
    {
        return [
            self::STATUS_DRAFT    => 'Draft',
            self::STATUS_SENT     => 'Sent',
            self::STATUS_VIEWED   => 'Viewed',
            self::STATUS_ACCEPTED => 'Accepted',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_REVISED  => 'Revised',
            self::STATUS_EXPIRED  => 'Expired',
        ];
    }

    public function isLocked(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
    }

    public function canSend(): bool
    {
        return !empty($this->client_id)
            && in_array($this->status, [
                self::STATUS_DRAFT,
                self::STATUS_REVISED,
            ], true);
    }

    public function canResend(): bool
    {
        return in_array($this->status, [
            self::STATUS_SENT,
            self::STATUS_VIEWED,
        ], true);
    }

    /** Sent or viewed, not expired, and, for a change order, written on the agreement as it stands (isOvertaken()). */
    public function canAccept(): bool
    {
        return $this->awaitsAnswer() && !$this->isOvertaken();
    }

    /** An overtaken change order may still be declined. */
    public function canReject(): bool
    {
        return $this->awaitsAnswer();
    }

    private function awaitsAnswer(): bool
    {
        return in_array($this->status, [
            self::STATUS_SENT,
            self::STATUS_VIEWED,
        ], true) && !$this->isExpired();
    }

    /**
     * A change order another has overtaken: a sibling of the same
     * original was accepted after this one was written, so the
     * agreement it was built on is gone, and accepting it would bill
     * against that old agreement. Two change orders out at once, or a
     * declined one sent again after another was accepted, reached it,
     * and the order of the client's answers decided whether accepted
     * work was billed (pass 5 of the security review). Every way in
     * asks canAccept(): the client's link, signing in person and a
     * visit's field action.
     */
    public function isOvertaken(): bool
    {
        if (!$this->isAddendum() || empty($this->created_at)) {
            return false;
        }

        $repo = static::repo();
        if (!$repo) {
            return false;
        }

        foreach ($repo->findByParent((int) $this->parent_id) as $sibling) {
            if ((int) $sibling->id !== (int) $this->id
                && !empty($sibling->accepted_at)
                && (string) $sibling->accepted_at > (string) $this->created_at
            ) {
                return true;
            }
        }

        return false;
    }

    public function canRevise(): bool
    {
        return in_array($this->status, [
            self::STATUS_SENT,
            self::STATUS_VIEWED,
            self::STATUS_REJECTED,
            self::STATUS_EXPIRED,
        ], true);
    }

    public function canCreateAddendum(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
    }

    /**
     * Transition to revised if proposal is in a revisable
     * state. Called by line item handlers when child records
     * change.
     */
    public function reviseIfNeeded(): bool
    {
        if (!in_array($this->status, [
            self::STATUS_SENT,
            self::STATUS_VIEWED,
            self::STATUS_REJECTED,
        ], true)) {
            return false;
        }

        $this->status = self::STATUS_REVISED;
        $this->save();

        return true;
    }

    public function isExpired(): bool
    {
        if (!$this->expiry_date) {
            return false;
        }

        return strtotime($this->expiry_date) < strtotime(current_time('mysql'));
    }

    // -- Public token and URL

    public function publicUrl(): string
    {
        if (!$this->public_token) {
            return '';
        }

        return home_url(user_trailingslashit('tssg/proposal/' . $this->public_token));
    }

    /**
     * Page slug segment for a proposal type. Underscored types map
     * to hyphenated slugs (service_plan -> tssg-proposal-service-plan),
     * so the type value can never be concatenated into a slug directly.
     */
    public static function slugForType(string $type): string
    {
        return 'tssg-proposal-' . str_replace('_', '-', $type);
    }

    /**
     * Admin edit URL for this proposal, used in admin
     * notifications so the recipient can open the record
     * directly. Empty for an unsaved record.
     */
    public function adminEditUrl(): string
    {
        if (!$this->id) {
            return '';
        }

        return admin_url(
            'admin.php?page=' . self::slugForType((string) $this->type)
            . '&id=' . $this->id
        );
    }

    // -- Versioning / addendum chain

    public function isAddendum(): bool
    {
        return $this->parent_id !== null;
    }

    public function isOriginal(): bool
    {
        return $this->parent_id === null;
    }

    public function parent(): ?self
    {
        if (!$this->parent_id) {
            return null;
        }

        return static::find($this->parent_id);
    }

    public function addendums(): array
    {
        if (!$this->id || $this->isAddendum()) {
            return [];
        }

        $repo = static::repo();
        return $repo ? $repo->findByParent($this->id) : [];
    }

    public function latestVersion(): int
    {
        $addendums = $this->addendums();
        if (empty($addendums)) {
            return $this->version ?? 1;
        }

        return max(array_map(fn($a) => $a->version ?? 1, $addendums));
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->type && static::TYPE) {
            $this->type = static::TYPE;
        }

        if (!$this->id && !$this->prepared_by) {
            $this->prepared_by = get_current_user_id() ?: null;
        }

        if (!$this->id && empty($this->status)) {
            $this->status = 'draft';
        }

        if (!$this->id && empty($this->reference_number)) {
            $this->reference_number = $this->generateReferenceNumber();
        }

        // Default expiry and reminder for new proposals. The same
        // values afterPrefill() seeds through the edit screen, so a
        // record made another way (the assistant) starts identical
        // and a preset recognises its defaults the same way.
        if (!$this->id) {
            if (empty($this->expiry_date)) {
                $this->expiry_date = $this->seededDefault('expiry_date');
            }
            if ($this->expiry_reminder_days === null) {
                $this->expiry_reminder_days = $this->seededDefault('expiry_reminder_days');
            }
            if ($this->followup_days === null) {
                $this->followup_days = $this->seededDefault('followup_days');
            }
            if (empty($this->deposit_due)) {
                $this->deposit_due = 'immediately';
            }
        }

        // The rate a new proposal starts with, and a change of
        // client on one not sent yet (DocumentTax).
        $this->noteTaxBeforeSave();

        $this->applyTitleOwnership();

        // Auto-transition to revised on user edits
        if (
            $this->id
            && in_array($this->status, [
                self::STATUS_SENT,
                self::STATUS_VIEWED,
                self::STATUS_REJECTED,
            ], true)
            && $this->hasUserFieldChanges()
        ) {
            $this->status = self::STATUS_REVISED;
        }

        // Noted here, because save() copies the new values over
        // original before afterSave() runs. reviseIfNeeded() sets
        // the status before it saves, so it lands here too.
        $this->revisedThisSave = $this->id
            && $this->status === self::STATUS_REVISED
            && in_array($this->original['status'] ?? null, [
                self::STATUS_SENT,
                self::STATUS_VIEWED,
                self::STATUS_REJECTED,
            ], true);
    }

    // -- afterSave (title ownership flag reset, revision log)

    protected function afterSave(): void
    {
        $this->resetTitleOwnershipFlag();

        if ($this->revisedThisSave) {
            $this->revisedThisSave = false;
            $this->logRevision();
        }

        $this->settleTaxAfterSave();
    }

    protected function recomputeTaxTotals(): void
    {
        ProposalService::recomputeTotals($this);
    }

    /**
     * Record the move to revised. The client's link stops taking
     * a signature at this point, and without an entry nothing
     * tells the operator why the proposal has to go out again.
     */
    private function logRevision(): void
    {
        $client = $this->client_id
            ? AbstractClient::resolveById((int) $this->client_id)
            : null;

        ActivityLog::recordAdmin(
            $this,
            ProposalActivityLog::ACTION_REVISED,
            ($this->reference_number ?? $this->id)
                . ' changed after sending; send it again so the client can accept it',
            ['links' => ProposalService::proposalAndClientLinks($this, $client)]
        );
    }

    // -- Draft promotion

    protected function meetsMinimumCriteria(): bool
    {
        return !empty($this->client_id);
    }

    public function hasLineItems(): bool
    {
        return count($this->lineItems()) > 0;
    }

    /**
     * The preset bar retires once a proposal carries line items;
     * applying a preset past that point would clobber real work.
     * CustomProposal overrides this (it fills from a description /
     * uploaded files rather than line items).
     */
    public function hasPresetableContent(): bool
    {
        return $this->hasLineItems();
    }

    /**
     * Expiry / reminder / follow-up option lists, shared between the
     * proposal editor (proposal-terms) and the Settings > Documents
     * defaults so the two never drift. Keys are day counts; each view
     * wraps its own "none" / "custom" options around these.
     *
     * @return array<int,string>
     */
    public static function expiryPresetOptions(): array
    {
        return [
            7  => '7 Days',
            14 => '14 Days',
            30 => '30 Days',
            60 => '60 Days',
            90 => '90 Days',
        ];
    }

    /** @return array<int,string> */
    public static function followupOptions(): array
    {
        return [
            3  => '3 days after sending',
            5  => '5 days after sending',
            7  => '7 days after sending',
            14 => '14 days after sending',
        ];
    }

    /** @return array<int,string> */
    public static function expiryReminderOptions(): array
    {
        return [
            1 => '1 day before',
            2 => '2 days before',
            3 => '3 days before',
            5 => '5 days before',
            7 => '7 days before',
        ];
    }

    // -- Read-only enforcement

    /**
     * Fields writable even on locked (accepted) proposals.
     */
    private const SYSTEM_WRITABLE = [
        'status', 'accepted_at', 'rejected_at', 'expired_at',
        'viewed_at', 'sent_at', 'reject_reason',
        'client_signature', 'client_signed_at', 'client_signed_ip',
        'client_signed_ua', 'client_printed_name',
        'public_token', 'admin_signature',
        'subtotal', 'tax_amount', 'total',
        'provision_intent', 'provision_service_id', 'provisioned_at',
        'setup_invoice_id',
    ];

    /**
     * Fields the client can change on the live public page
     * (applying or removing a promo code) without it counting
     * as an admin revision. The discount is reflected at the
     * same link, so it must not invalidate the proposal.
     */
    private const CLIENT_WRITABLE = [
        'discount_code', 'discount_amount', 'discount_is_percent',
    ];

    /**
     * Fields an admin can change on a sent proposal without it
     * counting as a revision. They schedule this proposal's own
     * follow-up and expiry reminders and never reach the document
     * the client signs. The edit page's schedule guard resets
     * them on load as expiry nears, which must not take the
     * client's signature form away.
     */
    private const NON_REVISING = [
        'followup_days', 'expiry_reminder_days',
    ];

    /**
     * Block field edits on locked proposals unless the field
     * is system-writable.
     */
    public function validateField(string $key, mixed $value): true|ValidationError
    {
        if ($this->isLocked() && !in_array($key, self::SYSTEM_WRITABLE, true)) {
            return ValidationError::validation(
                field:   $key,
                message: 'This proposal is locked and cannot be edited.',
            );
        }

        return parent::validateField($key, $value);
    }

    // -- Validators (complex, non-declarative)

    protected function validateCurrency(mixed $value): true|ValidationError
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        $code = strtoupper(trim((string) $value));

        if (!array_key_exists($code, Currencies::all())) {
            return ValidationError::validation(
                field:   'currency',
                message: 'Please select a valid currency code.',
            );
        }

        return true;
    }

    // -- User field change detection

    /**
     * Check if any user-facing field was modified. Ignores
     * system-writable fields and timestamps so system code
     * can save without triggering a revised status.
     */
    private function hasUserFieldChanges(): bool
    {
        $ignore = array_merge(
            self::SYSTEM_WRITABLE,
            self::CLIENT_WRITABLE,
            self::NON_REVISING,
            ['updated_at', 'created_at', 'draft']
        );

        foreach ($this->attributes as $key => $value) {
            if (in_array($key, $ignore, true)) {
                continue;
            }

            $original = $this->original[$key] ?? null;

            if ($original != $value) {
                return true;
            }
        }

        return false;
    }

    // -- Filter metadata

    public static function getAvailableFilters(): array
    {
        return [
            'status', 'type',
            'created_at_range', 'updated_at_range',
        ];
    }

    public static function types(): array
    {
        return [
            'quote'        => 'Quote',
            'estimate'     => 'Estimate',
            'custom'       => 'Custom Proposal',
            'service_plan' => 'Service Plan',
        ];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status'           => static::statuses(),
            'type'             => self::filterTypes(),
            'created_at_range' => static::getDateRangeOptions(),
            'updated_at_range' => static::getDateRangeOptions(),
            default            => [],
        };
    }

    /**
     * The type filter's choices. Service plans are a paid module,
     * so a build without them does not offer a type it cannot hold.
     */
    private static function filterTypes(): array
    {
        $types = static::types();

        if (!Access::carries(Access::FEATURE_SERVICE_PLANS)) {
            unset($types['service_plan']);
        }

        return $types;
    }

    // -- HasScheduledMessages

    /**
     * Two schedules: proposal-followup (N days after sent_at)
     * and proposal-expiring (N days before expiry_date).
     */
    public function desiredSchedules(): array
    {
        if ($this->draft) {
            return [];
        }

        if (!in_array((string) $this->status, ['sent', 'viewed'], true)) {
            return [];
        }

        if (empty($this->sent_at) || empty($this->client_id)) {
            return [];
        }

        $client = AbstractClient::resolveById((int) $this->client_id);
        if (!$client) {
            return [];
        }

        $clientSide = ProposalService::resolveRecipient($this, $client);
        if (!$clientSide) {
            return [];
        }

        $entries = [];
        $context = [
            'proposal_id' => (int) $this->id,
            'client_id'   => (int) $this->client_id,
        ];

        $followupDays = (int) ($this->followup_days
            ?? Settings::get(SettingKeys::DEFAULT_FOLLOWUP_DAYS, 7));

        $expiryTs = $this->expiry_date
            ? strtotime((string) $this->expiry_date)
            : null;

        // proposal-followup
        if ($followupDays > 0) {
            $when = gmdate(
                'Y-m-d 09:00:00',
                strtotime("+{$followupDays} days", strtotime((string) $this->sent_at))
            );

            if (!$expiryTs || strtotime($when) <= $expiryTs) {
                $entries[] = [
                    'slug'          => 'proposal-followup',
                    'scheduled_for' => $when,
                    'context'       => $context,
                    'recipient'     => $clientSide,
                    'gate'          => [ProposalService::class, 'stillPending'],
                ];
            }
        }

        // proposal-expiring
        $reminderDays = (int) ($this->expiry_reminder_days ?? 0);
        if ($expiryTs && $reminderDays > 0) {
            $when = gmdate(
                'Y-m-d 09:00:00',
                strtotime("-{$reminderDays} days", $expiryTs)
            );

            if (strtotime($when) >= time()) {
                $entries[] = [
                    'slug'          => 'proposal-expiring',
                    'scheduled_for' => $when,
                    'context'       => $context,
                    'recipient'     => $clientSide,
                    'gate'          => [ProposalService::class, 'stillPending'],
                ];
            }
        }

        return $entries;
    }

    public function defaultRecipient(): ?object
    {
        $client = $this->client_id
            ? AbstractClient::resolveById((int) $this->client_id)
            : null;
        return $client
            ? ProposalService::resolveRecipient($this, $client)
            : null;
    }
    
    /** @return \TSSG\Works\Crm\Model\ProposalLineItem[] */
    public function lineItems(): array
    {
        return $this->id
            ? ProposalLineItem::findByProposal($this->id)
            : [];
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return AbstractProposalRepository::class;
    }

    /**
     * The title as someone typed it, or null when it is blank or the
     * default a new proposal receives ('Quote for <client>'), so a
     * record made from the proposal takes its own default instead.
     */
    public function carriedTitle(): ?string
    {
        $title = trim((string) ($this->title ?? ''));
        if ($title === '') {
            return null;
        }

        foreach (['Quote for', 'Estimate for', 'Custom Proposal for'] as $prefix) {
            if (stripos($title, $prefix) === 0) {
                return null;
            }
        }

        return $title;
    }
}
