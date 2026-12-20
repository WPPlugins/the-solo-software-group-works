<?php
// src/Components/ContactStatus.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Mail\Bounces;
use TSSG\Works\Service\SmsOptinService;

/**
 * Verification / consent status row for an email or phone field.
 *
 * Renders a single colored pill (the status word only) followed by
 * an action link set apart from it. Shared by residential, commercial,
 * and per-contact field rows so the markup and gating rules live in
 * one place.
 *
 * The component reads the record rather than taking a value and a
 * flag per channel. Each channel needs three different columns and
 * they differ per channel, so resolving them at eight call sites is
 * how the labels drifted out of sync in the first place. The save
 * handlers render this same component to refresh a row over AJAX,
 * which keeps one source of truth for every label and class.
 *
 * Gating:
 *   - Nothing renders while the record is a draft. Tokens minted on a
 *     draft would be invalidated by the welcome email at promotion,
 *     and an unverified pill on a half-entered record is noise.
 *   - Nothing renders without a channel value. No email means no
 *     verification state to show.
 *
 * Channels, with the columns each one reads:
 *   email     value email, active email_verified_at,
 *             asked email_verify_token
 *   marketing value email, active marketing_optin,
 *             asked marketing_optin_requested_at
 *   sms       value phone, tier sms_consent_tier,
 *             asked sms_optin_requested_at
 *
 * "Asked" drives Send opt-in versus Resend. Offering a first send for
 * a request that already went out is how a client ends up asked twice.
 *
 * A bounced address (core's MAIL.md, Part 8, Bounces):
 *   While the address is marked bounced the email row reads Bounced,
 *   says the day, and offers Try again, which clears the mark. The
 *   mark is the address's and is kept by core (Mail\Bounces), so the
 *   row asks for it by the address and shows it on every record that
 *   keeps the address. It stands in for Verified and Unverified:
 *   nothing is sent to the address until it is cleared, a
 *   verification included.
 *
 * Usage:
 *   <x-tssg.contact-status channel="email"
 *       :record="$model"
 *       :is-draft="$model->isDraft()" />
 *
 *   <x-tssg.contact-status channel="sms"
 *       :record="$contact"
 *       :is-draft="!$hasIdentity()"
 *       :contact-id="$contact->id" />
 */
class ContactStatus extends Component
{
    public string $channel;
    public bool   $isDraft;
    public ?int   $contactId;

    public string  $value;
    public bool    $active;
    public bool    $asked;

    /** SMS only. The tier the record holds. */
    public string $tier;

    /** Email only. What happened to a bounced address, said beside its pill. */
    public ?string $note;

    public string  $pillLabel;
    public string  $pillClass;
    public ?string $actionLabel;
    public ?string $actionType;

    public function __construct(
        string  $channel,
        ?object $record    = null,
        bool    $isDraft   = false,
        ?int    $contactId = null
    ) {
        $this->channel   = $channel;
        $this->isDraft   = $isDraft;
        $this->contactId = $contactId;

        [$this->value, $this->active, $this->asked] = $this->readRecord($record);

        $this->tier = SmsConsentTier::normalize($record?->sms_consent_tier);
        $this->note = $this->bounceNote();

        [$this->pillLabel, $this->pillClass]    = $this->resolvePill();
        [$this->actionLabel, $this->actionType] = $this->resolveAction();
    }

    public function shouldRender(): bool
    {
        return !$this->isDraft && $this->value !== '';
    }

    /**
     * Pull the three pieces of channel state off the record.
     *
     * marketing_optin defaults to 1 in US Opt-Out mode, so a missing
     * value counts as subscribed rather than as no answer.
     *
     * @return array{0: string, 1: bool, 2: bool} [value, active, asked]
     */
    private function readRecord(?object $record): array
    {
        if (!$record) {
            return ['', false, false];
        }

        return match ($this->channel) {
            'email' => [
                trim((string) ($record->email ?? '')),
                !empty($record->email_verified_at),
                !empty($record->email_verify_token),
            ],
            'marketing' => [
                trim((string) ($record->email ?? '')),
                (int) ($record->marketing_optin ?? 1) === 1,
                !empty($record->marketing_optin_requested_at),
            ],
            'sms' => [
                trim((string) ($record->phone ?? '')),
                SmsConsentTier::normalize($record->sms_consent_tier)
                    !== SmsConsentTier::NONE,
                !empty($record->sms_optin_requested_at),
            ],
            default => ['', false, false],
        };
    }

