<?php
// src/Controllers/Admin/SettingsController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin;

defined('ABSPATH') || exit;

use TSSG\Works\AI\AISettings;
use TSSG\Works\AI\Drivers\DirectHttpDriver;
use TSSG\Works\Apps\Apps;
use TSSG\Works\AI\Mcp\McpSettingsView;
use TSSG\Works\AI\ManagedUsage;
use TSSG\Works\Repository\AIUsageLogRepository;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Edition;
use TSSG\Works\Bootstrap\UpgradeRunner;
use TSSG\Works\Controllers\Admin\Abstract\AbstractController;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Settings\UserSettingKeys;
use TSSG\Works\Settings\TeamList;
use TSSG\Works\Data\Countries;
use TSSG\Works\Data\SmsConsentCopy;
use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Utils\ClientIp;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Vendor;
use TSSG\Works\Controllers\Public\SmsConsentController;
use TSSG\Works\Service\Acknowledgements;
use TSSG\Works\Service\CalendarService;
use TSSG\Works\Service\SmsAttestation;
use TSSG\Works\Service\StaffSmsConsent;
use TSSG\Works\Service\LicenseService;
use TSSG\Works\Service\UpdateStatus;
use TSSG\Works\Tasks\Scheduler;
use TSSG\Works\Handlers\ExportStreamHandler;
use TSSG\Works\Handlers\FileUploadHandler;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\Mail\Correspondence;
use TSSG\Works\Mail\HostCaps;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Mail\MailSetup;
use TSSG\Works\Sending\Sends;
use TSSG\Works\Crm\Repository\ContactRepository;
use TSSG\Works\Crm\Repository\ResidentialClientRepository;

/**
 * Main Settings Controller
 *
 * Displays the settings in a tabbed interface: My Profile, core's
 * admin tabs, then the active app's own (APPS.md, Settings).
 * Uses autosave (settings-save.js + user-settings-save.js)
 * rather than form submission.
 *
 * The page itself is field tier: every staff account, a
 * Servicer included, has My Profile, which signs their own
 * documents and notifications and carries the photo their
 * visit reminders show. Every other tab (including Team) is
 * admin tier: the tab list is gated in getTabs(), the tab
 * data is withheld in render(), and the blade guards the
 * admin slots so their markup and secrets never reach a
 * non-admin's DOM.
 *
 * The User tab is per-user (WP user_meta via UserSettings).
 * Every other tab is global (the settings table via Settings).
 * An app's tab is a panel the Tabs component includes with the
 * data the app's settingsTabData() returns for it.
 */
class SettingsController
{
    public const SLUG = 'tssg-settings';

    protected const TAB_PATH = 'admin.modules.settings.tabs';

    /** @var array<string, array>|null the active app's tabs the current user may open, memoized */
    private ?array $appTabs = null;

    public function register(): void
    {
        // Settings is core's and every app's, and a Servicer's holds
        // My Profile alone, so the browser's tab says Settings too,
        // where it said CRM Settings (Grok's receipt of 3.1.1-rc.2)
        add_submenu_page(
            AbstractController::HIDDEN_PARENT,
            'Settings',
            'Settings',
            Access::CAP_FIELD,
            self::SLUG,
            [$this, 'render']
        );
    }

    /** The slug register() answers, so AdminMenu can place a nav entry behind it. */
    public function pageSlug(): string
    {
        return self::SLUG;
    }

