<?php
// src/Service/TracksSmsConsent.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Data\SmsConsentCopy;
use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Model\ConsentRecord;

/**
 * Save-time SMS consent for a record that owns a tier column.
 *
 * Consent attaches to a number, not to a person. That is not a
 * formality: numbers get reassigned, and the next holder is a
 * stranger who agreed to nothing. So every rule here turns on the
 * digits before the write against the digits after it.
 *
 * This lives at the model layer rather than in the save handlers
 * because a number can change from the autosave field, the
 * contact handler, an import, the setup wizard, or the assistant.
 * Each one remembering to call a service is how one of them stops
 * remembering. The handler-level copies were deleted in the same
 * change that added this: two revocations for one number change
 * reads as if consent moved twice.
 *
 * What carries over on a number change:
 *
 *   written  never carries. Promotional consent was given for one
 *            number and the new one is unproven, so it drops to
 *            express and the ask reappears.
 *   express  carries when the business attestation is on and the
 *            region is us, because the attestation is a standing
 *            representation about how numbers are taken and it
 *            covers this one as it covered the last. Two ledger
 *            rows: a revocation against the old number and a
 *            grant against the new.
 *   neither  when the attestation is off or the region is GDPR,
 *            both tiers drop to none.
 *
 * A number changed back to one that was consented to before does
 * not restore. The ledger holds that old grant, but it also holds
 * the later revocation, and the revocation is the more recent
 * fact.
 */
trait TracksSmsConsent
{
    /**
     * Whether this save moved the number. Request-scoped and
     * per-instance, so the save handler that just wrote the
     * record can ask what happened instead of computing the
     * comparison a second time from stale values.
     */
    private bool $smsNumberMoved = false;

    /** The tier the record held before that move, '' when none moved. */
    private string $smsTierBeforeMove = '';

    /** Whether the last save on this instance moved the number. */
    public function smsNumberMoved(): bool
    {
        return $this->smsNumberMoved;
    }

    /**
     * The tier held before the last save moved the number, so the
     * opt-in trigger can tell a lost promotional consent from one
     * that never was (RequestSmsOptinTrigger::askAfterMove()).
     */
    public function smsTierBeforeMove(): string
    {
        return $this->smsTierBeforeMove;
    }

    /** This record's own tier, ignoring any recipient routing. */
    public function smsConsentTier(): string
    {
        return SmsConsentTier::normalize($this->attributes['sms_consent_tier'] ?? null);
    }

    /**
     * @return array<int, array{
     *     type: string, event: string, phone: string,
     *     evidence: ConsentEvidence
     * }>
     */
    public function applySmsConsentOnSave(): array
    {
        $before = self::consentDigits((string) ($this->original['phone'] ?? ''));
        $after  = self::consentDigits((string) ($this->attributes['phone'] ?? ''));

        // The auto-grant fires on a transition, never on an
        // ordinary re-save. Two transitions qualify: the number
        // arriving or moving, and a draft promoting for the
        // first time.
        //
        // Granting on every save would be worse than useless. A
        // record that has just sent STOP sits at none with its
        // number unchanged, so the next unrelated edit to its
        // notes would silently re-grant the consent the
        // subscriber had just withdrawn. It would also upgrade
        // every existing client the moment the attestation was
        // accepted, which is exactly what the explicit Apply
        // action in Settings exists to keep deliberate.
        if ($before === $after) {
            return $this->promotedFromDraft()
                ? $this->grantOnAttestation($after)
                : [];
        }

        return $this->numberChanged($before, $after);
    }

    /**
     * A draft leaving draft for the first time. save() clears the
     * flag on attributes before this runs, so the pair still
     * reads the transition.
     */
    private function promotedFromDraft(): bool
    {
        return !empty($this->original['draft']) && !$this->isDraft();
    }

    /**
     * The auto-grant. A record with a number, sitting at none, on
     * an install whose owner has attested, moves to express and
     * nobody types anything.
     *
     * Three exclusions beyond the stated conditions. A draft does
     * not grant, because CleanupDraftRecords deletes abandoned
     * drafts and the ledger is never purged, so the row would
     * outlive the record it describes. A trashed record does not
     * grant, and neither does the save that lifts it out of the
     * trash: a trip through the bin is not a consent event.
     */
    private function grantOnAttestation(string $digits): array
    {
        if ($digits === '' || $this->smsConsentTier() !== SmsConsentTier::NONE) {
            return [];
        }

        if ($this->isDraft() || $this->consentBlockedByDeletion()) {
            return [];
        }

        if (!class_exists(SmsAttestation::class) || !SmsAttestation::grantsExpress()) {
            return [];
        }

        $this->stampConsentGrant(SmsConsentTier::EXPRESS, '');

        return [$this->consentEvent(
            ConsentRecord::TYPE_SMS,
            ConsentRecord::EVENT_GRANTED,
            $digits,
            ConsentEvidence::adminAttested(SmsConsentCopy::attestation())
        )];
    }

