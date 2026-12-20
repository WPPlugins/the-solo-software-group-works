<?php
// src/Model/AbstractClient.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Data\Currencies;
use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Mail\Bounces;
use TSSG\Works\Crm\Repository\AbstractClientRepository;
use TSSG\Works\Crm\Repository\ContactRepository;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Service\HasSmsConsent;
use TSSG\Works\Service\TracksSmsConsent;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Crm\Traits\HasAddresses;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Crm\Traits\HasMarketingConsent;
use TSSG\Works\Crm\Traits\NamesTaxRate;
use TSSG\Works\Traits\HasStatusTrait;
use TSSG\Works\Crm\Traits\ResetsEmailVerification;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;

/**
 * Abstract Client -- shared base for ResidentialClient,
 * CommercialClient.
 *
 * Single DB table with a type discriminator. Handles
 * currency resolution, verification resets, public token
 * generation, and marketing opt-in defaults.
 *
 * SMS consent moves on save through TracksSmsConsent, so an
 * import, the wizard, the assistant, and the autosave field all
 * reach the same rules without each remembering to.
 */
abstract class AbstractClient extends AbstractModel implements HasSmsConsent
{
    use HasAddresses;
    use HasStatusTrait;
    use HasDateFilter;
    use HasMarketingConsent;
    use NamesTaxRate;
    use ResetsEmailVerification;
    use TracksSmsConsent;

    protected static string $uploadDir = 'clients';

    /**
     * A client's hard delete takes its meetings' calendar rows
     * (fk_meeting_client is CASCADE). Its jobs outlive it, their
     * client key being SET NULL, and their rows keep the old id.
     */
    protected static ?string $calendarParentColumn = 'client_id';

    /** Concrete subclasses override this */
    public const TYPE = '';

    /** The two things a draft needs before it is a client (draftNeeds()). */
    public const NEEDS_NAME    = 'name';
    public const NEEDS_CONTACT = 'contact';

    /** @var array<int, ?self> Per-request identity cache */
    private static array $resolveCache = [];

    /** @var bool Skip primary-contact routing for this instance */
    private bool $directRecipient = false;

    /** @var bool Kept by keepAsNamed(): a name is all this instance needs to leave draft */
    private bool $keptAsNamed = false;

    // -- Field type and constraint declarations

    protected function editableFields(): array
    {
        return [
            'status', 'email', 'phone', 'notes', 'currency',
            'tax_exempt', 'tax_rate_ref'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'email'          => 'email',
            'phone'          => 'text',
            'currency'       => 'currency_code',
            'notes'          => 'plaintext',
            'tax_exempt'     => 'bool',
            'marketing_optin' => 'bool',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'notes' => ['max_length' => 10000],
            'status' => [
                'in' => fn() => array_keys(static::statuses()),
                'in_message' => 'Please select a valid status.',
            ],
        ];
    }

    /**
     * Mask the phone to the company country's display format so
     * server-side writes match what the UI mask stores.
     */
    protected function sanitizePhone(mixed $value): ?string
    {
        $raw = trim(wp_strip_all_tags((string) ($value ?? '')));
        if ($raw === '') {
            return null;
        }

        $country = Settings::string(SettingKeys::COMPANY_COUNTRY, 'US') ?: 'US';

        return FormatUtils::phone($raw, $country);
    }

    // -- Lookup

    /**
     * STI factory: instantiate the correct subclass from a
     * raw DB row.
     */
    public static function fromRow(array $row): static
    {
        return match ($row['type'] ?? '') {
            'commercial' => new CommercialClient($row),
            default      => new ResidentialClient($row),
        };
    }

    public static function resolveById(?int $id): ?self
    {
        if (!$id) {
            return null;
        }

        if (array_key_exists($id, self::$resolveCache)) {
            return self::$resolveCache[$id];
        }

        $repo = ResidentialClient::repo();
        if (!$repo) {
            return null;
        }

        $row = $repo->findActiveRawById($id);
        $client = $row ? self::fromRow($row) : null;

        self::$resolveCache[$id] = $client;
        return $client;
    }