    public function render(): void
    {
        // The page is registered under this capability and core
        // refuses the request before this runs; the check is restated
        // here, where the request is read.
        if (!current_user_can(Access::CAP_FIELD)) {
            wp_die('You do not have permission to access this page.', 'Access denied', ['response' => 403]);
        }

        $isAdmin = Access::can(Access::CAP_ADMIN);
        $tabs    = $this->getTabs();

        // Which paid modules this build carries. The free build
        // strips their classes, and each tab's data has to come
        // out edition-safe rather than fatal.
        $hasAi       = class_exists(AISettings::class);
        $hasLicense  = class_exists(LicenseService::class);
        $hasStaffSms = class_exists(StaffSmsConsent::class);

        // An admin-only tab slug from a non-admin falls back to
        // My Profile instead of rendering an empty panel.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
        $activeTab = sanitize_key($_GET['tab'] ?? 'user');
        if (!isset($tabs[$activeTab])) {
            $activeTab = 'user';
        }

        // The active app's tabs arrive as panels, each with the data
        // the app builds for it.
        $app       = Apps::get(Apps::active());
        $panels    = [];
        $panelData = [];

        foreach ($this->appTabs() as $key => $tab) {
            $panels[$key]    = $tab['view'];
            $panelData[$key] = $app::settingsTabData($key);
        }

        $data = [
            'tabPath'      => self::TAB_PATH,
            'activeTab'    => $activeTab,
            'panels'       => $panels,
            'panelData'    => $panelData,
            // Set by license.js on the reload that follows activating a
            // Sovereign key. The disclosure cannot be opened in place
            // because every tab on the page was rendered before the
            // licence existed, so the reload carries the intent across
            // and the freshly rendered page raises it.
            'managedConsentAuto' => $hasAi
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
                && isset($_GET['tssg_managed_consent'])
                && Acknowledgements::managedOfferable(),
            'isAdmin'      => $isAdmin,
            'tabs'         => $tabs,
            'productName'  => Edition::name(),
            'userSettings' => $this->getUserSettings(),
            // The document signature pad: only core prepares and
            // signs proposals (a Servicer is never prepared_by).
            'profileSignature' => Access::can(Access::CAP_CORE),
            'calendarFeed' => $this->calendarFeedView(),
            'connectedApps' => class_exists(McpSettingsView::class) ? McpSettingsView::forUser(get_current_user_id()) : [],
            'ownUsage'       => $this->getOwnUsage(),
            'ownUsageDetail' => $this->ownUsageDetail(),
            'ownUsageNote'   => $this->ownUsageNote(),
            'aiManagedMode'  => $hasAi && AISettings::providerMode() === AISettings::MODE_MANAGED,
            'uploadHint'   => 'PNG or JPG up to ' . size_format(FileUploadHandler::maxBytes()),
            // My Profile's mail lines, for a person who holds a work email
            'userMail'     => class_exists(MailboxesListController::class) ? MailboxesListController::userMail(get_current_user_id()) : null,
        ];

        if ($isAdmin) {
            $license    = $hasLicense
                ? $this->getLicenseData()
                : ['isActive' => false, 'hasKey' => false];
            $staffOptin = $hasStaffSms
                ? StaffSmsConsent::audit()
                : ['opted_in' => 0, 'no_phone' => 0, 'pending' => 0];
            $noUsage    = ['available' => false, 'daily_used' => 0, 'daily_cap' => 0,
                'daily_resets' => '', 'monthly_pct' => 0, 'monthly_resets' => ''];

            $data += [
                'companySettings'       => $this->getCompanySettings(),
                'integrationSettings'   => $this->getIntegrationSettings(),
                'mailSettings'          => $this->getMailSettings(),
                'mailDefault'           => Mailboxes::automaticDescribed(),
                'mailSender'            => self::mailSender(),
                'mailOthers'            => Mailboxes::others(),
                'mailSetupUrl'          => MailSetup::url(),
                'mailChangeUrl'         => MailSetup::url('addresses'),
                'mailTestUrl'           => MailSetup::url('test'),
                'mailCapNote'           => Mailboxes::capNote(),
                'mailLimitLine'         => self::mailLimitLine(),
                'mailLimitNote'         => HostCaps::note(Mailboxes::automatic()),
                'mailMoreAnHour'        => HostCaps::hint(Mailboxes::automatic()),
                // The Mailboxes card in the list's place, where the build has the Mailboxes pages
                'mailCard'              => class_exists(MailboxesListController::class) && MailboxesListController::cardApplies()
                    ? MailboxesListController::card()
                    : null,
                // Work email for new teammates, its own section, where Create is possible (MAIL.md, decision 192)
                'mailTeammates'         => class_exists(MailboxesListController::class) && MailboxesListController::cardApplies()
                    ? MailboxesListController::teammates()
                    : null,
                'teamSheet'             => class_exists(MailboxesListController::class) ? MailboxesListController::sheet(false) : null,
                'systemSettings'        => $this->getSystemSettings(),
                'proxyModeOptions'      => ClientIp::MODES,
                'proxyStatus'           => ClientIp::status(),
                'aiSettings'            => $this->getAiSettings(),
                'aiConnector'           => class_exists(McpSettingsView::class) ? McpSettingsView::admin() : [],
                'aiToneOptions'         => $hasAi ? AISettings::TONE_OPTIONS : [],
                'aiProviderMode'        => $this->aiProviderView()['mode'],
                'aiModeOptions'         => $this->aiProviderView()['modeOptions'],
                'aiModeDescription'     => $this->aiProviderView()['modeDescription'],
                'aiKeysProvider'        => $this->aiProviderView()['keysProvider'],
                'aiProviderOptions'     => $hasAi ? AISettings::PROVIDER_OPTIONS : [],
                'aiDefaultModels'       => class_exists(DirectHttpDriver::class) ? DirectHttpDriver::defaultModels() : [],
                'aiManagedLine'         => $this->aiProviderView()['managedLine'],
            'aiManagedPending'      => Acknowledgements::managedPending(),
            'legalAcceptedOn'       => Acknowledgements::legalAcceptedOn(),
            'legalLinks'            => Vendor::legalLinks(),
            'managedUsage'          => $hasAi && AISettings::providerMode() === AISettings::MODE_MANAGED
                ? ManagedUsage::read()
                : $noUsage,
            'managedAllowanceHint'   => $this->managedAllowanceHint(),
                'aiSystemUrl'           => Settings::sectionUrl('system', 'tssg-license'),
                'twilioSettingsUrl'     => Settings::sectionUrl('integrations', 'tssg-twilio-section'),
                'mmsSettingsUrl'        => Settings::sectionUrl('communication', 'tssg-text-messages'),
                'twilioFromPhoneHint'   => $this->twilioFromPhoneHint(),
                'stripeWebhookUrl'      => home_url('/?tssg_stripe_webhook=1'),
                'cron'                  => Scheduler::panel(),
                'upgradeError'          => $this->upgradeErrorView(),
                'countries'             => Countries::all(),
                'smsConsentUrl'         => class_exists(SmsConsentController::class)
                    ? SmsConsentController::pageUrl()
                    : '',
                'twilioConnected'       => $this->twilioConnected(),
                'smsAttestation'        => $this->smsAttestationPanel(),
                'tfvKit'                => $this->tollFreeVerificationKit(),
                'staffOptinPending'     => $staffOptin['pending'] > 0,
                'staffOptinSummary'     => $this->staffOptinSummary($staffOptin),
                // The Team tab's first page, its search and filter answered by TeamRoleHandler as the person scrolls (MAIL.md, decision 197)
                'team'                  => class_exists(TeamList::class) ? TeamList::page() : null,
                'teamFilters'           => class_exists(TeamList::class) ? TeamList::filters() : [],
                'setupWizardUrl'        => admin_url('admin.php?page=tssg-setup'),
                'appSetups'             => $this->appSetups(),
                // Offered while an installed app hands the move a card.
                // The way back leads to this tab, where the button is.
                'moveUrl'               => Move::cards(Move::QUICKBOOKS) !== [] ? Move::url(self::SLUG, 'system') : '',
                'about'                 => UpdateStatus::current(),
                'aboutUrl'              => Vendor::ABOUT_URL,
                'license'               => $license,
                'aiLicensed'            => Access::available(Access::FEATURE_AI),
                'teamLicensed'          => Access::available(Access::FEATURE_TEAM),
                // The prompt exists only where license.js can act on
                // it; the free build has neither.
                'licensePromptAvailable' => $hasLicense,
                'showLicensePrompt'     => $hasLicense && !$license['isActive'],
                'licensePromptUrl'      => Settings::sectionUrl('system', 'tssg-license'),
            ];
        }

        tssg_works_display_view('admin.modules.settings.settings', $data);
    }

