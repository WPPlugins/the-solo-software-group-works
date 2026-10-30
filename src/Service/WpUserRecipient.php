<?php
// src/Service/WpUserRecipient.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Settings\UserSettings;

/**
 * Message recipient backed by a WordPress user that always resolves
 * to a deliverable target. Name and email run the standard cascade
 * a CRM profile override first, then the WordPress account (via
 * UserSettings), with the site admin address as the final email
 * backstop. Unlike TssgUserRecipient, which is CRM staff only and
 * yields nothing without an override, this is the right fit for
 * owner and admin notices that must land.
 *
 * Slots into the queue's generic recipient handling with no special
 * casing: the reconciler snapshots a recipient as get_class() plus
 * its id, and both the worker and the queue preview rebuild it
 * through resolveById(), which this class implements like a model.
 */
final class WpUserRecipient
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
     * Display name: CRM profile override, then the WordPress
     * display name. UserSettings::displayName runs that cascade.
     */
    public function recipientName(): string
    {
        return UserSettings::displayName($this->id);
    }

    /** Queue list label probes fullName() before other name fields. */
    public function fullName(): string
    {
        return $this->recipientName();
    }

    /**
     * Deliverable email. UserSettings::email cascades the CRM
     * profile override to the WordPress account email; the site
     * admin address is the final backstop when neither is set.
     */
    public function recipientEmail(): ?string
    {
        $email = UserSettings::email($this->id);
        if ($email !== '') {
            return $email;
        }

        $admin = (string) get_option('admin_email');

        return $admin !== '' ? $admin : null;
    }

    /**
     * CRM profile phone override; null when unset (WordPress has no
     * standard phone field to fall back to).
     */
    public function recipientPhone(): ?string
    {
        $phone = UserSettings::phone($this->id);

        return $phone !== '' ? $phone : null;
    }

    /**
     * SMS consent for this user.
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
