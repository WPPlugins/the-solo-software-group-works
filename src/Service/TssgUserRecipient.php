<?php
// src/Service/TssgUserRecipient.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Settings\UserSettingKeys;

/**
 * Message recipient backed by a CRM user rather than a stored
 * client record. Name, email, and phone resolve strictly from
 * UserSettings overrides with no WordPress account fallback, so
 * only a configured CRM user is ever a deliverable recipient.
 *
 * Slots into the queue's generic recipient handling with no
 * special-casing: the reconciler and MessageQueue snapshot a
 * recipient as get_class() plus its id, and both the worker and
 * the queue preview rebuild it through resolveById(), which this
 * class implements like a model.
 */
final class TssgUserRecipient
{
    /** WordPress user id, mirrored as `id` for queue snapshotting. */
    public int $id;

    public function __construct(int $userId)
    {
        $this->id = $userId;
    }

    /** Reconstruct from a stored user id. Null when the id is empty. */
    public static function resolveById(?int $userId): ?self
    {
        return ($userId && $userId > 0) ? new self($userId) : null;
    }

    /**
     * CRM display name, or empty when the user is not CRM staff
     * (no display name set). Never falls back to the WordPress
     * display_name.
     */
    public function recipientName(): string
    {
        return UserSettings::hasDisplayName($this->id)
            ? UserSettings::displayName($this->id)
            : '';
    }

    /** Queue list label probes fullName() before other name fields. */
    public function fullName(): string
    {
        return $this->recipientName();
    }

    /**
     * CRM profile email, then the WordPress account address.
     *
     * The fallback is gated on being staff rather than dropped
     * entirely. What the override-only rule was protecting is
     * still protected: a stale or arbitrary WordPress account
     * named as a servicer never receives work mail. But a real
     * teammate who simply never filled in a From-address is
     * reachable, and their account address is the one WordPress
     * itself uses to reset their password.
     *
     * Staff means staff access (the field tier, so a Servicer
     * too) or a CRM profile the owner filled in. The access check
     * alone was too narrow: a work phone or a display name in this
     * plugin's own user settings is nobody's accident, and gating
     * on the role skipped those people while the Team tab listed
     * an address for them. Servicer notices are unaffected, since
     * an assignee comes from fieldUserOptions(), which already
     * requires the field tier.
     *
     * These messages are internal by definition. The "never show
     * a WordPress address to a client" rule behind
     * emailOverride() does not apply, because no client is on the
     * receiving end.
     *
     * Never falls through to admin_email. WpUserRecipient does,
     * which is right for a business notice and wrong here: it
     * would post one person's mail to somebody else.
     */
    public function recipientEmail(): ?string
    {
        $email = UserSettings::string(UserSettingKeys::USER_EMAIL, '', $this->id);

        if ($email !== '') {
            return $email;
        }

        if (!$this->isStaff()) {
            return null;
        }

        $account = UserSettings::email($this->id);

        return $account !== '' ? $account : null;
    }

    /**
     * Whether this account belongs to the business rather than
     * merely existing on the site. Staff access at the field tier,
     * or a CRM profile field somebody deliberately filled in.
     */
    private function isStaff(): bool
    {
        return $this->hasStaffAccess()
            || UserSettings::hasDisplayName($this->id)
            || UserSettings::phone($this->id) !== '';
    }

    /**
     * The field tier, asked through Access::isFieldUser(). In an
     * update's own request an older Access can still be in memory
     * without it (1.0.11 had none), and its scheduler's tick reaches
     * this file; there the lowest tier that release knew stands in.
     */
    private function hasStaffAccess(): bool
    {
        if (method_exists(Access::class, 'isFieldUser')) {
            return Access::isFieldUser($this->id);
        }

        return $this->id > 0 && user_can($this->id, Access::CAP_CORE);
    }

    /** CRM phone override only; null when unset. */
    public function recipientPhone(): ?string
    {
        $phone = UserSettings::string(UserSettingKeys::USER_PHONE, '', $this->id);

        return $phone !== '' ? $phone : null;
    }

    /**
     * SMS consent for this team member.
     *
     * Staff are single-state and map to express. They never
     * receive campaigns, so there is no written tier for them and
     * no reason to invent one.
     */
    public function recipientSmsConsentTier(): string
    {
        return class_exists(StaffSmsConsent::class) && StaffSmsConsent::optedIn($this->id)
            ? SmsConsentTier::EXPRESS
            : SmsConsentTier::NONE;
    }
}