    /**
     * Tab list for the current user. My Profile is always
     * present; core's admin tabs follow for the admin tier, then
     * the active app's settingsTabs() (APPS.md, Settings), each
     * behind its own capability and, where it names one, a
     * feature the build has to carry.
     */
    private function getTabs(): array
    {
        $tabs = [
            'user' => 'My Profile',
        ];

        if (Access::can(Access::CAP_ADMIN)) {
            $tabs += [
                'company'      => 'Company',
                'integrations' => 'Integrations',
                'mail'         => 'Mail',
                'system'       => 'System',
                'ai'           => 'AI Assistant',
                'team'         => 'Team',
            ];

            // The assistant and team seats are paid modules; a
            // build without them has no tab to draw. On a paid
            // checkout with a Free license both stay, locked.
            if (!class_exists(AISettings::class)) {
                unset($tabs['ai']);
            }

            if (!class_exists(\TSSG\Works\Handlers\TeamRoleHandler::class)) {
                unset($tabs['team']);
            }
        }

        foreach ($this->appTabs() as $key => $tab) {
            $tabs[$key] = $tab['label'];
        }

        return $tabs;
    }

    /**
     * The active app's tabs the current user may open, key =>
     * [label, view, cap, feature], in the app's order.
     */
    private function appTabs(): array
    {
        if ($this->appTabs !== null) {
            return $this->appTabs;
        }

        $this->appTabs = [];
        $app = Apps::get(Apps::active());

        if ($app === null) {
            return $this->appTabs;
        }

        foreach ($app::settingsTabs() as $key => $tab) {
            $feature = (string) ($tab['feature'] ?? '');

            if (!Access::can($tab['cap']) || ($feature !== '' && !Access::carries($feature))) {
                continue;
            }

            $this->appTabs[$key] = $tab;
        }

        return $this->appTabs;
    }

    /**
     * The setup wizard of each installed app that has one, for the
     * System tab's Setup row: "Books setup" beside core's own, so
     * the row says which wizard each button opens. An app the person
     * does not hold, or whose wizard they may not open, has none.
     *
     * @return list<array{label: string, url: string}>
     */
    private function appSetups(): array
    {
        $setups = [];

        foreach (Apps::forUser() as $slug) {
            $app   = Apps::get($slug);
            $setup = Apps::setupOf($slug);

            if ($app === null || $setup === null || !Apps::opens($setup['slug'])) {
                continue;
            }

            $setups[] = ['label' => $app::LABEL . ' setup', 'url' => $setup['url']];
        }

        return $setups;
    }

