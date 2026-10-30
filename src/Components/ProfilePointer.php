<?php
// src/Components/ProfilePointer.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\DismissibleRegistry;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Settings\UserSettingKeys;

/**
 * One-time profile nudge for every CRM user.
 *
 * Points at the Settings My Profile tab so each teammate sets
 * the name, phone, and photo the CRM presents for them. Never
 * a wall: UserSettings falls back to the WordPress profile at
 * read time, so ignoring the pointer breaks nothing.
 *
 * Renders on the dashboard for any user with staff access (the
 * field tier, so a Servicer too, whose photo is used in visit
 * reminders) whose pointer is undismissed and whose profile
 * overrides are all empty. Saving any profile field ends it
 * through the same emptiness predicate; no extra write exists.
 */
class ProfilePointer extends Component
{
    public bool   $visible;
    public string $profileUrl;

    public function __construct()
    {
        $userId = get_current_user_id();

        $this->visible = $userId > 0
            && Access::isFieldUser($userId)
            && !DismissibleRegistry::isDismissed('profile_pointer')
            && !self::hasAnyOverride($userId);

        $this->profileUrl = Settings::sectionUrl('user');
    }

    /** Whether any CRM profile override is set for the user. */
    private static function hasAnyOverride(int $userId): bool
    {
        $keys = [
            UserSettingKeys::USER_DISPLAY_NAME,
            UserSettingKeys::USER_EMAIL,
            UserSettingKeys::USER_PHONE,
            UserSettingKeys::USER_PHOTO_URL,
            UserSettingKeys::USER_EMAIL_SIGNOFF,
            UserSettingKeys::USER_SIGNATURE,
        ];

        foreach ($keys as $key) {
            if ((string) UserSettings::get($key, '', $userId) !== '') {
                return true;
            }
        }

        return false;
    }

    public function render(): string
    {
        return 'admin.components.profile-pointer';
    }
}
