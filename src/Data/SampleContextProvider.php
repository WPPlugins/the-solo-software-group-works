<?php
// src/Data/SampleContextProvider.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Data;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Service\EmailService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\NotifierHtml;
use TSSG\Works\Utils\RawHtml;
use TSSG\Works\Utils\PhotoHtmlBuilder;

/**
 * Stub merge-tag values for test sends.
 *
 * Used when no real recipient or domain object is available
 * to source values from. Sender values come from UserSettings
 * with WP user profile fallbacks. Company values come from
 * Settings. Domain values are static stubs: core's are the
 * consent and verification blocks, and each installed app's
 * sampleContext() covers every tag its own groups offer.
 *
 * Test sends render against this map alone, never against
 * buildContext, so a tag missing here reaches the admin's inbox
 * as a literal. Every tag MergeTags::knownTagNames() names must
 * have an entry, the ones a group offers and the ones a send fills
 * at dispatch, including those that legitimately resolve to empty.
 *
 * A test renders one channel, as a real send does, and the blocks
 * buildContext shapes per channel are sampled for that channel
 * through the same MergeTags helpers where they take plain values.
 * A map built once for email put its markup into text messages as
 * literal angle brackets.
 */
final class SampleContextProvider
{
    /**
     * @param string $channel MergeTags::CHANNEL_EMAIL or
     *                        MergeTags::CHANNEL_MMS
     * @return array<string, RawHtml|string>
     */
    public static function sampleContext(string $channel): array
    {
        $user       = wp_get_current_user();
        $senderName = UserSettings::displayName();

        $sample = [
            'sender_name'  => $senderName,
            'sender_email' => UserSettings::email() ?: $user->user_email,
            'sender_photo' => PhotoHtmlBuilder::fromUserPhoto($user->ID),
            'signoff'      => MergeTags::renderSignoff(
                UserSettings::signoff(),
                $senderName,
                $channel
            ),
            'company_name'    => Settings::string(SettingKeys::COMPANY_NAME, 'Your Company'),
            'company_phone'   => Settings::string(SettingKeys::COMPANY_PHONE, '(555) 000-0000'),
            'company_address' => Settings::companyAddress()
                ?: '123 Main St, Columbia, SC, 29201',
            'company_email'   => EmailService::businessAddress()
                ?: (string) get_option('admin_email'),
            'company_logo'    => PhotoHtmlBuilder::fromLogoUrl(
                Settings::string(SettingKeys::COMPANY_LOGO_URL, ''),
                Settings::string(SettingKeys::COMPANY_NAME, 'Your Company')
            ),

            // Self-omitting blocks injected at dispatch, not offered
            // in the picker. Sampled populated so a test send shows
            // the fullest shape the template can take. The welcome's
            // SMS ask is the exception: the verify block is sampled
            // in the form it takes when no ask leads it.
            'consent_block' => '',
            'verify_block' => RawHtml::from(
                '<p>Please verify your email address to get started:</p>'
                . NotifierHtml::button('#verify-test', 'Verify email', 'primary')
            ),
            'subscribe_block' => RawHtml::from(
                '<p>We would also like to send you the occasional offer '
                . 'and update:</p>'
                . NotifierHtml::button(
                    '#marketing-optin-test',
                    'Confirm subscription',
                    'secondary'
                )
            ),
            'verify_link'          => '#verify-test',

            // Retired from the picker; the footer owns the real
            // link. Kept resolving to empty so a hand-typed
            // leftover previews the way it will actually send.
            'unsubscribe_link'     => '',
            'sms_optin_link'           => '#sms-optin-test',
            'marketing_optin_link'     => '#marketing-optin-test',

            // Mail's notifiers (MAIL.md, Part 14), set at dispatch by
            // Mail\Alerts, Mail\Digest and Mail\AfterHours
            'mail_from'          => 'Jordan Lee',
            'mail_subject'       => 'Question about Tuesday',
            'mail_mailbox'       => EmailService::businessAddress() ?: 'hello@example.com',
            'mail_link'          => '#mail-test',
            'mail_assigned_by'   => $senderName,
            'mail_waiting'       => RawHtml::from(
                '<ul><li><a href="#mail-test">Question about Tuesday</a> from Jordan Lee, since 8:12 am</li>'
                . '<li><a href="#mail-test">Gutter quote</a> from Sam Rivera, since 12 Dec</li></ul>'
            ),
            'mail_waiting_count' => '2',
            'mail_hours'         => 'Monday to Friday, 9:00 am to 5:00 pm',
        ];

        foreach (Apps::all() as $app) {
            $sample += $app::sampleContext($channel);
        }

        return $sample;
    }
}
