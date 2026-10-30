<?php
// src/Data/SmsConsentCopy.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Data;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Every piece of SMS consent wording, in one place.
 *
 * Read by the consent panel, the public consent page, the
 * attestation dialog, the welcome email block, the opt-in
 * notifiers, and the toll-free verification kit. They all have to
 * agree, because the invitation a client reads and the disclosure
 * stored against their grant are supposed to describe the same
 * thing. When the invitation lived in the welcome trigger it
 * promised that consent was not a condition of purchase, which is
 * written-tier language, and linked to a page storing service
 * wording. Two scopes for one grant.
 *
 * The disclosure pair are stock defaults. Admin overrides live in
 * SMS_SERVICE_CONSENT_TEXT and SMS_MARKETING_CONSENT_TEXT, and
 * clearing either restores the text here.
 *
 * The service disclosure must never mention promotions, offers,
 * or discounts. If it does, it is promotional wording and every
 * express grant made against it is mis-scoped.
 *
 * The marketing disclosure must keep the phrase about consent not
 * being a condition of purchase, and the mention of automated
 * technology. Those are defining elements of prior express
 * written consent, and without them the grant is not written-tier
 * however well it was signed.
 */
final class SmsConsentCopy
{
    /**
     * Bump on any change to attestation(). A stored version below
     * this one means the customer agreed to different words, so
     * the dialog reopens and express auto-grant pauses until they
     * answer again. Grants already made stand: they were valid
     * when they were made.
     */
    public const ATTESTATION_VERSION = 1;

    /** Bump on any change to promotionalAck(). */
    public const PROMO_ACK_VERSION = 1;

    // -- Business attestation ---------------------------------------

    /**
     * The representation an owner makes about their own intake
     * practice. Not consent from any individual: it is the
     * software's record that the words are said when a number is
     * taken.
     */
    public static function attestation(): string
    {
        return __('I tell customers, at the time I take their phone number, that I will text them about their jobs, appointments, invoices, and service visits, and that they can reply STOP at any time to stop receiving them. I understand this is required by federal law and by mobile carriers, that it applies to every number entered into this CRM by anyone on my team, and that I am responsible for it being true.',
            'the-solo-software-group-works'
        );
    }

    /**
     * Shown when a user first edits the body of a system MMS
     * notifier that sends on express consent.
     */
    public static function promotionalAck(): string
    {
        return __('This message goes out on service consent, which does not cover promotions. Adding an offer, a discount, or a sales line turns the whole message into a marketing message, and marketing texts need written consent. If that is what you want, tick the promotional content box on this notifier and it will only send to clients who gave it.',
            'the-solo-software-group-works'
        );
    }

    // -- Disclosures ------------------------------------------------

    /**
     * The disclosure body for a tier as it will actually render:
     * the admin's text when set, the stock default when not. One
     * definition, so the ledger stores exactly what was on screen.
     */
    public static function disclosure(string $tier): string
    {
        $key = $tier === SmsConsentTier::WRITTEN
            ? SettingKeys::SMS_MARKETING_CONSENT_TEXT
            : SettingKeys::SMS_SERVICE_CONSENT_TEXT;

        $custom = trim(Settings::string($key, ''));

        if ($custom !== '') {
            return $custom;
        }

        return $tier === SmsConsentTier::WRITTEN
            ? self::marketingDisclosure()
            : self::serviceDisclosure();
    }

    /**
     * Express tier, stock default.
     *
     * Deliberately does not restate STOP and HELP. They appear in
     * the checkbox label the recipient agrees to and again under
     * their own headings on the consent page, which is where a
     * carrier reviewer looks. A third time read as filler.
     */
    public static function serviceDisclosure(): string
    {
        return __('By opting in, you agree to receive text messages about your account, appointments, invoices, and service updates.',
            'the-solo-software-group-works'
        ) . "\n\n" . __('Message frequency varies based on your account activity. Message and data rates may apply.',
            'the-solo-software-group-works'
        );
    }

    /** Written tier, stock default. */
    public static function marketingDisclosure(): string
    {
        $company = Settings::companyName();

        return sprintf(
            /* translators: %s is the business name. */
            __('By opting in, you agree to receive text messages from %s, including promotional messages: special offers, seasonal pricing, and news about services you might want.',
                'the-solo-software-group-works'
            ),
            $company
        ) . "\n\n" . __('These messages may be sent using automated technology. Message frequency varies. Message and data rates may apply. Reply STOP to cancel or HELP for help.',
            'the-solo-software-group-works'
        ) . "\n\n" . __(
            'Consent is not a condition of any purchase.',
            'the-solo-software-group-works'
        );
    }

    /**
     * Disclosure for a team member.
     *
     * Not admin-editable, and not the client text. Staff consent
     * to internal work notifications, while the client wording
     * describes the appointment and billing program a carrier
     * reviews. Showing one and recording the other would evidence
     * consent to something nobody agreed to.
     */
    public static function staffDisclosure(): string
    {
        return __('By opting in, you agree to receive work text messages from this business: job assignments, schedule changes, reminders, and alerts about the clients you handle.',
            'the-solo-software-group-works'
        ) . "\n\n" . __('These are work messages, not marketing. Message frequency varies with your workload. Message and data rates may apply.',
            'the-solo-software-group-works'
        );
    }