    /**
     * Batch-prime the resolve cache. Reduces N+1 queries
     * on list pages to a single SELECT ... IN (...).
     */
    public static function primeResolveCache(array $ids): void
    {
        $ids = array_unique(array_filter(
            array_map('intval', $ids),
            fn($id) => $id > 0
        ));

        $missing = array_filter(
            $ids,
            fn($id) => !array_key_exists($id, self::$resolveCache)
        );

        if (empty($missing)) {
            return;
        }

        $repo = ResidentialClient::repo();
        if (!$repo) {
            return;
        }

        foreach ($repo->findByIds($missing) as $client) {
            self::$resolveCache[(int) $client->id] = $client;
        }

        // Mark unfound IDs as null to prevent re-query
        foreach ($missing as $id) {
            if (!array_key_exists($id, self::$resolveCache)) {
                self::$resolveCache[$id] = null;
            }
        }
    }

    /**
     * Find every active client whose phone matches the given
     * number (digits-only comparison via phone_clean).
     *
     * @return self[]
     */
    public static function resolveByPhone(string $phone, bool $withTrash = false): array
    {
        $repo = ResidentialClient::repo();
        if (!$repo) {
            return [];
        }

        return array_map(
            fn($row) => self::fromRow($row),
            $repo->findActiveRawByPhone($phone, $withTrash)
        );
    }

    /**
     * Fuzzy search across every client of both subtypes. The client
     * repositories share one table and one search config (names,
     * company, dba, email, phone), so a single search returns all
     * matches, each hydrated to its correct subtype via fromRow.
     * Searching the per-type repositories separately runs this same
     * query twice and returns every client doubled.
     *
     * @return self[]
     */
    public static function search(string $term): array
    {
        $repo = ResidentialClient::repo();

        return $repo ? $repo->search($term) : [];
    }

    /**
     * Every live client of both subtypes as a picker option,
     * "Title (Individual)" or "Title (Business)", sorted by title,
     * from one narrow read (AbstractClientRepository::pickerRows())
     * with no model built: a picker lists the whole book, and
     * hydrating each client cost seconds on a large one.
     *
     * @return array<int, string> id => label
     */
    public static function pickerOptions(): array
    {
        $repo    = ResidentialClient::repo();
        $options = [];

        foreach ($repo instanceof AbstractClientRepository ? $repo->pickerRows() : [] as $row) {
            $title = ($row['title'] ?? '') !== '' ? (string) $row['title'] : 'Untitled';
            $type  = ($row['type'] ?? '') === 'commercial' ? 'Business' : 'Individual';

            $options[(int) $row['id']] = "$title ($type)";
        }

        return $options;
    }

    // -- Currency

    /**
     * Effective currency with country-based fallback.
     *
     * Resolution: per-client override, then country-derived,
     * then global default. Document models (Invoice, Proposal)
     * use the simpler HasCurrency trait since their currency
     * column is already resolved at creation time.
     */
    public function effectiveCurrency(): string
    {
        if ($this->currency) {
            return strtoupper($this->currency);
        }

        $clientCountry   = $this->country
            ?? Settings::string(SettingKeys::DEFAULT_COUNTRY, 'US');
        $countryCurrency = Currencies::forCountry($clientCountry);

        if ($countryCurrency) {
            return $countryCurrency;
        }

        return Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD');
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();
        $this->type = static::TYPE;
        $this->setCleanPhone();
        $this->setTitle();
        $this->resetVerificationIfEmailChanged();
        $this->ensurePublicToken();
        $this->ensureMarketingOptinDefault();
    }

    /**
     * Digits only, matching every consumer of the column.
     *
     * phone_clean was a stored generated column stripping spaces,
     * dashes, and parentheses, which left a leading + or a dot in
     * place. AbstractClientRepository matches a digits-only needle
     * against it and TwilioInboundHandler writes digits-only into
     * from_phone_clean, so an international number simply failed to
     * match. Widening the generated expression would need
     * REGEXP_REPLACE, which rules out MySQL 5.7, so the column is a
     * plain one that PHP fills on save like any other.
     */
    protected function setCleanPhone(): void
    {
        $this->phone_clean = !empty($this->phone)
            ? preg_replace('/\D+/', '', $this->phone)
            : null;
    }

    // -- Validators (complex logic, not declarative)

    protected function validateEmail(mixed $value): true|ValidationError
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        if (filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) {
            return ValidationError::validation(
                field:   'email',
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
                field:   'phone',
                message: 'Phone number must contain at least 10 digits.',
            );
        }