    /**
     * Per-user CRM overrides for the logged-in user.
     *
     * Empty strings mean "no override" -- the typed UserSettings
     * facade falls back to the underlying WP profile at read time
     * (UserSettings::displayName() etc.). The User tab shows
     * instructional placeholders, not the WP fallback values, so
     * empty stays empty until the admin explicitly sets a value.
     * The name shows as plain text, so one saved encoded reads
     * "&" in the field and saves back plain.
     */
    private function getUserSettings(): array
    {
        return [
            UserSettingKeys::USER_DISPLAY_NAME => UserSettings::displayNameOverride(),
            UserSettingKeys::USER_EMAIL => UserSettings::get(UserSettingKeys::USER_EMAIL, ''),
            UserSettingKeys::USER_PHONE => UserSettings::get(UserSettingKeys::USER_PHONE, ''),
            UserSettingKeys::USER_PHOTO_URL => UserSettings::get(UserSettingKeys::USER_PHOTO_URL, ''),
            UserSettingKeys::USER_EMAIL_SIGNOFF => UserSettings::get(UserSettingKeys::USER_EMAIL_SIGNOFF, ''),
            UserSettingKeys::USER_SIGNATURE => UserSettings::get(UserSettingKeys::USER_SIGNATURE, ''),
        ];
    }

    /**
     * My Profile's Calendar Feed panel: whether the feed is on, the
     * detail opt-in, and a manager's scope picker, plus the link to
     * the one-time .ics download of the same events and the line that
     * names the window and event cap both share. The feed's own
     * URL is not here: only its hash is stored, so the link exists
     * only in the answer that minted it.
     */
    private function calendarFeedView(): array
    {
        return CalendarService::feedState(get_current_user_id()) + [
            // The window and cap the feed and the download share, so
            // a cut at the cap is never silent.
            'reach' => sprintf(
                'The feed and the download cover %1$d days back to %2$d ahead, up to %3$s events; past that, the oldest past events are left out first.',
                CalendarService::FEED_DAYS_BACK,
                CalendarService::FEED_DAYS_AHEAD,
                number_format_i18n(CalendarService::FEED_MAX_EVENTS)
            ),
            'exportUrl' => add_query_arg([
                'action'  => 'tssg_export_stream',
                'nonce'   => wp_create_nonce(ExportStreamHandler::NONCE),
                'dataset' => 'calendar',
                'format'  => 'ics',
                'scope'   => 'own',
            ], admin_url('admin-ajax.php')),
        ];
    }

    /**
     * Company tab values. The mailing address is not here: the
     * x-tssg.setting-address component reads its own keys.
     */
    private function getCompanySettings(): array
    {
        return [
            SettingKeys::COMPANY_NAME        => Settings::get(SettingKeys::COMPANY_NAME, ''),
            SettingKeys::COMPANY_LEGAL_NAME  => Settings::get(SettingKeys::COMPANY_LEGAL_NAME, ''),
            SettingKeys::COMPANY_LOGO_URL    => Settings::get(SettingKeys::COMPANY_LOGO_URL, ''),
            SettingKeys::COMPANY_PHONE       => Settings::get(SettingKeys::COMPANY_PHONE, ''),
            SettingKeys::COMPANY_EIN_TIN     => Settings::get(SettingKeys::COMPANY_EIN_TIN, ''),
            SettingKeys::DEFAULT_COUNTRY     => Settings::get(SettingKeys::DEFAULT_COUNTRY, 'US'),
        ];
    }

    private function getIntegrationSettings(): array
    {
        return [
            SettingKeys::STRIPE_PUBLISHABLE_KEY => Settings::get(SettingKeys::STRIPE_PUBLISHABLE_KEY, ''),
            SettingKeys::TWILIO_ACCOUNT_SID     => Settings::get(SettingKeys::TWILIO_ACCOUNT_SID, ''),
            SettingKeys::TWILIO_FROM_PHONE      => Settings::get(SettingKeys::TWILIO_FROM_PHONE, ''),
        ];
    }

    /**
     * From-phone hint for the Integrations tab, extended with the
     * SMS assistant note when inbound texting is enabled.
     */
    private function twilioFromPhoneHint(): string
    {
        $hint = 'Your Twilio number. All texts to clients send from this number.';

        if (class_exists(AISettings::class) && AISettings::smsInboundEnabled()) {
            $hint .= ' This is also the number you text to reach the AI assistant.';
        }

        return $hint;
    }