    // -- Asks -------------------------------------------------------

    /**
     * The label beside the unchecked box, per tier. Never
     * preselected anywhere: an unchecked box plus a deliberate
     * submit is what makes the grant a signed writing under
     * E-SIGN.
     */
    public static function checkboxLabel(string $tier): string
    {
        return $tier === SmsConsentTier::WRITTEN
            ? __('Yes, text me offers and news as well. I understand this is not required to buy anything.',
                'the-solo-software-group-works'
            )
            : __('Yes, text me about my appointments, invoices, and service updates.',
                'the-solo-software-group-works'
            );
    }

    /**
     * Lead-in above the box on a client-facing page, and the body
     * of the block folded into the welcome email. Scoped to the
     * tier being asked for so the invitation and the stored
     * disclosure cannot describe different things.
     */
    public static function inviteBody(string $tier): string
    {
        $company = Settings::companyName();

        if ($tier === SmsConsentTier::WRITTEN) {
            return sprintf(
                /* translators: %s is the business name. */
                __('You already get service texts from %s. Would you like offers and news by text as well? Message frequency varies, message and data rates may apply, and you can reply STOP at any time. Consent is not a condition of any purchase.',
                    'the-solo-software-group-works'
                ),
                $company
            );
        }

        return sprintf(
            /* translators: %s is the business name. */
            __('Would you like text updates from %s? We use text messages for appointment reminders, invoices, and updates about your work. Message frequency varies, message and data rates may apply, and you can reply STOP at any time.',
                'the-solo-software-group-works'
            ),
            $company
        );
    }

    /** Button label on the emailed ask, per tier. */
    public static function inviteButton(string $tier): string
    {
        return $tier === SmsConsentTier::WRITTEN
            ? __('Turn on offers by text', 'the-solo-software-group-works')
            : __('Set up text updates', 'the-solo-software-group-works');
    }

    // -- Opting back out --------------------------------------------

    /**
     * The line the email unsubscribe page adds for a recipient who
     * also holds promotional text consent.
     *
     * The two are independent in the data model: a client can hold
     * written SMS consent while unsubscribed from marketing email,
     * and the reverse. Somebody who has just asked for the offers
     * to stop reasonably expects them to have stopped, so the page
     * says plainly that they have not, and offers the second
     * opt-out as its own click.
     */
    public static function marketingStopInvite(): string
    {
        $company = Settings::companyName();

        return sprintf(
            /* translators: %s is the business name. */
            __('You also agreed to receive promotional texts from %s. Those are a separate agreement, so unsubscribing from email does not stop them.',
                'the-solo-software-group-works'
            ),
            $company
        );
    }

    /** Button label beside the invitation above. */
    public static function marketingStopButton(): string
    {
        return __('Stop promotional texts', 'the-solo-software-group-works');
    }

    /**
     * What the page says once they are stopped.
     *
     * Names what survives, because the opt-out is a downgrade
     * rather than a revocation and somebody who still wants their
     * invoice should not be left wondering whether they have just
     * switched it off.
     */
    public static function marketingStopConfirmed(): string
    {
        return __('Promotional texts are stopped. You will still get texts about your appointments, invoices, and service visits, and you can reply STOP to any of them to end those as well.',
            'the-solo-software-group-works'
        );
    }

    // -- Toll-free verification kit ---------------------------------

    /**
     * The words said out loud at intake.
     *
     * Written to double as the simulated conversation Twilio asks
     * for when a submission names verbal consent, so a customer
     * can paste it straight into the form.
     */
    public static function verbalScript(): string
    {
        $company = Settings::companyName();

        return sprintf(
            /* translators: %s is the business name. */
            __("Staff: \"What is the best number to reach you on?\"\nCustomer: gives their mobile number.\nStaff: \"Thanks. We will text you from %s about your appointment times, any changes, and your invoice. Message and data rates may apply, and you can reply STOP at any time to stop the texts. Is that alright?\"\nCustomer: agrees.\nStaff: records the number in the CRM, which stores the date, the staff member, and the wording above against that customer.",
                'the-solo-software-group-works'
            ),
            $company
        );
    }

    /** The opt-in workflow description field on the TFV form. */
    public static function optinWorkflow(): string
    {
        $company = Settings::companyName();

        return sprintf(
            /* translators: %s is the business name. */
            __('Customers give %s their mobile number when booking work, in person or by phone, and are told at that moment that we will text them about their appointments, invoices, and service visits, and that they can reply STOP at any time. Customers may also opt in themselves from a link emailed to their own address, or from an unchecked consent box on their proposal or invoice page. Promotional texts are asked for separately and are never sent on service consent alone.',
                'the-solo-software-group-works'
            ),
            $company
        );
    }

    /** How consent is recorded and kept, for the TFV form. */
    public static function recordKeeping(): string
    {
        return __('Every consent event is written to an append-only ledger inside the CRM: the date and time, how it was captured, the exact disclosure that was shown, the name, email, and phone number as they stood at that moment, and the staff member who recorded it. Opt-outs are written the same way. The ledger holds no foreign keys and is never purged, so the record survives the deletion of the customer it concerns and remains available for the full claim period.',
            'the-solo-software-group-works'
        );
    }
}
