<?php
// src/Controllers/Admin/InstallWizardController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin;

defined('ABSPATH') || exit;

use TSSG\Works\AI\AISettings;
use TSSG\Works\AI\Mcp\McpSettingsView;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Edition;
use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Bootstrap\WizardSteps;
use TSSG\Works\Components\SetupChecklist;
use TSSG\Works\Controllers\Admin\Abstract\AbstractController;
use TSSG\Works\Data\Countries;
use TSSG\Works\Data\Currencies;
use TSSG\Works\Handlers\FileUploadHandler;
use TSSG\Works\Service\Acknowledgements;
use TSSG\Works\Repository\SettingsRepository;
use TSSG\Works\Service\LicenseService;
use TSSG\Works\Service\SetupEnvironment;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\ClientIp;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Settings\UserSettingKeys;
use TSSG\Works\Tasks\Scheduler;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Controllers\Public\SmsConsentController;
use TSSG\Works\Data\SmsConsentCopy;
use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Service\SmsAttestation;

/**
 * Install wizard page.
 *
 * A veneer over Settings: every field on every step is a
 * normal setting bound to the existing autosave paths, so
 * this controller only preps prefill data and composition.
 * Step advance, skip, and finish ride InstallWizardHandler;
 * WIZARD_PROGRESS carries resume state.
 *
 * Hidden page under the sentinel parent, admin tier, reached
 * by the one-shot activation redirect and the Run setup
 * wizard link on Settings > System. Renders in the focused
 * wizard layout, not the CRM shell.
 */
class InstallWizardController
{
    public const SLUG = 'tssg-setup';

