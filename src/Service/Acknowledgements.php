<?php
// src/Service/Acknowledgements.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\AI\AISettings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Settings\UserSettingKeys;

/**
 * What this person still has to be shown, and the record that
 * they were.
 *
 * Two acknowledgements exist and they are different animals, so
 * they are stored differently.
 *
 * Legal is per user. The Terms and the Privacy Policy describe
 * what someone is using and what is done with what they type, so
 * every human who opens the CRM sees them once. A site-wide flag
 * would mean the admin accepted on behalf of staff who joined a
 * year later and never saw either document.
 *
 * Managed AI is per site. It is not a personal agreement, it is a
 * configuration decision that routes client records to a third
 * party for the whole install, and only an admin can make it. Per
 * user, the second admin to log in would be asked to consent to
 * something already running.
 *
 * Both carry a version. Bumping one retires every stored answer
 * of that kind and asks again, which is the mechanism for a
 * document revision or a sub-processor change that needs fresh
 * consent rather than the notice the DPA already commits to.
 *
 * @see AISettings::providerMode() for the gate managed feeds
 */
final class Acknowledgements
{
    /**
     * Bump when the Terms or the Privacy Policy change in a way a
     * user should see. One number covers both because they are
     * published together, linked together, and read together; two
     * consecutive full-screen prompts on a phone produce reflexive
     * tapping, which is worse evidence than one screen someone
     * actually read.
     */
    public const LEGAL_VERSION = 2;

    // -- Legal, per user

    public static function legalAccepted(?int $userId = null): bool
    {
        return UserSettings::string(UserSettingKeys::LEGAL_ACK_AT, '', $userId) !== ''
            && (int) UserSettings::string(UserSettingKeys::LEGAL_ACK_VERSION, '0', $userId)
                === self::LEGAL_VERSION;
    }

    /**
     * Whether the gate should stand in front of this request.
     *
     * Logged-out and non-CRM accounts are excluded because they
     * never reach a CRM screen in the first place, and answering
     * for someone who cannot use the plugin would store consent
     * that means nothing. The line is the field tier, the floor
     * every staff role holds; at core, a Servicer would never be
     * asked to accept the Terms.
     */
    public static function legalPending(): bool
    {
        return is_user_logged_in()
            && Access::can(Access::CAP_FIELD)
            && !self::legalAccepted();
    }

    public static function acceptLegal(?int $userId = null): void
    {
        UserSettings::set(UserSettingKeys::LEGAL_ACK_AT, current_time('mysql'), $userId);
        UserSettings::set(
            UserSettingKeys::LEGAL_ACK_VERSION,
            (string) self::LEGAL_VERSION,
            $userId
        );
    }

    /**
     * Display date of this user's acceptance, or an empty string.
     * The stamp is site time (current_time('mysql')), so it is read
     * in the site's timezone; parsed as UTC, it would shift by the
     * offset and could land on the day before.
     */
    public static function legalAcceptedOn(?int $userId = null): string
    {
        $at = UserSettings::string(UserSettingKeys::LEGAL_ACK_AT, '', $userId);

        if ($at === '') {
            return '';
        }

        $date = mysql2date('F j, Y', $at);

        return is_string($date) ? $date : '';
    }

    // -- Managed AI, per site

    /**
     * Whether to raise the managed disclosure unprompted, on a
     * dashboard someone merely opened.
     *
     * Answered either way closes it. Nobody should meet the same
     * dialog every time they log in because they said no once.
     */
    public static function managedPending(): bool
    {
        return Access::isSovereign()
            && Access::can(Access::CAP_ADMIN)
            && class_exists(AISettings::class)
            && !AISettings::managedAnswered();
    }

    /**
     * Whether to offer managed AI at the moment a Sovereign
     * licence is entered.
     *
     * A weaker test than managedPending on purpose. Typing a
     * Sovereign key is someone deliberately buying the tier that
     * includes this, and it is the right moment to offer it even
     * if they turned it down on an earlier licence. Declining
     * silences the dashboard, not the purchase.
     */
    public static function managedOfferable(): bool
    {
        return Access::isSovereign()
            && Access::can(Access::CAP_ADMIN)
            && class_exists(AISettings::class)
            && !AISettings::managedAcknowledged();
    }
}