    /**
     * The sender's fields and the lines around them, which the top of
     * Settings > Mail draws under the default mailbox, in the one box
     * that covers automatic email (MAIL.md, decision 190). The tab
     * draws it and so does MailboxHandler::standing(), which answers
     * every action on a mailbox with the top drawn again, so both read
     * it here. automaticUrl is the Notifiers list, '' where the person
     * may not open it (decision 152). covers is the box's own line,
     * for a default mailbox and for none (mailCovers()).
     *
     * @return array{name: string, from: string, replyTo: string, businessLine: string,
     *         reply: array{replyTo: string, team: string, main: bool}, automaticUrl: string,
     *         covers: array{mailbox: string, none: string}}
     */
    public static function mailSender(): array
    {
        return [
            'name'         => (string) Settings::get(SettingKeys::EMAIL_FROM_NAME, ''),
            'from'         => (string) Settings::get(SettingKeys::EMAIL_FROM_ADDRESS, ''),
            'replyTo'      => (string) Settings::get(SettingKeys::EMAIL_REPLY_TO, ''),
            'covers'       => self::mailCovers(),
            'businessLine' => self::mailBusinessLine(),
            'reply'        => self::mailReply(),
            'automaticUrl' => Apps::opens('tssg-messaging-list') && Access::can(Access::capabilityForNavSlug('tssg-messaging-list'))
                ? admin_url('admin.php?page=tssg-messaging-list')
                : '',
        ];
    }

    /**
     * The line under the box's title, Automatic emails send from: what
     * leaves through the default mailbox, or how email leaves while
     * there is none. Where the site has the Mail page a second
     * sentence says the emails written there are another matter. The
     * free edition has no Mail page and one mailbox, so it says the
     * first sentence alone (MAIL.md, decision 219).
     *
     * @return array{mailbox: string, none: string}
     */
    private static function mailCovers(): array
    {
        $written = Correspondence::reads() ? ' Emails your team writes in Mail send from the mailbox they pick.' : '';

        return [
            'mailbox' => 'Invoices, proposals, reminders and notices go out from this mailbox.' . $written,
            'none'    => 'Invoices, proposals, reminders and notices go out through this website\'s own mailer until a mailbox is set up.' . $written,
        ];
    }

    /**
     * What the hourly limit's field says under it. A fifth of each
     * hour is kept from a send to a list (Mailboxes::keptFromLists()),
     * which is said only where the build sends to lists: the free
     * edition sends one email to one record (decision 219).
     */
    private static function mailLimitLine(): string
    {
        $line = 'Leave it empty and Works keeps under your host\'s own limit.';

        return Sends::toLists()
            ? $line . ' Single emails go first, and a send to a list leaves a fifth of each hour for every other email.'
            : $line;
    }

    /**
     * The line under the From or Backup From address that says which
     * address clients are given as the business's, wherever Works
     * gives one (EmailService::businessAddress()): the main mailbox's
     * once one is named, else this field's. It stands where the line
     * named the merge tag, which meant nothing to a person who had
     * not met one (MAIL.md, decision 122).
     */
    private static function mailBusinessLine(): string
    {
        $main    = method_exists(Mailboxes::class, 'main') ? Mailboxes::main() : null;
        $address = $main !== null ? (string) $main->address : '';

        return $address !== '' && is_email($address)
            ? 'Wherever Works gives clients your business\'s email address, it gives the main mailbox\'s, ' . $address . '.'
            : 'Wherever Works gives clients your business\'s email address, it gives this one.';
    }

    /** Mail tab values beside the sender's (mailSender()): what one mailbox sends in an hour. */
    private function getMailSettings(): array
    {
        return [
            // Empty while Works keeps under the host's own limit (MAIL.md, Pacing)
            SettingKeys::MAIL_HOURLY_LIMIT => Settings::int(SettingKeys::MAIL_HOURLY_LIMIT, 0) ?: '',
        ];
    }

    /**
     * What the Mail tab, and Mail setup's Mailbox step beside the same
     * field, say under Reply-To and under the sender's rows. Once a
     * Works Admin names the main mailbox, a reply to automatic email
     * goes there whoever sent it (EmailService::replyTo(), decisions
     * 46 and 95), so neither line says the setting or a person's own
     * address decides, as both did until 3.1.1. `main` says
     * whether one is named.
     *
     * @return array{replyTo: string, team: string, main: bool}
     */
    public static function mailReply(): array
    {
        $main = Mailboxes::main();

        if ($main === null) {
            return [
                'replyTo' => 'Where client replies go.',
                'team'    => 'Emails a team member sends carry their own name and reply address from My Profile.',
                'main'    => false,
            ];
        }

        return [
            'replyTo' => 'Replies go to the main mailbox, ' . $main->address . ', while one is named. This address takes them if none is.',
            'team'    => 'Emails a team member sends carry their own name from My Profile, and replies to them land in the main mailbox.',
            'main'    => true,
        ];
    }