    public function register(): void
    {
        add_submenu_page(
            AbstractController::HIDDEN_PARENT,
            sprintf(
                /* translators: %s: product name */
                __('Set up %s', 'the-solo-software-group-works'),
                Edition::name()
            ),
            'Setup',
            Access::CAP_ADMIN,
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
        if (!current_user_can(Access::CAP_ADMIN)) {
            wp_die('You do not have permission to access this page.', 'Access denied', ['response' => 403]);
        }

        $users        = $this->wizardUsers();
        $teamLicensed = Access::available(Access::FEATURE_TEAM);
        $steps        = $this->steps($teamLicensed && count($users) > 1);
        $progress     = Settings::json(SettingKeys::WIZARD_PROGRESS);
        $isRerun      = Settings::bool(SettingKeys::SETUP_COMPLETED, false);

        $audience = ($progress['audience'] ?? 'self') === 'other' ? 'other' : 'self';

        $companyName    = Settings::string(SettingKeys::COMPANY_NAME, '');
        $siteTitle      = Settings::siteTitle();
        $companyPrefill = $companyName === '' && $siteTitle !== '';

        $fromAddress        = Settings::string(SettingKeys::EMAIL_FROM_ADDRESS, '');
        $adminEmail         = (string) get_option('admin_email');
        $fromAddressPrefill = $fromAddress === '' && $adminEmail !== '';

        $companySettings = $this->companySettings($isRerun);

        $stripeSettings = [
            SettingKeys::STRIPE_PUBLISHABLE_KEY => Settings::string(SettingKeys::STRIPE_PUBLISHABLE_KEY, ''),
            SettingKeys::STRIPE_SECRET_KEY      => $this->maskedSecret(SettingKeys::STRIPE_SECRET_KEY),
            SettingKeys::STRIPE_WEBHOOK_SECRET  => $this->maskedSecret(SettingKeys::STRIPE_WEBHOOK_SECRET),
        ];

        $twilioSettings = [
            SettingKeys::TWILIO_ACCOUNT_SID => Settings::string(SettingKeys::TWILIO_ACCOUNT_SID, ''),
            SettingKeys::TWILIO_AUTH_TOKEN  => $this->maskedSecret(SettingKeys::TWILIO_AUTH_TOKEN),
            SettingKeys::TWILIO_FROM_PHONE  => Settings::string(SettingKeys::TWILIO_FROM_PHONE, ''),
        ];

        // Which paid modules this build carries; the free build
        // strips their classes and the wizard composes without them.
        $hasAi      = class_exists(AISettings::class);
        $hasLicense = class_exists(LicenseService::class);

        $aiKeys = $hasAi ? [
            'anthropic' => SettingsRepository::mask(AISettings::keyFor(AISettings::PROVIDER_ANTHROPIC)),
            'openai'    => SettingsRepository::mask(AISettings::keyFor(AISettings::PROVIDER_OPENAI)),
            'gemini'    => SettingsRepository::mask(AISettings::keyFor(AISettings::PROVIDER_GEMINI)),
            'groq'      => SettingsRepository::mask(AISettings::keyFor(AISettings::PROVIDER_GROQ)),
            'xai'       => SettingsRepository::mask(AISettings::keyFor(AISettings::PROVIDER_XAI)),
        ] : [];

        $wp = wp_get_current_user();

        $data = [
            'brandUrl'     => AssetConfig::brandMark(),
            'productName'  => Edition::name(),
            'steps'        => $steps,
            'resumeStep'   => $this->resumeStep($steps, $progress, $isRerun),
            // Set by license.js on the reload after activating a
            // Sovereign key here. The dialog cannot open in place
            // because the page was rendered before the licence
            // existed, so the reload carries the intent across.
            'managedConsentAuto' => $hasAi
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
                && isset($_GET['tssg_managed_consent'])
                && Acknowledgements::managedOfferable(),
            'audience'     => $audience,
            'envChecks'    => SetupEnvironment::checks(),
            'envAllPass'   => SetupEnvironment::allPass(),

            // Step 1: essentials
            'companyName'    => $companyPrefill ? $siteTitle : $companyName,
            'companyPrefill' => $companyPrefill,

            // Step 2: license (settings-license partial contract)
            'license' => $hasLicense
                ? array_merge(
                    LicenseService::statusPayload(),
                    ['key' => SettingsRepository::mask(LicenseService::storedKey())]
                )
                : ['isActive' => false, 'hasKey' => false, 'key' => ''],

            // Step 3: business
            'companySettings' => $companySettings,

            // Step 4: apps
            'apps' => $this->appCards(),

            'countries'       => Countries::all(),
            'currencies'      => Currencies::all(),
            'numberFormatOptions'     => FormatUtils::numberFormatOptions(),
            'currencyPositionOptions' => FormatUtils::currencyPositionOptions(),
            'uploadHint'      => 'PNG or JPG up to '
                . size_format(FileUploadHandler::maxBytes()),

            // Step 4: profile / owner
            'userSettings'    => $this->userSettings(),
            'profilePrefills' => $this->profilePrefills($wp),
            'users'           => $users,
            'ownerUserId'     => Settings::int(SettingKeys::OWNER_USER_ID, 0),
            'teamLicensed'    => $teamLicensed,
            // Settings > Team exists whenever the build ships it, a
            // lapsed paid checkout included (its Make owner still
            // works); SettingsController::tabs() and the checklist's
            // owner link ask the same.
            'hasTeamTab'      => class_exists(\TSSG\Works\Handlers\TeamRoleHandler::class),
            'wpUsersUrl'      => admin_url('users.php'),

            // Step 5: connections
            'emailSettings' => [
                SettingKeys::EMAIL_FROM_NAME    => Settings::string(SettingKeys::EMAIL_FROM_NAME, ''),
                SettingKeys::EMAIL_FROM_ADDRESS => $fromAddressPrefill ? $adminEmail : $fromAddress,
                SettingKeys::EMAIL_REPLY_TO     => Settings::string(SettingKeys::EMAIL_REPLY_TO, ''),
            ],
            'fromAddressPrefill' => $fromAddressPrefill,
            'stripeSettings'     => $stripeSettings,
            'stripeWebhookUrl'   => home_url('/?tssg_stripe_webhook=1'),

            // The webhook is the one Twilio field that has to be
            // set outside this plugin and cannot wait: without it
            // a STOP never reaches us and the number is at risk
            // from the first message sent. Toll-free verification
            // deliberately stays on the Integrations tab, since it
            // is a days-long external submission and starting it
            // half-configured wastes the attempt.
            'twilioWebhookUrl'   => home_url('/?tssg_twilio_webhook=1'),
            'twilioConnected'    => $this->twilioConnected(),
            'tfvKit'             => $this->tollFreeVerificationKit(),
            'twilioCompose'      => Access::available(Access::FEATURE_SMS),
            'twilioSettings'     => $twilioSettings,
            'aiCompose'          => Access::available(Access::FEATURE_AI),
            'aiSovereign'        => Access::isSovereign(),
            'aiManagedPending'   => Acknowledgements::managedPending(),
            'aiKeysProvider'     => $hasAi ? AISettings::keysProvider() : '',
            'aiProviderOptions'  => $hasAi ? AISettings::PROVIDER_OPTIONS : [],
            'aiKeys'             => $aiKeys,
            'aiAppsCompose'      => Access::carries(Access::FEATURE_AI_CONNECTOR) && class_exists(McpSettingsView::class),
            'aiConnector'        => class_exists(McpSettingsView::class) ? McpSettingsView::admin() : [],
            'aiAppsUrl'          => Settings::sectionUrl('ai', 'tssg-ai-connector-section'),

            'proxyModeOptions' => ClientIp::MODES,
            'proxyStatus'      => ClientIp::status(),
            'proxySettings'    => [
                SettingKeys::PROXY_MODE    => ClientIp::mode(),
                SettingKeys::PROXY_TRUSTED => implode(
                    "\n",
                    ClientIp::trustedProxies()
                ),
            ],
            'proxyDetected'    => ClientIp::wasDetected(),

            // The installed apps' automatic sends, each with the state
            // of its switch where it has one (automaticSends()).
            'automaticSends'   => array_map(
                static fn (array $send): array => $send + [
                    'checked' => $send['setting'] !== '' && Settings::bool($send['setting'], true),
                ],
                Apps::merged('automaticSends')
            ),
            'notifiersUrl'     => admin_url('admin.php?page=tssg-messaging-list'),

            // Step 6: background tasks (shared partial contract)
            'cron' => $this->cronStatus(),

            // Step 8: done
            'checkRows' => SetupChecklist::rows(),

            // Deep links
            'dashboardUrl'      => admin_url('admin.php?page=tssg-works'),
            'clientsUrl'        => admin_url('admin.php?page=tssg-clients-list'),
            'notifiersUrl'      => admin_url('admin.php?page=tssg-messaging-list'),
            'twilioSettingsUrl' => Settings::sectionUrl('integrations', 'tssg-twilio-section'),
            'aiSettingsUrl'     => Settings::sectionUrl('ai'),
        ];

        tssg_works_display_view('admin.modules.wizard.wizard', $data);
    }

    /**
     * Composed step map for this render: WizardSteps::keys(), which
     * already leaves out the license step where no license code
     * shipped, minus team where nobody is there to invite.
     */
    private function steps(bool $withTeam): array
    {
        $steps = [];

        foreach (WizardSteps::keys() as $key) {
            if ($key === 'team' && !$withTeam) {
                continue;
            }

            $steps[$key] = self::stepLabel($key);
        }

        return $steps;
    }

    /**
     * One card per installed app for the Apps step: its label,
     * pitch and icon, and where its own setup starts when it has
     * one (setupWizard() names the controller, setupCompletedKey()
     * the setting that says it ran).
     *
     * @return list<array{slug: string, label: string, pitch: string, icon: string, setupUrl: string, setupDone: bool}>
     */
    private function appCards(): array
    {
        $cards = [];

        foreach (Apps::all() as $slug => $app) {
            $wizard = $app::setupWizard();
            $key    = $app::setupCompletedKey();

            $cards[] = [
                'slug'      => $slug,
                'label'     => $app::LABEL,
                'pitch'     => $app::PITCH,
                'icon'      => $app::ICON,
                'setupUrl'  => $wizard !== null && defined($wizard . '::SLUG')
                    ? admin_url('admin.php?page=' . $wizard::SLUG)
                    : '',
                'setupDone' => $key !== '' && Settings::bool($key, false),
            ];
        }

        return $cards;
    }

    /**
     * Step labels, written out as literals. Passing a variable to
     * __() translates nothing: the string extractor never sees it,
     * so none of these would reach the POT.
     */
    private static function stepLabel(string $key): string
    {
        return match ($key) {
            'welcome'     => __('Welcome', 'the-solo-software-group-works'),
            'license'     => __('License', 'the-solo-software-group-works'),
            'business'    => __('Business', 'the-solo-software-group-works'),
            'apps'        => __('Apps', 'the-solo-software-group-works'),
            'profile'     => __('Profile', 'the-solo-software-group-works'),
            'connections' => __('Connections', 'the-solo-software-group-works'),
            'cron'        => __('Background tasks', 'the-solo-software-group-works'),
            'team'        => __('Team', 'the-solo-software-group-works'),
            'done'        => __('Done', 'the-solo-software-group-works'),
            default       => $key,
        };
    }

    /**
     * Step key the wizard opens on. A completed install always
     * re-runs from the top; an incomplete one resumes after the
     * last completed step recorded in WIZARD_PROGRESS.
     */
    private function resumeStep(array $steps, array $progress, bool $isRerun): string
    {
        $keys = array_keys($steps);

        // An explicit step wins over everything. wizard.js keeps
        // the open step in the query string, so a refresh and the
        // reload after a licence activation both return to it. A
        // re-run resolves to the first step, which meant any
        // reload during a re-run restarted setup.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
        $requested = sanitize_key($_GET['step'] ?? '');

        if ($requested !== '' && in_array($requested, $keys, true)) {
            return $requested;
        }

        if ($isRerun) {
            return $keys[0];
        }

        $completed = (string) ($progress['step'] ?? '');
        $index     = array_search($completed, $keys, true);

        if ($index === false) {
            return $keys[0];
        }

        return $keys[min($index + 1, count($keys) - 1)];
    }

    /**
     * Business-step values. Default country renders the locale
     * region over the untouched US seed on a first run, marked
     * as a prefill so Next commits it; a completed install or a
     * changed value always renders as stored.
     */
    private function companySettings(bool $isRerun): array
    {
        $savedCountry  = Settings::string(SettingKeys::DEFAULT_COUNTRY, 'US');
        $localeCountry = SetupEnvironment::localeCountry();

        $countryPrefill = !$isRerun
            && $savedCountry === 'US'
            && $localeCountry !== ''
            && $localeCountry !== 'US';

        return [
            SettingKeys::COMPANY_PHONE      => Settings::string(SettingKeys::COMPANY_PHONE, ''),
            SettingKeys::COMPANY_LOGO_URL   => Settings::string(SettingKeys::COMPANY_LOGO_URL, ''),
            SettingKeys::COMPANY_LEGAL_NAME => Settings::string(SettingKeys::COMPANY_LEGAL_NAME, ''),
            SettingKeys::COMPANY_EIN_TIN    => Settings::string(SettingKeys::COMPANY_EIN_TIN, ''),
            SettingKeys::DEFAULT_COUNTRY    => $countryPrefill ? $localeCountry : $savedCountry,
            'country_prefill'               => $countryPrefill,
            SettingKeys::DEFAULT_CURRENCY   => Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD'),
            SettingKeys::NUMBER_FORMAT      => Settings::string(SettingKeys::NUMBER_FORMAT, 'comma_dot'),
            SettingKeys::CURRENCY_POSITION  => Settings::string(SettingKeys::CURRENCY_POSITION, 'before'),
            SettingKeys::TAX_ENABLED        => Settings::bool(SettingKeys::TAX_ENABLED, true),
            SettingKeys::TAX_RATE           => Settings::float(SettingKeys::TAX_RATE, 0),
        ];
    }

    /**
     * Profile-step values with WordPress prefills where no CRM
     * override exists. Stored overrides always win.
     *
     * The name prefills as plain text (UserSettings::displayName()).
     * WordPress stores display_name encoded, and a prefill of the
     * raw value showed "&amp;" in the field and saved that as the
     * override.
     */
    private function userSettings(): array
    {
        $wp = wp_get_current_user();

        $values = [
            UserSettingKeys::USER_DISPLAY_NAME  => UserSettings::displayNameOverride(),
            UserSettingKeys::USER_EMAIL         => (string) UserSettings::get(UserSettingKeys::USER_EMAIL, ''),
            UserSettingKeys::USER_PHONE         => (string) UserSettings::get(UserSettingKeys::USER_PHONE, ''),
            UserSettingKeys::USER_PHOTO_URL     => (string) UserSettings::get(UserSettingKeys::USER_PHOTO_URL, ''),
            UserSettingKeys::USER_EMAIL_SIGNOFF => (string) UserSettings::get(UserSettingKeys::USER_EMAIL_SIGNOFF, ''),
        ];

        if ($values[UserSettingKeys::USER_DISPLAY_NAME] === '') {
            $values[UserSettingKeys::USER_DISPLAY_NAME] = UserSettings::displayName();
        }
        if ($values[UserSettingKeys::USER_EMAIL] === '') {
            $values[UserSettingKeys::USER_EMAIL] = (string) $wp->user_email;
        }

        return $values;
    }

    /** Which profile fields rendered a WordPress prefill. */
    private function profilePrefills(\WP_User $wp): array
    {
        return [
            UserSettingKeys::USER_DISPLAY_NAME =>
                (string) UserSettings::get(UserSettingKeys::USER_DISPLAY_NAME, '') === ''
                && (string) $wp->display_name !== '',
            UserSettingKeys::USER_EMAIL =>
                (string) UserSettings::get(UserSettingKeys::USER_EMAIL, '') === ''
                && (string) $wp->user_email !== '',
        ];
    }

    /**
     * WordPress users for the owner select and the team step.
     * Same row shape and same email resolution as the Settings
     * Team tab, so RoleAssignment composes identically and both
     * surfaces name the same address.
     */
    private function wizardUsers(): array
    {
        $tssgRoles = array_keys(Access::ROLE_LABELS);
        $roleNames = wp_roles()->role_names;
        $ownerId   = Settings::int(SettingKeys::OWNER_USER_ID, 0);

        $rows = [];
        foreach (get_users() as $user) {
            $crmRole = '';
            foreach ($user->roles as $role) {
                if (in_array($role, $tssgRoles, true)) {
                    $crmRole = $role;
                    break;
                }
            }

            $wpLabels = [];
            foreach (array_diff($user->roles, $tssgRoles) as $role) {
                $wpLabels[] = translate_user_role($roleNames[$role] ?? ucfirst($role));
            }

            $rows[] = [
                'id'        => (int) $user->ID,
                'name'      => UserSettings::displayName((int) $user->ID),
                // Matches the Settings Team tab: CRM profile
                // address first, WordPress account otherwise.
                'email'     => UserSettings::email((int) $user->ID),
                'wpRole'    => $wpLabels ? implode(', ', $wpLabels) : 'None',
                'crmRole'   => $crmRole,
                'isWpAdmin' => user_can($user, 'manage_options'),
                'isOwner'   => $ownerId === (int) $user->ID,
            ];
        }

        usort($rows, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return $rows;
    }

    private function cronStatus(): array
    {
        $lastTick = Scheduler::lastTick();

        return [
            'last_run_human' => $lastTick > 0
                ? human_time_diff($lastTick, time()) . ' ago'
                : 'Never',
            'url'            => Scheduler::cronUrl(),
        ];
    }
    /**
     * Whether Twilio credentials are on file.
     *
     * Drives whether the connect guide still has a job. Reads the
     * settings rather than MmsService::isConfigured(), which also
     * requires the MMS toggle: credentials can be present with
     * texting deliberately switched off.
     */
    private function twilioConnected(): bool
    {
        return Settings::string(SettingKeys::TWILIO_ACCOUNT_SID, '') !== ''
            || Settings::string(SettingKeys::TWILIO_AUTH_TOKEN, '') !== ''
            || Settings::string(SettingKeys::TWILIO_FROM_PHONE, '') !== '';
    }

    /**
     * A stored secret as the browser may see it, the same stand-in
     * the Settings tabs send: the last four characters behind a fixed
     * leader, so the field says which key is in it without the page
     * carrying it. An unedited mask saves as no change
     * (SettingsRepository::set).
     */
    private function maskedSecret(string $key): string
    {
        return SettingsRepository::mask(Settings::string($key, ''));
    }

    /**
     * The toll-free verification submission, assembled from this
     * install's own settings.
     *
     * Carried in the wizard as well as in Settings, because a
     * customer who finishes setup here and never returns to the
     * Integrations tab would otherwise never see the one thing
     * that gets their number approved.
     *
     * Same partial, same fields, same rule about when it applies:
     * present until Twilio approves the number.
     *
     * @return array<string, mixed>
     */
    private function tollFreeVerificationKit(): array
    {
        if (!class_exists(SmsAttestation::class)) {
            return ['visible' => false];
        }

        return [
            'visible'       => Settings::string(SettingKeys::TWILIO_TFV_STATUS, '')
                               !== 'TWILIO_APPROVED',
            'optinType'     => SmsAttestation::accepted()
                               ? 'VERBAL, WEB_FORM'
                               : 'WEB_FORM',
            'verbalScript'  => SmsConsentCopy::verbalScript(),
            'workflow'      => SmsConsentCopy::optinWorkflow(),
            'recordKeeping' => SmsConsentCopy::recordKeeping(),
            'consentUrl'    => class_exists(SmsConsentController::class)
                               ? SmsConsentController::pageUrl()
                               : '',
            'serviceText'   => SmsConsentCopy::disclosure(SmsConsentTier::EXPRESS),
            'marketingText' => SmsConsentCopy::disclosure(SmsConsentTier::WRITTEN),
        ];
    }

}