    /**
     * The sentence for an address marked bounced, or null. Only the
     * email row says it: the marketing row beside it reads the same
     * address and would repeat it. A row that is not drawn asks
     * nothing.
     */
    private function bounceNote(): ?string
    {
        if ($this->channel !== 'email' || !$this->shouldRender()) {
            return null;
        }

        $mark = Bounces::markOf($this->value);

        return $mark !== null
            ? 'Email to this address bounced on ' . Bounces::dayOf((string) $mark->bounced_at) . '.'
            : null;
    }

    /**
     * Word shown in the pill and its state class.
     *
     * @return array{0: string, 1: string} [label, class]
     */
    private function resolvePill(): array
    {
        if ($this->note !== null) {
            return ['Bounced', 'is-off'];
        }

        return match ($this->channel) {
            'email' => $this->active
                ? ['Verified',   'is-on']
                : ['Unverified', 'is-off'],
            'marketing' => $this->active
                ? ['Subscribed',   'is-on']
                : ['Unsubscribed', 'is-off'],
            'sms' => [
                SmsConsentTier::label($this->tier),
                $this->tier === SmsConsentTier::WRITTEN ? 'is-on'
                    : ($this->tier === SmsConsentTier::EXPRESS ? 'is-part' : 'is-off'),
            ],
            default => ['', ''],
        };
    }

    /**
     * Action link shown when the pill is in its off state. Resend
     * once a request has gone out, so the label never invites a
     * duplicate send.
     *
     * @return array{0: ?string, 1: ?string} [label, resendType]
     */
    private function resolveAction(): array
    {
        // SMS has three states rather than two, so the middle one
        // still offers an action: a client on service texts can
        // be asked for promotional. The label names which of the
        // two asks it is, because "Send opt-in" against a record
        // that already opted in reads as a mistake.
        if ($this->channel === 'sms') {
            // The ask posts to the SMS opt-in service; without it
            // (the free build) the pill is read-only.
            if (!class_exists(SmsOptinService::class)) {
                return [null, null];
            }

            return match ($this->tier) {
                SmsConsentTier::NONE => [
                    $this->asked ? 'Resend' : 'Send opt-in',
                    'sms_optin',
                ],
                SmsConsentTier::EXPRESS => [
                    $this->asked ? 'Resend promo opt-in' : 'Send promo opt-in',
                    'sms_marketing_optin',
                ],
                default => [null, null],
            };
        }

        // A bounced address offers the one thing that helps it. A
        // verification would be held back like any other email.
        if ($this->note !== null) {
            return ['Try again', 'bounce_clear'];
        }

        if ($this->active) {
            return [null, null];
        }

        return match ($this->channel) {
            'email'     => [$this->asked ? 'Resend' : 'Send verification', 'email_verify'],
            'marketing' => [$this->asked ? 'Resend' : 'Send opt-in',       'marketing_optin'],
            default     => [null, null],
        };
    }

    public function render(): string
    {
        return 'admin.components.contact-status';
    }

    /**
     * Rendered rows for the channels a saved field touches, keyed by
     * channel. The save handlers return this so the browser swaps in
     * server markup rather than rebuilding the component from its own
     * copy of the label rules. The email field owns three rows:
     * verification, marketing, and the envelope that writes to the
     * address, absent while the address is empty and greyed while it
     * bounced (MAIL.md, decision 210).
     *
     * An empty string means the row does not apply, e.g. the address
     * was cleared. Callers remove the row rather than replacing it.
     *
     * @return array<string,string> channel => html
     */
    public static function renderFor(
        object $record,
        string $field,
        bool $isDraft = false,
        ?int $contactId = null
    ): array {
        $channels = match ($field) {
            'email' => ['email', 'marketing'],
            'phone' => ['sms'],
            default => [],
        };

        $html = [];

        foreach ($channels as $channel) {
            $row = new self(
                channel:   $channel,
                record:    $record,
                isDraft:   $isDraft,
                contactId: $contactId
            );

            $html[$channel] = $row->shouldRender()
                ? tssg_works_render_view('admin.components.contact-status', $row->data())
                : '';

            // The envelope stands under the email row and follows the
            // address as the rows do (core's MAIL.md, decision 210)
            if ($channel === 'email') {
                $html['envelope'] = RecordSendEmail::envelopeFor($record);
            }
        }

        return $html;
    }
}