    private function getSystemSettings(): array
    {
        return [
            SettingKeys::LOG_RETENTION_DAYS         => Settings::int(SettingKeys::LOG_RETENTION_DAYS, 90),
            SettingKeys::SOFT_DELETE_RETENTION_DAYS => Settings::int(SettingKeys::SOFT_DELETE_RETENTION_DAYS, 30),
            SettingKeys::DRAFT_RETENTION_HOURS      => Settings::int(SettingKeys::DRAFT_RETENTION_HOURS, 24),
            SettingKeys::DELETE_DATA_ON_UNINSTALL   => Settings::bool(SettingKeys::DELETE_DATA_ON_UNINSTALL, false),
            SettingKeys::PROXY_MODE                 => ClientIp::mode(),
            SettingKeys::PROXY_TRUSTED              => implode(
                "\n",
                ClientIp::trustedProxies()
            ),
        ];
    }

    private function getAiSettings(): array
    {
        if (!class_exists(AISettings::class)) {
            return [];
        }

        return [
            SettingKeys::AI_ENABLED                  => AISettings::enabled(),
            SettingKeys::AI_PREFERRED_MODEL          => AISettings::preferredModel(),
            SettingKeys::AI_BUSINESS_TYPE            => AISettings::businessType(),
            SettingKeys::AI_BUSINESS_SERVICES        => AISettings::businessServices(),
            SettingKeys::AI_SERVICE_AREA             => AISettings::serviceArea(),
            SettingKeys::AI_TONE                     => AISettings::tone(),
            SettingKeys::AI_EXTRA_CONTEXT            => AISettings::extraContext(),
            SettingKeys::AI_SMS_INBOUND_ENABLED      => AISettings::smsInboundEnabled(),
            SettingKeys::AI_DAILY_PROMPT_LIMIT_ADMIN => AISettings::dailyPromptLimitAdmin(),
            SettingKeys::AI_DAILY_PROMPT_LIMIT_USER  => AISettings::dailyPromptLimitUser(),
            SettingKeys::AI_RATE_LIMIT_PER_MINUTE    => AISettings::rateLimitPerMinute(),
            SettingKeys::AI_SMS_COMMITTED_ENABLED    => AISettings::smsCommittedEnabled(),
        ];
    }

    /**
     * Provider-mode view data for the AI tab, built per tier so
     * the components stay tier-blind: Sovereign offers all three
     * modes with managed first, Premium offers keys and
     * connectors with the managed upsell line under the toggle.
     */
    private function aiProviderView(): array
    {
        static $view = null;

        if ($view !== null) {
            return $view;
        }

        if (!class_exists(AISettings::class)) {
            return $view = [
                'mode'            => '',
                'modeOptions'     => [],
                'modeDescription' => '',
                'keysProvider'    => '',
                'managedPending'  => false,
                'managedLine'     => '',
            ];
        }

        $sovereign = Access::isSovereign();

        $modeOptions = $sovereign
            ? [
                AISettings::MODE_MANAGED    => 'Managed',
                AISettings::MODE_KEYS       => 'My API keys',
                AISettings::MODE_CONNECTORS => 'WordPress connectors',
            ]
            : [
                AISettings::MODE_KEYS       => 'My API keys',
                AISettings::MODE_CONNECTORS => 'WordPress connectors',
            ];

        // The effective mode. The toggle cannot move to managed
        // without an accepted disclosure, so this and the control
        // always agree.
        $mode = AISettings::providerMode();
        if (!array_key_exists($mode, $modeOptions)) {
            $mode = (string) array_key_first($modeOptions);
        }

        return $view = [
            'mode'            => $mode,
            'modeOptions'     => $modeOptions,
            'modeDescription' => $sovereign
                ? 'Managed is included with Sovereign. Switch to your own keys or connectors any time; failures never switch modes for you.'
                : Access::featureLine(Access::FEATURE_MANAGED_AI) . ' ' . AISettings::MANAGED_LOCKED_NOTE,
            'keysProvider'    => AISettings::keysProvider(),
            'managedPending'  => Acknowledgements::managedPending(),
            'managedLine'     => $sovereign
                ? (Acknowledgements::managedPending()
                    ? 'Included with Sovereign, and off until you review what it sends.'
                    : (string) (LicenseService::statusPayload()['metaLine'] ?? ''))
                : 'Managed AI needs an active Sovereign license.',
        ];
    }

