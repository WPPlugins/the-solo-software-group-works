<?php
// src/Settings/UserSettingKeys.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Settings;

defined('ABSPATH') || exit;

/**
 * Central list of all per-user setting keys.
 *
 * Stored in WordPress user_meta with the prefix tssg_user_
 * (managed by UserSettingsRepository).
 *
 * These override WP defaults for TSSG contexts -- the user's
 * display name, email, phone, and photo as the CRM should
 * present them. WP profile values stay the source of truth
 * elsewhere; the override only applies inside the CRM.
 */
final class UserSettingKeys
{
    const USER_DISPLAY_NAME = 'user_display_name';
    const USER_EMAIL        = 'user_email';
    const USER_PHONE        = 'user_phone';
    const USER_PHOTO_URL    = 'user_photo_url';
    const USER_EMAIL_SIGNOFF = 'user_email_signoff';
    const USER_SIGNATURE     = 'user_signature';

    // Legal acknowledgement. Per user because the Terms and the
    // Privacy Policy describe what this person is using and what
    // is done with what they type; a site-wide flag would mean
    // staff added next year never saw either. The version is
    // stored alongside so bumping Acknowledgements::LEGAL_VERSION
    // asks everyone again.
    const LEGAL_ACK_AT      = 'legal_ack_at';
    const LEGAL_ACK_VERSION = 'legal_ack_version';

    // The notice every user of a business mailbox accepts before
    // they first open one (MAIL.md, Part 4): when, and which
    // wording, so a changed wording asks again. Stored as the legal
    // acknowledgement is, and written by MailPrefsHandler alone.
    const MAIL_NOTICE_AT      = 'mail_notice_at';
    const MAIL_NOTICE_VERSION = 'mail_notice_version';

    // Where a person left the Mail page: the mailbox, the view and
    // the tab, as one array. MailPrefsHandler is its only writer.
    const MAIL_PREFS = 'mail_prefs';

    // SMS consent for a team member. Staff are subscribers under
    // TCPA, so consent is an affirmative record: the stamp is the
    // whole test and its absence means no texting. A saved work
    // phone is a number, not agreement. Token and expiry back the
    // emailed opt-in link; the IP is stamped alongside the answer
    // and the ledger holds the durable evidence.
    const SMS_OPTIN_AT      = 'sms_optin_at';
    const SMS_OPTIN_IP      = 'sms_optin_ip';
    const SMS_OPTIN_TOKEN   = 'sms_optin_token';
    const SMS_OPTIN_EXPIRES = 'sms_optin_expires';

    // The app the shell renders in for this person (APPS.md, The
    // active app): a slug from Apps::forUser(). Apps::active()
    // writes it when the page's owner flips it and when nothing
    // usable is stored; the nonced switch (AppSwitch) writes it on
    // a tap in the app grid. A core page never changes it, so a
    // person following a link stays in the app they were in.
    const ACTIVE_APP = 'active_app';

    // The calendar's view, scope, layers and the "Remind me about
    // my visits" switch, as one array (meta tssg_user_calendar_prefs,
    // read through CalendarService::prefs()). CalendarHandler's
    // prefs route is its only writer, so it stays off
    // UserSettingsSaveHandler::EDITABLE_KEYS.
    const CALENDAR_PREFS = 'calendar_prefs';

    // The order the person keeps each app's dashboard panels in, as
    // one array of app slug => panel keys (meta
    // tssg_user_dashboard_order, read through DashboardLayout). An
    // app with no entry draws its default order. DashboardHandler is
    // its only writer, so it stays off
    // UserSettingsSaveHandler::EDITABLE_KEYS.
    const DASHBOARD_ORDER = 'dashboard_order';

    // The personal calendar feed. The hash is sha256 of the feed
    // token, never the token itself, so a database read cannot
    // rebuild anyone's link; no hash means the feed is off. Detail
    // is '1' when the person opts in to client names and addresses
    // in their feed. A manager's feed scope rides CALENDAR_PREFS
    // as 'feed_scope'. CalendarHandler's feed_token route writes
    // all three; TeamRoleHandler only clears them, retiring a feed
    // on Remove access and turning one off from the Team tab. They
    // stay off UserSettingsSaveHandler::EDITABLE_KEYS too.
    const CALENDAR_FEED_HASH   = 'calendar_feed_hash';
    const CALENDAR_FEED_DETAIL = 'calendar_feed_detail';
}