        if (strlen($digits) > 15) {
            return ValidationError::validation(
                field:   'phone',
                message: 'Phone number is too long.',
            );
        }

        return true;
    }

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

    // -- Filter metadata

    public static function getAvailableFilters(): array
    {
        return [
            'status', 'type', 'email', 'phone',
            'email_verified_at', 'phone_verified_at',
            'sms_consent_tier', 'marketing_optin',
            'currency',
            'first_name', 'last_name', 'company_name',
            'dba', 'ein_tin', 'company_type',
            'created_at', 'updated_at',
            'created_at_range', 'updated_at_range',
        ];
    }

    public static function statuses(): array
    {
        return [
            'lead'     => 'Lead',
            'active'   => 'Active',
            'inactive' => 'Inactive',
            'archived' => 'Archived',
        ];
    }

    /**
     * type value => the word the screens use. The stored values and
     * the class names stay residential and commercial; the Add New
     * menu, the Type column, the filter and the badge say Individual
     * and Business (CLIENTS.md).
     */
    public static function types(): array
    {
        return [
            'residential' => 'Individual',
            'commercial'  => 'Business',
        ];
    }

    public function typeLabel(): string
    {
        $type = (string) ($this->type ?? 'residential');

        return self::types()[$type] ?? ucfirst($type);
    }

    /**
     * Admin edit URL for this client, used in admin
     * notifications to link the client name. Empty when the
     * record is unsaved or has no resolvable type.
     */
    public function adminEditUrl(): string
    {
        $type = (string) ($this->type ?? '');
        if (!$this->id || $type === '') {
            return '';
        }

        return admin_url(
            'admin.php?page=tssg-client-' . $type . '&id=' . $this->id
        );
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status'           => static::statuses(),
            'type'             => static::types(),
            'currency'         => Currencies::all(),
            'sms_consent_tier' => SmsConsentTier::labels(),
            'marketing_optin'  => ['1' => 'Subscribed',    '0' => 'Unsubscribed'],
            'has_email'        => ['1' => 'Has Email',     '0' => 'No Email'],
            'has_phone'        => ['1' => 'Has Phone',     '0' => 'No Phone'],
            'company_type'     => [
                'llc'         => 'LLC',
                'corporation' => 'Corporation',
                'partnership' => 'Partnership',
                'sole'        => 'Sole Proprietorship',
                'government'  => 'Government',
                'other'       => 'Other',
            ],
            'created_at_range' => static::getDateRangeOptions(),
            'updated_at_range' => static::getDateRangeOptions(),
            default            => [],
        };
    }

    // -- Outbound recipient resolution
    //
    // Two records can supply a client's channels: the client row
    // itself, or its primary contact. Which one supplies which
    // channel decides where consent lives, whose token a link
    // carries, and whose inbox a message lands in. That is
    // answered once, by emailRecipientRecord() and smsRecipient();
    // everything below reads through them, so the gate, the link,
    // and the stored consent can never disagree.

    /**
     * The record whose address outbound email uses. A residential
     * client is an individual and speaks for itself; a commercial
     * client defers to its primary contact (see the override).
     */
    public function emailRecipientRecord(): object
    {
        return $this;
    }

    /**
     * The record whose number outbound messaging uses, and so
     * whose SMS consent and opt-in token govern.
     */
    public function smsRecipient(): object
    {
        return $this;
    }

    /**
     * Email address outbound communication should use.
     */
    public function recipientEmail(): ?string
    {
        $email = trim((string) ($this->emailRecipientRecord()->email ?? ''));

        return $email !== '' ? $email : null;
    }

    /**
     * Phone number outbound communication should use.
     */
    public function recipientPhone(): ?string
    {
        $phone = trim((string) ($this->smsRecipient()->phone ?? ''));

        return $phone !== '' ? $phone : null;
    }

    /**
     * The clients list's Email and Phone cells: the client's own, as
     * the list's search reads them, and where it has none, the one its
     * email and texts go to, a business's primary contact's. A business
     * whose only address is its contact's read as a dash until
     * 3.1.1 (Grok's receipt of 3.1.0-rc.1).
     */
    public function listedEmail(): string
    {
        return trim((string) ($this->email ?? '')) ?: (string) ($this->recipientEmail() ?? '');
    }

    public function listedPhone(): string
    {
        return trim((string) ($this->phone ?? '')) ?: (string) ($this->recipientPhone() ?? '');
    }

    /**
     * SMS consent tier for the number recipientPhone() resolves
     * to, which is not always this row's own.
     *
     * smsRecipient() is a fallback cascade rather than a plain
     * deferral: a commercial client hands off to its primary
     * contact only when that contact has a phone, and a
     * direct-recipient instance always answers with the company.
     * So a company's own tier really does gate some sends, and
     * the rule the class comment already states holds here too,
     * that consent follows whichever record supplies the channel.
     */
    public function recipientSmsConsentTier(): string
    {
        $target = $this->smsRecipient();

        return method_exists($target, 'smsConsentTier')
            ? $target->smsConsentTier()
            : SmsConsentTier::normalize($target->sms_consent_tier ?? null);
    }

    /**
     * The record whose marketing consent and public_token govern
     * outbound marketing. Marketing follows the inbox it lands in,
     * so this is the email record. The name stays because call
     * sites are asking a consent question, not a routing one.
     */
    public function marketingRecipient(): object
    {
        return $this->emailRecipientRecord();
    }

    public function recipientMarketingOptin(): bool
    {
        return !empty($this->marketingRecipient()->marketing_optin);
    }

    /**
     * The record whose marketing consent an email to this one address
     * answers to, or null where the address is none of this client's:
     * what a promotional email written in Mail asks (core's
     * Mail\Promotional, MAIL.md, Part 18). Marketing follows the inbox
     * it lands in, so the record is the one that keeps the address:
     * the client's own row, or the contact of theirs who keeps it. Its
     * own marketing_optin is the answer, and its public_token makes the
     * unsubscribe link.
     */
    public function marketingRecipientAt(string $address): ?object
    {
        $address = strtolower(trim($address));

        if ($address === '' || (int) ($this->id ?? 0) <= 0) {
            return null;
        }

        if (strtolower(trim((string) ($this->email ?? ''))) === $address) {
            return $this;
        }

        foreach ((new ContactRepository())->findByEmail($address) as $contact) {
            if ((int) $contact->client_id === (int) $this->id) {
                return $contact;
            }
        }

        return null;
    }

    /**
     * Verification state for the address recipientEmail()
     * resolves to.
     */
    public function recipientEmailVerified(): bool
    {
        return !empty($this->emailRecipientRecord()->email_verified_at);
    }

    /**
     * Display name outbound communication should address.
     * Falls back to the record title when no name fields
     * are set (commercial clients fall through to company).
     */
    public function recipientName(): string
    {
        $name = trim(
            ((string) ($this->first_name ?? ''))
            . ' '
            . ((string) ($this->last_name ?? ''))
        );

        return $name !== '' ? $name : trim((string) ($this->title ?? ''));
    }

    /**
     * The name a document addresses (Prepared For, Billed To): a
     * person as First Last, a business by its title. Lists, record
     * titles and the calendar keep the title, Last, First for a
     * person (CALENDAR.md).
     */
    public function partyName(): string
    {
        if (($this->type ?? '') === 'commercial') {
            return trim((string) ($this->title ?? ''));
        }

        return $this->recipientName();
    }

    public function recipientFirstName(): string
    {
        return trim((string) ($this->first_name ?? ''));
    }

    public function recipientLastName(): string
    {
        return trim((string) ($this->last_name ?? ''));
    }

    /**
     * Salutation-friendly recipient name for single-tag greetings
     * ("Hello {recipient_greeting_name},"). Residential clients are
     * greeted by full name; commercial clients override to fall back
     * to a company-team persona when no contact identity exists.
     */
    public function recipientGreetingName(): string
    {
        return $this->recipientName();
    }

    /**
     * Identity for admin-facing notifications. The base form is the
     * recipient name; commercial clients override to pair the contact
     * with the company ("Jane Smith of Acme Corp").
     */
    public function recipientFullLabel(): string
    {
        return $this->recipientName();
    }

    /**
     * The sentence for the address recipientEmail() resolves to where
     * a mail server called it dead (core's Mail\Bounces), or ''. The
     * client's Send Email says it under the button it closes (MAIL.md,
     * decision 209).
     */
    public function recipientEmailBounce(): string
    {
        $address = (string) ($this->recipientEmail() ?? '');
        $mark    = $address !== '' ? Bounces::markOf($address) : null;

        return $mark !== null
            ? 'Email to ' . $address . ' bounced on ' . Bounces::dayOf((string) $mark->bounced_at) . '.'
            : '';
    }

    /**
     * Deliverability snapshot for the Send Email and Send Text
     * gating attributes on the edit page sidebar. Keys mirror the
     * data attributes on the Actions panel.
     */
    public function recipientState(): array
    {
        return [
            'client_name'    => trim((string) ($this->title ?? '')) ?: 'this client',
            'has_email'      => $this->recipientEmail() ? 1 : 0,
            'email_bounced'  => $this->recipientEmailBounce(),
            'email_verified' => $this->recipientEmailVerified() ? 1 : 0,
            'has_phone'      => $this->recipientPhone() ? 1 : 0,
            'sms_consent_tier' => $this->recipientSmsConsentTier(),
            'marketing_optin' => $this->recipientMarketingOptin() ? 1 : 0,
        ];
    }

    /**
     * Clone flagged to skip recipient routing. Token flows
     * (email verification, SMS opt-in requests) must deliver
     * to the record's own address, never the primary contact's,
     * or the token proves nothing about the address it governs.
     */
    public function asDirectRecipient(): static
    {
        $clone = clone $this;
        $clone->directRecipient = true;
        return $clone;
    }

    protected function isDirectRecipient(): bool
    {
        return $this->directRecipient;
    }

    // -- Address roles

    public function availableAddressRoles(): array
    {
        return ['primary', 'billing', 'shipping'];
    }

    public function primaryAddressRole(): string
    {
        return 'primary';
    }

    // -- Repo wrappers

    public static function active(): array
    {
        return self::repo()?->findByStatus('active') ?? [];
    }

    public static function leads(): array
    {
        return self::repo()?->findByStatus('lead') ?? [];
    }

    protected static function repositoryClass(): string
    {
        return AbstractClientRepository::class;
    }

    // -- Draft promotion

    /**
     * A draft leaves draft once it has a name and a way to reach it.
     * The promotion and the notice on the client's page
     * (ClientDraftNotice) read the one rule, draftNeeds(), so the
     * page never asks for less than a save does. keepAsNamed() is the
     * one exception, for a client nobody is typing.
     */
    protected function meetsMinimumCriteria(): bool
    {
        $needs = $this->draftNeeds();

        return $needs === [] || ($this->keptAsNamed && !in_array(self::NEEDS_NAME, $needs, true));
    }

    /**
     * Keep a client that has a name and no way to reach it.
     *
     * A draft is a record somebody began typing, and the daily
     * cleanup deletes one nobody finished. A customer brought in from
     * another product's books is not that: it stood there under its
     * name alone, its unpaid invoices come in under it, and a client
     * deleted a day later would leave them with nobody (the invoice's
     * client key is SET NULL) and would never be brought in again,
     * since a deleted record's link is kept. So the move keeps it
     * (ImportExport\Move\QuickBooksCustomers) and says which clients
     * nothing can be sent to yet.
     *
     * The promotion is save()'s own, so client_created goes out as it
     * does for any client. False, and nothing changed, for a record
     * with no name.
     */
    public function keepAsNamed(): bool
    {
        if (!$this->isDraft()) {
            return true;
        }

        $this->keptAsNamed = true;

        return $this->promoteIfReady();
    }

    /**
     * draftNeeds() as a list, from the two answers a subtype works
     * out its own way.
     *
     * @return string[] Of NEEDS_NAME and NEEDS_CONTACT
     */
    protected static function needsList(bool $hasName, bool $hasContact): array
    {
        return array_values(array_filter([
            $hasName    ? null : self::NEEDS_NAME,
            $hasContact ? null : self::NEEDS_CONTACT,
        ]));
    }

    // -- Abstract

    abstract protected function setTitle(): void;

    /**
     * What this client still needs before it leaves draft: a name, a
     * way to reach it, both or neither.
     *
     * @return string[] Of NEEDS_NAME and NEEDS_CONTACT
     */
    abstract public function draftNeeds(): array;

    /**
     * The words for each need, as the notice on the client's page
     * joins them: "a name" and "an email or a phone number".
     *
     * @return array<string, string> need => phrase
     */
    abstract public function draftNeedPhrases(): array;

    /**
     * The fields of this client's own that answer the name.
     *
     * @return string[]
     */
    abstract public function draftNameFields(): array;
}
