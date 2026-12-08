<?php
// src/Components/UserProfileFields.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Service\StaffSmsConsent;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;

/**
 * CRM profile fields for the current user.
 *
 * Single source for the profile field set, shared by the
 * Settings My Profile tab and the install wizard's Your
 * Profile step (the RoleAssignment precedent). Every field
 * autosaves per user through user-settings-save.js via the
 * user-setting-key attribute.
 *
 * The signature pad composes only where asked (the Settings
 * tab); the wizard keeps step four light. Prefills mark
 * fields whose rendered value came from the WordPress
 * profile rather than a stored override, so wizard.js can
 * persist them on Next.
 *
 * Work-text consent sits with the phone field because it is
 * about that number, and living here means the wizard gets it
 * without a second implementation. State is read rather than
 * passed: it belongs to whoever is signed in, so neither caller
 * has anything useful to say about it.
 *
 * The Display Name, Email, Phone and Profile Photo help is worded
 * for the viewer. A Servicer (field tier, no core) sends visit logs
 * and receipts but never a test send or a signed document, and the
 * SMS assistant refuses them, so their help says what the field is
 * for them: the name, Reply-To and {sender_photo} on what they
 * send, where their visit texts go, and {servicer_photo} in the
 * reminders for the visits they take (a Servicer is never a
 * service's lead, but the reminder names the visit's assignee).
 * That wording needs the visits (Services available) and names
 * Work Text Messages only where the build carries it; a field-only
 * account without them (the free build still installs the role)
 * reads a neutral line. A CRM User's Phone and Profile Photo help
 * are build-aware the same way (carries()): MMS test sends only
 * with SMS, the SMS assistant only with SMS and AI,
 * {servicer_photo} only with the services module, named for the
 * visits they take and the unassigned visits of services they lead.
 */
class UserProfileFields extends Component
{
    public array  $values;
    public bool   $includeSignature;
    public array  $prefills;
    public bool   $smsHasPhone;
    public bool   $smsOptedIn;
    public string $smsStatusLine;
    public string $displayNameDescription;
    public string $emailDescription;
    public string $phoneDescription;
    public string $photoDescription;

    /**
     * The Identity section's hint. Settings > Mail, where the
     * company's name and reply address are set, is the admin tier's,
     * so only an admin is pointed there; everyone else reads the same
     * fallback without the tab they cannot open.
     */
    public string $identityHint;

    /**
     * @param array $values   user_* key => stored override ('' when unset)
     * @param bool  $includeSignature render the signature section
     * @param array $prefills user_* key => bool, rendered value is a prefill
     */
    public function __construct(
        array $values,
        bool  $includeSignature = false,
        array $prefills = []
    ) {
        $this->values           = $values;
        $this->includeSignature = $includeSignature;
        $this->prefills         = $prefills;

        $userId = get_current_user_id();
        $stamp  = class_exists(StaffSmsConsent::class) ? StaffSmsConsent::stamp($userId) : '';

        $this->smsHasPhone   = trim(UserSettings::phone($userId)) !== '';
        $this->smsOptedIn    = $stamp !== '';
        $this->smsStatusLine = $stamp !== ''
            ? 'You agreed on ' . FormatUtils::date($stamp, 'F j, Y') . '.'
            : '';

        $this->identityHint = Access::can(Access::CAP_ADMIN)
            ? __('What clients see when you send. Anything left blank falls back to the company\'s defaults; its name and reply address are set in Settings > Mail.', 'the-solo-software-group-works')
            : __('What clients see when you send. Anything left blank uses the company\'s defaults.', 'the-solo-software-group-works');

        // The help names only what this build carries: on the free
        // build there are no text messages, no assistant and no visits.
        if (Access::isCrmUser($userId)) {
            $this->displayNameDescription = __('The From name on your email, and {sender_name} in bodies and on signed documents.', 'the-solo-software-group-works');
            $this->emailDescription = __('The Reply-To on your email, {sender_email} in bodies, and where email test sends go.', 'the-solo-software-group-works');
            $this->phoneDescription = self::corePhoneDescription();
            $this->photoDescription = Access::carries(Access::FEATURE_SERVICES)
                ? __('{sender_photo} in your messages, {servicer_photo} in reminders for the visits you take, and for visits with no servicer on services you lead. Omitted entirely when unset.', 'the-solo-software-group-works')
                : __('{sender_photo} in your messages. Omitted entirely when unset.', 'the-solo-software-group-works');
        } elseif (Access::available(Access::FEATURE_SERVICES)) {
            $this->displayNameDescription = __('The From name on the visit logs and payment receipts you send, and {sender_name} in them.', 'the-solo-software-group-works');
            $this->emailDescription = __('The Reply-To on the visit logs and payment receipts you send, and {sender_email} in them.', 'the-solo-software-group-works');
            $this->phoneDescription = class_exists(StaffSmsConsent::class)
                ? __('Where texts about your visits go, if Work Text Messages is on.', 'the-solo-software-group-works')
                : __('Where texts about your visits go.', 'the-solo-software-group-works');
            $this->photoDescription = __('{sender_photo} in the visit logs and receipts you send, {servicer_photo} in reminders for the visits you take. Omitted entirely when unset.', 'the-solo-software-group-works');
        } else {
            $this->displayNameDescription = __('Your name as it appears on messages you send.', 'the-solo-software-group-works');
            $this->emailDescription = __('Your work email address.', 'the-solo-software-group-works');
            $this->phoneDescription = __('Your work phone number.', 'the-solo-software-group-works');
            $this->photoDescription = __('{sender_photo} in your messages. Omitted entirely when unset.', 'the-solo-software-group-works');
        }
    }

    /** A CRM User's phone help, by what the build carries. */
    private static function corePhoneDescription(): string
    {
        if (!Access::carries(Access::FEATURE_SMS)) {
            return __('Your work phone number.', 'the-solo-software-group-works');
        }

        return Access::carries(Access::FEATURE_AI)
            ? __('Where MMS test sends go. Also the number the AI assistant recognizes when you text it, if SMS Assistant is on.', 'the-solo-software-group-works')
            : __('Where MMS test sends go.', 'the-solo-software-group-works');
    }

    /** '1' when the field's rendered value is an uncommitted prefill. */
    public function prefillFlag(string $key): string
    {
        return !empty($this->prefills[$key]) ? '1' : '0';
    }

    public function render(): string
    {
        return 'admin.components.user-profile-fields';
    }
}