    /**
     * This user's share of the install's assistant usage this
     * month, from the local log.
     *
     * The proxy meters the licence, not the person, so it cannot
     * say who spent what. Only the usage log can, and only in
     * tokens, which is why this is a share of the site's own total
     * rather than a share of the plan. It answers "am I the one
     * running this up", which is the question a team member has.
     *
     * @return array{percent: int, tokens: int, total: int, available: bool}
     */
    private function getOwnUsage(): array
    {
        static $usage = null;

        if ($usage !== null) {
            return $usage;
        }

        if (!class_exists(AISettings::class)) {
            return $usage = ['capped' => false, 'used' => 0, 'cap' => 0, 'percent' => 0];
        }

        $isAdmin = Access::can(Access::CAP_ADMIN);
        $cap     = $isAdmin
            ? AISettings::dailyPromptLimitAdmin()
            : AISettings::dailyPromptLimitUser();

        $used = (new AIUsageLogRepository())
            ->promptsSince(get_current_user_id(), wp_date('Y-m-d 00:00:00'));

        // Zero is unlimited, so there is no proportion to draw.
        // The count still shows, because knowing what you have
        // spent today is useful without a ceiling to spend it
        // against.
        return $usage = [
            'capped'  => $cap > 0,
            'used'    => $used,
            'cap'     => $cap,
            'percent' => $cap > 0 ? min(100, (int) round(($used / $cap) * 100)) : 0,
        ];
    }

    /** The line shown in place of a meter when nothing caps you. */
    private function ownUsageNote(): string
    {
        return 'No daily prompt limit is set for you. Your use draws on the '
            . 'license\'s allowance like everyone else\'s.';
    }

    /** The share line under the personal meter. */
    private function ownUsageDetail(): string
    {
        $usage = $this->getOwnUsage();

        return $usage['capped']
            ? 'Resets at midnight.'
            : '';
    }

    /** When the monthly allowance turns over, and where more of it is. */
    private function managedAllowanceHint(): string
    {
        if (!class_exists(ManagedUsage::class)) {
            return '';
        }

        $usage = ManagedUsage::read();
        $reset = strtotime($usage['monthly_resets'] ?: '');
        $hint  = $usage['available'] && $reset !== false
            ? 'Resets ' . wp_date('F j', $reset) . '.'
            : '';

        // The heavy-use plan, offered to a Sovereign license not
        // already on it.
        if (class_exists(LicenseService::class)
            && LicenseService::tier() === Access::TIER_SOVEREIGN
            && !LicenseService::isSovereignPlus()) {
            $hint = trim($hint . ' Need more? Sovereign Plus has four times the allowance.');
        }

        return $hint;
    }

    /**
     * The license panel's data. The key is carried as its last four
     * alone (LicenseService::statusPayload(), x-tssg.secret-input):
     * encryption at rest defends the database and nothing else if the
     * page then ships the key, where a password input hides pixels and
     * not the DOM. The Integrations and AI tabs' keys are read by
     * x-tssg.setting-input itself, the same way.
     */
    private function getLicenseData(): array
    {
        return LicenseService::statusPayload();
    }

    /**
     * How many team members still owe an answer, from the same
     * audit the bulk send reports against, so the panel and its
     * result cannot disagree.
     *
     * @param array{opted_in: int, no_phone: int, pending: int} $audit
     */
    private function staffOptinSummary(array $audit): string
    {
        $unreachable = $audit['no_phone'] > 0
            ? ' ' . $audit['no_phone']
                . ($audit['no_phone'] === 1 ? ' has no phone number' : ' have no phone numbers')
                . ' on file and are never texted.'
            : '';

        if ($audit['pending'] === 0) {
            return 'Everyone on your team with a phone number has answered.'
                . $unreachable;
        }

        $lead = $audit['pending'] === 1
            ? 'One team member has a phone number but has not agreed to work '
                . 'texts yet. They will not be texted until they do.'
            : $audit['pending'] . ' team members have phone numbers but have not agreed '
                . 'to work texts yet. They will not be texted until they do.';

        return $lead . $unreachable;
    }

    /**
     * The last update failure as the System tab words it, or []
     * while none stands. The record comes from UpgradeRunner, which
     * clears it once a pass completes, so the section disappears
     * on its own.
     *
     * The owner reads what was under way in plain words (stage); the
     * step id and the raw error, which mean something only to
     * support, go in the muted details line. SystemReport::errorLine()
     * keeps the raw form.
     *
     * @return array{from: string, to: string, stage: string, details: string, when: string}|array{}
     */
    private function upgradeErrorView(): array
    {
        $error = UpgradeRunner::lastError();

        if ($error === []) {
            return [];
        }

        $step = (string) $error['step'];

        $stage = match (true) {
            $step === UpgradeRunner::STEP_DATABASE           => 'updating the database',
            $step === UpgradeRunner::STEP_ACTIVATION         => 'updating the database on activation',
            str_starts_with($step, UpgradeRunner::STEP_OWED) => 'finishing the work owed from before the update',
            default                                          => 'bringing existing records up to date',
        };

        return [
            'from'    => $error['from'] !== '' ? $error['from'] : 'a fresh install',
            'to'      => $error['to'],
            'stage'   => $stage,
            'details' => $step . ': ' . $error['message'],
            'when'    => FormatUtils::date($error['at'], 'M j, Y g:i A'),
        ];
    }