    /**
     * The number moved. Everything the old number carried is
     * revoked, and express is re-granted against the new one when
     * the attestation covers it.
     */
    private function numberChanged(string $before, string $after): array
    {
        $this->smsNumberMoved = true;

        $held = $this->smsConsentTier();
        $this->smsTierBeforeMove = $held;

        // A number typed into a record that never had one is a
        // first entry, not a change. Nothing was consented to
        // before, so there is nothing to revoke.
        if ($before === '') {
            return $this->grantOnAttestation($after);
        }

        $events  = [];
        $changed = ConsentEvidence::numberChanged();

        // The old number's promotional consent always goes.
        if ($held === SmsConsentTier::WRITTEN) {
            $events[] = $this->consentEvent(
                ConsentRecord::TYPE_SMS_MARKETING,
                ConsentRecord::EVENT_REVOKED,
                $before,
                $changed
            );
        }

        $carries = $after !== ''
            && class_exists(SmsAttestation::class)
            && SmsAttestation::grantsExpress();

        if ($held !== SmsConsentTier::NONE) {
            $events[] = $this->consentEvent(
                ConsentRecord::TYPE_SMS,
                ConsentRecord::EVENT_REVOKED,
                $before,
                $changed
            );
        }

        $this->clearConsentRequest();

        if (!$carries) {
            $this->stampConsentRevoked();

            return $events;
        }

        $this->stampConsentGrant(SmsConsentTier::EXPRESS, '');

        $events[] = $this->consentEvent(
            ConsentRecord::TYPE_SMS,
            ConsentRecord::EVENT_GRANTED,
            $after,
            ConsentEvidence::adminAttested(SmsConsentCopy::attestation())
        );

        return $events;
    }

    /**
     * @param array<int, array{
     *     type: string, event: string, phone: string,
     *     evidence: ConsentEvidence
     * }> $events
     */
    public function flushSmsConsentEvents(array $events): void
    {
        foreach ($events as $event) {
            // The opt-in service also writes the client timeline
            // line. Without it (the free build) the ledger row is
            // still written, which is the part that must not lapse.
            if (class_exists(SmsOptinService::class)) {
                SmsOptinService::recordConsentEvent($this, $event);
                continue;
            }

            ConsentLedger::record(
                $event['type'],
                $event['event'],
                $this,
                $event['evidence'],
                $event['phone']
            );
        }
    }

    // -- Column mechanics -------------------------------------------

    /**
     * Move the tier up and stamp when the event happened.
     *
     * Only upgrades stamp. Moving written back to express leaves
     * the timestamp alone, because the express consent underneath
     * is the older one and its date is the true one.
     */
    private function stampConsentGrant(string $tier, string $ip): void
    {
        $upgrade = SmsConsentTier::rank($tier) > SmsConsentTier::rank($this->smsConsentTier());

        $this->attributes['sms_consent_tier'] = $tier;

        if ($upgrade) {
            $this->attributes['sms_optin_at'] = current_time('mysql');
            $this->attributes['sms_optin_ip'] = $ip !== '' ? $ip : null;
        }

        $this->clearConsentRequest();
    }

    private function stampConsentRevoked(): void
    {
        $this->attributes['sms_consent_tier'] = SmsConsentTier::NONE;
        $this->attributes['sms_optin_at']     = null;
        $this->attributes['sms_optin_ip']     = null;
    }

    /**
     * Drop any outstanding ask. A token minted for the old number
     * would otherwise stay live, keep the pending-request check
     * suppressing the next request, and let a client confirm
     * consent for a number nobody asked them about.
     */
    private function clearConsentRequest(): void
    {
        $this->attributes['sms_optin_token']           = null;
        $this->attributes['sms_optin_expires']         = null;
        $this->attributes['sms_optin_requested_at']    = null;
        $this->attributes['sms_optin_sent_via']        = null;
        $this->attributes['sms_consent_tier_requested'] = null;
    }

    /** In the trash, or being lifted out of it. */
    private function consentBlockedByDeletion(): bool
    {
        return !empty($this->attributes['deleted_at'])
            || !empty($this->original['deleted_at']);
    }

    /**
     * @return array{type: string, event: string, phone: string,
     *               evidence: ConsentEvidence}
     */
    private function consentEvent(
        string $type,
        string $event,
        string $phone,
        ConsentEvidence $evidence
    ): array {
        return [
            'type'     => $type,
            'event'    => $event,
            'phone'    => $phone,
            'evidence' => $evidence,
        ];
    }

    /**
     * Digits only, matching every other comparison in the module.
     * Reformatting 8035551234 to (803) 555-1234 is not a number
     * change and must not revoke anything.
     */
    private static function consentDigits(string $phone): string
    {
        return (string) preg_replace('/\D+/', '', $phone);
    }
}
