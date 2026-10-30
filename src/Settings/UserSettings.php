<?php
// src/Settings/UserSettings.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Settings;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Repository\UserSettingsRepository;
use TSSG\Works\Service\ConsentEvidence;
use TSSG\Works\Service\StaffSmsConsent;

/**
 * UserSettings facade: per-user CRM overrides for display name,
 * email, phone, and profile photo.
 *
 * Mirrors the Settings facade pattern but reads/writes via
 * UserSettingsRepository (WP user_meta with tssg_user_ prefix).
 *
 * Convenience getters for displayName and email fall back to the
 * underlying WP user (display_name, user_email) when no CRM
 * override is set. phone() and the profile photo have no WP
 * fallback -- they are override-only. The photo is deliberate:
 * PhotoHtmlBuilder reads the stored URL and renders nothing
 * without one, because an identicon standing in for a person on a
 * client-facing message is worse than showing no photo.
 *
 * All methods default to the current logged-in user. Callers
 * may pass an explicit user_id but generally should not -- the
 * AJAX save handler ignores any user_id from POST and always
 * writes to the current user.
 */
final class UserSettings
{
    /**
     * Accounts that could hold a CRM tier, id => WordPress
     * display_name, memoized for the request by staffRoster().
     *
     * @var array<int, string>|null
     */
    private static ?array $staffRoster = null;

    /** Raw get */
    public static function get(string $key, $default = null, ?int $userId = null)
    {
        return UserSettingsRepository::get($key, $default, $userId);
    }

    /**
     * Raw set.
     *
     * Writing a work phone revokes that team member's SMS
     * consent, because consent attaches to a number and the new
     * one was never agreed to. Handled here rather than in the
     * profile handler for the same reason clients handle it on
     * the model: the wizard, the team panel, and My Profile all
     * write through this one method, and each remembering
     * separately is how one of them stops remembering.
     *
     * The attestation is not involved. An employer attesting on
     * an employee's behalf is precisely the coercion the TCPA
     * exists to prevent, so a staff member re-asks through their
     * own three paths.
     */
    public static function set(string $key, $value, ?int $userId = null): bool
    {
        if ($key === UserSettingKeys::USER_PHONE) {
            self::revokeOnPhoneChange((string) $value, $userId);
        }

        return UserSettingsRepository::set($key, $value, $userId);
    }

    /**
     * Compare digits and clear the stamp when they differ. A
     * reformat is not a number change and must not revoke
     * anything.
     */
    private static function revokeOnPhoneChange(string $value, ?int $userId): void
    {
        $target = $userId ?? get_current_user_id();

        if ($target <= 0
            || !class_exists(StaffSmsConsent::class)
            || !StaffSmsConsent::optedIn($target)
        ) {
            return;
        }

        $before = preg_replace('/\D+/', '', self::phone($target));
        $after  = preg_replace('/\D+/', '', $value);

        if ($before === $after) {
            return;
        }

        StaffSmsConsent::revoke($target, ConsentEvidence::numberChanged());
    }

    /** Raw delete */
    public static function delete(string $key, ?int $userId = null): bool
    {
        return UserSettingsRepository::delete($key, $userId);
    }

    /** All user settings */
    public static function all(?int $userId = null): array
    {
        return UserSettingsRepository::all($userId);
    }

    /**
     * The user whose stored value for a key is exactly $value, or
     * 0. The calendar feed finds its owner this way, by the hash of
     * the token in the URL (CalendarService::feedUserId()).
     */
    public static function userIdWithValue(string $key, string $value): int
    {
        return UserSettingsRepository::userIdWithValue($key, $value);
    }

    // Typed getters

    public static function string(string $key, string $default = '', ?int $userId = null): string
    {
        return (string) self::get($key, $default, $userId);
    }

    // Convenience methods with WP fallback