    /**
     * Whether there is a Twilio connection to detach.
     *
     * Deliberately not MmsService::isConfigured(), which also
     * requires the MMS toggle to be on. Someone who has switched
     * texting off still has credentials on file and still needs
     * to be able to remove them.
     */
    private function twilioConnected(): bool
    {
        return Settings::string(SettingKeys::TWILIO_ACCOUNT_SID, '') !== ''
            || Settings::string(SettingKeys::TWILIO_AUTH_TOKEN, '') !== ''
            || Settings::string(SettingKeys::TWILIO_FROM_PHONE, '') !== '';
    }

    private function smsAttestationPanel(): array
    {
        if (!class_exists(SmsAttestation::class) || !SmsAttestation::offered()) {
            return ['offered' => false, 'visible' => false];
        }

        $accepted = SmsAttestation::accepted();

        return [
            'offered'  => true,

            // The row is permanent, not a prompt that clears
            // itself. The dialog is a forcing function; this is
            // the storage behind it, and the setting has to be
            // switchable both ways from one place. Someone who
            // declined and later changed their practice, or
            // accepted and later stopped saying the words, must
            // be able to say so without deleting and re-entering
            // credentials to make a dialog reappear.
            'visible'  => true,
            'accepted' => $accepted,
            'answered' => SmsAttestation::answered(),
            'text'     => SmsConsentCopy::attestation(),

            // When the standing answer was given, so the on state
            // reads as a record of something rather than a switch
            // with no history.
            'acceptedOn' => $accepted
                ? FormatUtils::date(SmsAttestation::acceptedAt())
                : '',

            // The bulk grant is only meaningful to an install
            // that already has unconsented records, so it rides
            // with the confirmation rather than living on the tab
            // forever.
            'pendingCount' => $accepted ? $this->unconsentedWithPhoneCount() : 0,
        ];
    }

    /**
     * How many saved records hold a number but no consent.
     *
     * Shown on the Apply action so a bulk grant says how many
     * records it is about to touch before it touches them.
     */
    private function unconsentedWithPhoneCount(): int
    {
        return (new ResidentialClientRepository())->countUnconsentedWithPhone()
            + (new ContactRepository())->countUnconsentedWithPhone();
    }

    /**
     * The customer's own toll-free verification submission,
     * assembled from their real settings.
     *
     * Twilio rejects verbal-consent submissions that do not show
     * how consent is collected and how it is recorded. The consent
     * ledger is a direct answer to the second, so the paragraph is
     * written out rather than left for the customer to invent.
     *
     * @return array<string, string>
     */
    private function tollFreeVerificationKit(): array
    {
        if (!class_exists(SmsAttestation::class)) {
            return ['visible' => false];
        }

        return [
            'visible'       => $this->tfvKitApplies(),
            'optinType'     => $this->tfvOptinType(),
            'verbalScript'  => SmsConsentCopy::verbalScript(),
            'workflow'      => SmsConsentCopy::optinWorkflow(),
            'recordKeeping' => SmsConsentCopy::recordKeeping(),
            'consentUrl'    => SmsConsentController::pageUrl(),

            // Both disclosures, read through the resolver so a
            // customised one copies as customised. These are the
            // texts Twilio most often asks to see verbatim, and
            // leaving them out sent the customer hunting through
            // the Communication tab for them.
            'serviceText'   => SmsConsentCopy::disclosure(SmsConsentTier::EXPRESS),
            'marketingText' => SmsConsentCopy::disclosure(SmsConsentTier::WRITTEN),
        ];
    }

    /**
     * Whether the submission kit still has a job.
     *
     * Present until Twilio approves the number, and back again on
     * rejection, on a status we cannot read, or after a detach.
     * Verification is per-number, so a new number needs the whole
     * submission again.
     *
     * Deliberately not gated on a number being present. The
     * disclosures and the verbal script are what somebody writes
     * and rehearses before they buy a number; requiring the
     * number in order to read them has it backwards, and it is
     * why the kit vanished the moment anyone detached to test.
     *
     * Read from the cached status rather than the Twilio API,
     * because this runs during page render.
     */
    private function tfvKitApplies(): bool
    {
        return Settings::string(SettingKeys::TWILIO_TFV_STATUS, '') !== 'TWILIO_APPROVED';
    }

    /**
     * Which opt-in types the submission should name.
     *
     * An attested install collects verbally at intake. Every
     * install also offers the emailed link and the box on client
     * pages, which is a web form. Naming both when both are true
     * is what keeps the submission accurate, and an inaccurate
     * one is the usual reason these are rejected.
     */
    private function tfvOptinType(): string
    {
        return SmsAttestation::accepted()
            ? 'VERBAL, WEB_FORM'
            : 'WEB_FORM';
    }

}