    /**
     * Display name to use across CRM-rendered messages and templates.
     * Falls back to the WP user's display_name.
     *
     * Plain text: "Pat & Lee", never "Pat &amp; Lee" (see
     * plainText()). It can hold '<' and '&', so whatever prints it
     * escapes it: {{ }} in a view, esc_html() in built markup,
     * MergeTags::resolveHtml() in an email body. A text message, a
     * subject line and an iCalendar name take it as it is.
     */
    public static function displayName(?int $userId = null): string
    {
        $override = self::displayNameOverride($userId);
        if ($override !== '') {
            return $override;
        }

        $user = self::resolveUser($userId);
        return $user ? self::plainText((string) $user->display_name) : '';
    }

    /**
     * Whether this user is CRM staff: they have set a CRM display
     * name on the User tab. Distinguishes servicers from support
     * and other WordPress accounts. No WP fallback -- an account
     * with only a WordPress display_name does not count.
     */
    public static function hasDisplayName(?int $userId = null): bool
    {
        return self::string(UserSettingKeys::USER_DISPLAY_NAME, '', $userId) !== '';
    }

    /**
     * CRM display name with no WordPress fallback.
     *
     * Client-facing surfaces resolve identity through this rather
     * than displayName(): an account that never filled in My
     * Profile should fall through to the company, not surface its
     * WordPress account name to a client. Plain text, as
     * displayName() is.
     */
    public static function displayNameOverride(?int $userId = null): string
    {
        return self::plainText(self::string(UserSettingKeys::USER_DISPLAY_NAME, '', $userId));
    }

    /**
     * CRM profile email with no WordPress fallback. Same reasoning
     * as displayNameOverride(): a WordPress login address is not an
     * address the client was ever shown.
     */
    public static function emailOverride(?int $userId = null): string
    {
        return self::string(UserSettingKeys::USER_EMAIL, '', $userId);
    }

    /**
     * CRM staff as picker options, id => CRM display name, sorted
     * by name.
     *
     * A WordPress account that holds no CRM access cannot be
     * assigned work, so it is not offered. The one exception is
     * $alwaysInclude: a record's existing assignee stays selectable
     * while their access is being set up, so opening the record
     * never silently drops who it belongs to.
     *
     * @return array<int, string>
     */
    public static function crmUserOptions(int $alwaysInclude = 0): array
    {
        $options = [];

        foreach (self::staffRoster() as $id => $sortName) {
            if (Access::isCrmUser($id)) {
                $options[$id] = self::displayName($id);
            }
        }

        return self::withAssignee($options, $alwaysInclude);
    }

    /**
     * Staff who can hold a visit, in the same shape as
     * crmUserOptions(): the field tier, so a Servicer is offered
     * and can be assigned. This is the roster for holding a visit;
     * crmUserOptions() remains the lead roster, since a Servicer
     * can never lead a service. $alwaysInclude works the same way.
     *
     * @return array<int, string>
     */
    public static function fieldUserOptions(int $alwaysInclude = 0): array
    {
        $options = [];

        foreach (self::staffRoster() as $id => $sortName) {
            if (Access::isFieldUser($id)) {
                $options[$id] = self::displayName($id);
            }
        }

        return self::withAssignee($options, $alwaysInclude);
    }

    /**
     * Every account that could hold a CRM tier, id => WordPress
     * display_name, in display_name order, read once per request.
     *
     * The query asks only for accounts holding a tier capability
     * (through a role or directly) or manage_options, which the
     * user_has_cap filter turns into every tier. An unfiltered
     * get_users() primes the meta of every account on the site,
     * and a store's customers and subscribers outnumber its staff
     * by thousands. The callers still ask isCrmUser() or
     * isFieldUser() per account, so this only narrows what they
     * walk.
     *
     * @return array<int, string>
     */
    private static function staffRoster(): array
    {
        if (self::$staffRoster !== null) {
            return self::$staffRoster;
        }

        self::$staffRoster = [];

        $users = get_users([
            'capability__in' => array_merge(Access::allCaps(), ['manage_options']),
            'orderby'        => 'display_name',
            'order'          => 'ASC',
        ]);

        foreach ($users as $user) {
            self::$staffRoster[(int) $user->ID] = (string) $user->display_name;
        }

        return self::$staffRoster;
    }

    /**
     * Add a record's existing assignee to a roster that left them
     * out (their access is still being set up), keeping the
     * roster's display_name order.
     *
     * @param array<int, string> $options
     * @return array<int, string>
     */
    private static function withAssignee(array $options, int $userId): array
    {
        if ($userId <= 0 || isset($options[$userId])) {
            return $options;
        }

        $user = get_userdata($userId);
        if (!$user) {
            return $options;
        }

        $label    = self::displayName($userId);
        $sortName = (string) $user->display_name;
        $roster   = self::staffRoster();

        // Insert before the first name that sorts after it, so the
        // database's order for everyone else stays as it was.
        $merged = [];
        foreach ($options as $id => $name) {
            if (!isset($merged[$userId]) && strcasecmp($roster[$id] ?? '', $sortName) > 0) {
                $merged[$userId] = $label;
            }
            $merged[$id] = $name;
        }
        $merged[$userId] ??= $label;

        return $merged;
    }

    /**
     * Email used for test sends and {sender_email} merge tag.
     * Falls back to the WP user's user_email.
     */
    public static function email(?int $userId = null): string
    {
        $override = self::string(UserSettingKeys::USER_EMAIL, '', $userId);
        if ($override !== '') {
            return $override;
        }

        $user = self::resolveUser($userId);
        return $user ? (string) $user->user_email : '';
    }

    /**
     * Phone used for MMS test sends. Override only -- empty when
     * not set on the User tab.
     */
    public static function phone(?int $userId = null): string
    {
        return self::string(UserSettingKeys::USER_PHONE, '', $userId);
    }

    /**
     * Email signoff used for the {signoff} merge tag.
     *
     * Three-tier resolution:
     *   1. User override (My Profile tab)
     *   2. System default (Settings > Communication)
     *   3. Hard-coded floor: "Best,\n{sender_name}"
     *
     * The hard-coded floor still includes a {sender_name} merge
     * tag so MergeTags::resolve will substitute the actual name
     * when rendering the body.
     */
    public static function signoff(?int $userId = null): string
    {
        $override = self::string(UserSettingKeys::USER_EMAIL_SIGNOFF, '', $userId);
        if ($override !== '') {
            return $override;
        }

        $system = (string) Settings::get(SettingKeys::EMAIL_SIGNOFF_DEFAULT, '');
        if ($system !== '') {
            return $system;
        }

        return "Best regards,\n{sender_name}";
    }

    /**
     * Drawn signature (base64 PNG data URI) for the authorization
     * line of signed documents. Override only -- empty until the
     * user draws one on the My Profile tab.
     */
    public static function signature(?int $userId = null): string
    {
        return self::string(UserSettingKeys::USER_SIGNATURE, '', $userId);
    }

    // Internal

    /**
     * A stored name as the text it stands for. WordPress saves
     * display_name with &, < and > encoded (pre_user_display_name
     * runs _wp_specialchars()), sanitize_text_field() saves a lone
     * '<' in an override as &lt;, and the install wizard used to
     * prefill the override from display_name, so some overrides were
     * saved encoded. Printed through {{ }}, any of these showed the
     * entity ("Pat &amp; Lee").
     */
    private static function plainText(string $name): string
    {
        return wp_specialchars_decode($name, ENT_QUOTES);
    }

    private static function resolveUser(?int $userId): ?\WP_User
    {
        $resolvedId = $userId ?: get_current_user_id();
        if (!$resolvedId) {
            return null;
        }

        $user = get_user_by('id', $resolvedId);
        return $user instanceof \WP_User ? $user : null;
    }
}
