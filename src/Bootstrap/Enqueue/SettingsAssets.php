<?php
// src/Bootstrap/Enqueue/SettingsAssets.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap\Enqueue;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\MailboxesListController;
use TSSG\Works\Controllers\Admin\SettingsController;
use TSSG\Works\Handlers\AiConnectionTestHandler;
use TSSG\Works\Handlers\AiConnectorHandler;
use TSSG\Works\Handlers\AiUsageRefreshHandler;
use TSSG\Works\Handlers\LicenseHandler;
use TSSG\Works\Handlers\MailCheckupFixHandler;
use TSSG\Works\Handlers\MailExportHandler;
use TSSG\Works\Handlers\MailHostHandler;
use TSSG\Works\Mail\Alerts;
use TSSG\Works\Mail\MailSetup;
use TSSG\Works\Crm\Handlers\ServiceRenewalHandler;
use TSSG\Works\Handlers\StaffOptinHandler;
use TSSG\Works\Crm\Handlers\SurveyChannelsHandler;
use TSSG\Works\Handlers\TeamRoleHandler;
use TSSG\Works\Crm\Handlers\TestimonialsCascadeDisableHandler;
use TSSG\Works\Handlers\TwilioVerifyHandler;
use TSSG\Works\Crm\Repository\SurveyRepository;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\ImageProcessor;
use TSSG\Works\Utils\Log;

/**
 * Settings page assets.
 *
 * Loads the core edit stack, settings-specific
 * validation, address fields (display only),
 * and settings autosave.
 */
final class SettingsAssets
{
    /** True once load() has run: an app's wizard asks for the stack a setup page already took. */
    private static bool $loaded = false;

    /** True once the wizard's own assets are enqueued. */
    private static bool $wizardLoaded = false;

    public static function load(): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        // Core stack: validation, input-format, save-core
        SharedAssets::coreEditStack();

        // Settings page styles (reveal toggle, Twilio status
        // pill, Twilio inbound webhook copy panel).
        AssetConfig::style('tssg-settings', 'settings.css', ['tssg-components']);

        // Connection walkthroughs on the Integrations tab. The wizard
        // stack depends on tssg-settings, so registering here covers
        // the wizard's copy of the same guides.
        AssetConfig::style(
            'tssg-setup-guide', 'setup-guide.css',
            ['tssg-components']
        );

        // Image cropper for branding fields (company logo, profile
        // photo). Vendored Cropper.js 2 (assets/js/vendor/; the elements
        // carry their own styles, so there is no stylesheet to enqueue)
        // plus the crop modal controller; the modal markup is included
        // once by settings.blade.php. Crop sizes are localized so the
        // client and ImageProcessor agree.
        AssetConfig::script('tssg-cropperjs', 'cropper.min.js', [], 'vendor');
        AssetConfig::style(
            'tssg-image-crop', 'image-crop.css',
            ['tssg-components'], 'shared'
        );
        AssetConfig::script(
            'tssg-image-crop', 'image-crop.js',
            ['jquery', 'tssg-cropperjs', 'tssg-file-upload']
        );
        AssetConfig::localize('tssg-image-crop', 'TSSGCrop', [
            'avatarEdge'  => ImageProcessor::AVATAR_EDGE,
            'logoMaxEdge' => ImageProcessor::BRANDING_MAX_EDGE,
            'quality'     => ImageProcessor::QUALITY,
        ]);
        
        // Settings-specific validation rules.
        // Now also defines validators for the user_* keys.
        AssetConfig::script(
            'tssg-settings-validation',
            'settings-validation.js',
            ['tssg-validation']
        );

        // Address fields (cascade + searchable, no save)
        SharedAssets::addressAssets(saveModule: false);

        // Settings autosave
        AssetConfig::script(
            'tssg-settings-save', 'settings-save.js',
            [
                'tssg-save-core',
                'tssg-settings-validation',
                'tssg-address-validation',
            ]
        );

        // Allowance panel refresh when the provider mode changes
        // to managed without a page reload.
        if (class_exists(AiUsageRefreshHandler::class)) {
            AssetConfig::script(
                'tssg-ai-usage-refresh', 'ai-usage-refresh.js',
                ['tssg-ajax-core']
            );
        }

        // Show/Hide reveal toggle for a secret's field, which the
        // SettingInput component draws through x-tssg.secret-input
        // when type=password, with the field's own Replace and Cancel.
        AssetConfig::script(
            'tssg-setting-reveal', 'setting-reveal.js',
            ['jquery']
        );
        SharedAssets::secretInput();

        // Type-specific terms disclosures on Settings > Documents:
        // "+ Add" expand + trash-to-clear.
        AssetConfig::script(
            'tssg-settings-terms', 'settings-terms.js',
            ['jquery']
        );

        // Renewal mode reveal on Settings > Billing: the mode
        // toggle follows the renewal term.
        if (class_exists(ServiceRenewalHandler::class)) {
            AssetConfig::script(
                'tssg-settings-renewal', 'settings-renewal.js',
                ['jquery'], root: 'crm'
            );
        }

        // Live Twilio status pill on Settings > Integrations.
        // Listens for tssg:field-saved fired by save-core after a
        // Twilio cred field saves, then re-runs verification.
        if (class_exists(TwilioVerifyHandler::class)) {
            AssetConfig::script(
                'tssg-twilio-status', 'twilio-status.js',
                ['jquery', 'tssg-settings-save', 'tssg-secret-input']
            );
        }

        // Segmented toggle pill for the AI provider mode selector
        // (SettingSegmentedToggle renders the same group markup the
        // shared script drives), and the searchable combobox the
        // keys-mode provider select uses.
        SharedAssets::segmentedToggle();
        SharedAssets::searchableSelect();

        // Live AI connection pills on Settings > AI, one per
        // provider mode block. Re-verifies after mode, provider,
        // or key saves via tssg:field-saved.
        if (class_exists(AiConnectionTestHandler::class)) {
            AssetConfig::script(
                'tssg-ai-connection-test', 'ai-connection-test.js',
                ['jquery', 'tssg-settings-save']
            );
        }

        // User tab autosave (per-user WP user_meta).
        // Selector: [data-user-setting-key]
        AssetConfig::script(
            'tssg-user-settings-save', 'user-settings-save.js',
            [
                'tssg-save-core',
                'tssg-settings-validation',
            ]
        );

        // Generic clipboard helper used by Settings panels.
        // Currently consumed by the Twilio inbound webhook URL panel
        // on Settings > Integrations and the calendar feed link on
        // My Profile.
        AssetConfig::script(
            'tssg-copy-button', 'copy-button.js',
            ['jquery', 'tssg-dom-core']
        );

        // Calendar feed panel on My Profile: turn the personal feed
        // on or off, a new link, the detail switch and a manager's
        // feed scope, all through tssg_calendar's feed_token route.
        // Uses TSSGAjax and the global nonce map, so no localization.
        AssetConfig::script(
            'tssg-calendar-feed', 'calendar-feed.js',
            ['jquery', 'tssg-ajax-core', 'tssg-save-core', 'tssg-copy-button']
        );

        // AI App Connections on the AI Assistant tab and Connected
        // Apps on My Profile: the switch and its disclosure, the site
        // check, disconnecting, and sign-in keys. Uses TSSGAjax and the
        // global nonce map, so no localization.
        if (class_exists(AiConnectorHandler::class)) {
            AssetConfig::script(
                'tssg-ai-connector', 'ai-connector.js',
                ['jquery', 'tssg-ajax-core', 'tssg-copy-button']
            );
        }

        // Signature pad (My Profile signature field). The pad self
        // initializes and writes into the autosaving hidden input, so
        // it only needs its own script and styles here.
        AssetConfig::style(
            'tssg-signature-pad', 'signature-pad.css',
            ['tssg-components'], 'shared'
        );
        AssetConfig::script(
            'tssg-signature-pad', 'signature-pad.js',
            [], 'shared'
        );

        // Background-tasks panel actions on Settings > System
        // (Run now + regenerate cron URL). Uses TSSGAjax and the
        // global nonce map, so no localization is needed here.
        AssetConfig::script(
            'tssg-cron-actions', 'cron-actions.js',
            ['jquery', 'tssg-ajax-core']
        );

        // About panel on Settings > System (Check for updates).
        // Uses TSSGAjax and the global nonce map, so no
        // localization is needed here.
        AssetConfig::script(
            'tssg-about-actions', 'about-actions.js',
            ['jquery', 'tssg-ajax-core']
        );

        // License panel actions on Settings > System
        // (activate / deactivate / recheck). Uses TSSGAjax and the
        // global nonce map for the calls; the System-tab URL is
        // localized so a post-activation reload lands back on this
        // tab and section.
        if (class_exists(LicenseHandler::class)) {
            AssetConfig::script(
                'tssg-license', 'license.js',
                ['jquery', 'tssg-ajax-core', 'tssg-secret-input']
            );
            // Post-activation reload target: the wizard when the
            // license panel renders inside it, the System tab
            // otherwise, so activation always lands back where the
            // key was entered.
            $licenseReturnUrl = ($GLOBALS['plugin_page'] ?? '') === 'tssg-setup'
                ? admin_url('admin.php?page=tssg-setup')
                : Settings::sectionUrl('system', 'tssg-license');

            AssetConfig::localize('tssg-license', 'tssgLicense', [
                'systemUrl' => $licenseReturnUrl,
            ]);
        }

        // Team SMS consent: the My Profile checkbox and the
        // Integrations bulk send. Uses TSSGAjax and the global
        // nonce map, so no localization is needed.
        if (class_exists(StaffOptinHandler::class)) {
            AssetConfig::script(
                'tssg-staff-optin', 'staff-optin.js',
                ['jquery', 'tssg-ajax-core']
            );
        }

        // Team tab: the people a page at a time with their search and
        // filter, the access select per user row saved on change, and
        // Make owner with Mail's undo toast, through TSSGAjax and the
        // global nonce map, so no localization is needed.
        if (class_exists(TeamRoleHandler::class)) {
            AssetConfig::script(
                'tssg-team-roles', 'team-roles.js',
                ['jquery', 'tssg-ajax-core', 'tssg-toast-core']
            );
        }

        // Testimonials channel toggle (Communication
        // tab). Lives outside the standard autosave
        // flow because the value writes to message
        // notifier rows, not the Settings store.
        // Channels-toggle core: shared "radio change -> POST mode
        // -> status pill" wiring used by both Testimonials and
        // Surveys. Loaded once even when only one consumer is
        // visible (the core is small and side-effect-free).
        if (class_exists(SurveyChannelsHandler::class)) {
            AssetConfig::script(
                'tssg-channels-toggle',
                'channels-toggle.js',
                ['jquery', 'tssg-ajax-core'], root: 'crm'
            );

            AssetConfig::script(
                'tssg-testimonials-channels',
                'testimonials-channels.js',
                ['jquery', 'tssg-channels-toggle'], root: 'crm'
            );

            AssetConfig::script(
                'tssg-surveys-channels',
                'survey-channels.js',
                ['jquery', 'tssg-channels-toggle'], root: 'crm'
            );
        }

        // Revert-all control on Settings > Communication. Uses
        // TSSGAjax and the global nonce map, so no localization.
        AssetConfig::script(
            'tssg-notifier-maintenance', 'notifier-maintenance.js',
            ['jquery', 'tssg-ajax-core']
        );

        // cross-module toggle guard.
        if (class_exists(TestimonialsCascadeDisableHandler::class)) {
            self::loadFeedbackToggleGuard();
        }

        // Core resolved the page slug before admin_init fired. Kept
        // out of the guard above, whose handler the free build strips.
        // Mail setup is core's second wizard on the same shell.
        $page = (string) ($GLOBALS['plugin_page'] ?? '');

        if ($page === 'tssg-setup' || $page === MailSetup::PAGE) {
            self::wizard();
        }

        self::mail($page);
    }

    /**
     * Mail's own assets (MAIL.md, Parts 5, 8 and 20), on the two pages
     * that draw it. Mail setup rides the wizard shell, so its script
     * follows wizard.js. Settings > Mail is a Works Admin's tab whose
     * mailbox list is a table at a desk and core's card on a phone,
     * so the page takes the list sheet for a phone alone. Both draw
     * the checkup whole, whose records are copied with core's button.
     */
    private static function mail(string $page): void
    {
        if ($page === MailSetup::PAGE) {
            AssetConfig::style('tssg-mail', 'mail.css', ['tssg-wizard', 'tssg-setup-guide']);
            AssetConfig::script(
                'tssg-mail-setup', 'mail-setup.js',
                ['jquery', 'tssg-ajax-core', 'tssg-wizard']
            );
            self::mailCheckup();

            // Your team, the paid edition's step (MailSetup::steps()).
            if (isset(MailSetup::steps()[MailSetup::STEP_TEAM])) {
                self::mailboxes();
            }

            // Create, where the build carries it: paid, and stripped
            // from the free build with its handler.
            if (class_exists(MailHostHandler::class)) {
                AssetConfig::script(
                    'tssg-mail-create', 'mail-create.js',
                    ['jquery', 'tssg-ajax-core', 'tssg-mail-setup']
                );
            }

            return;
        }

        if ($page === SettingsController::SLUG && Access::can(Access::CAP_ADMIN)) {
            SharedAssets::listCards();
            AssetConfig::style('tssg-mail', 'mail.css', ['tssg-settings']);
            self::mailboxes();
            self::mailCheckup();

            return;
        }

        // My Profile's work email and its phone setup, for anyone.
        if ($page === SettingsController::SLUG) {
            self::mailboxes();
        }
    }

    /**
     * The mailboxes' own script, on every page that draws a mailbox or
     * a person's work email: Settings (the Mail tab, the Team tab and My
     * Profile's phone setup), Mail setup's Your team step, the Mailboxes
     * list and a mailbox's page. The sheet and the password prompt it
     * opens are global. Its stylesheet is the paid edition's, beside the
     * pages it styles: the free edition's Mail tab is mail.css alone.
     * mail.css comes too, whose rules draw a mailbox's standing (how
     * reading it stands, why it was not reached and the server's own
     * words) wherever the mailbox is; a page that enqueued it first
     * keeps its own.
     */
    public static function mailboxes(): void
    {
        if (class_exists(MailboxesListController::class)) {
            AssetConfig::style('tssg-mailboxes', 'mailboxes.css', ['tssg-components']);
        }

        AssetConfig::style('tssg-mail', 'mail.css', ['tssg-components']);

        AssetConfig::script('tssg-copy-button', 'copy-button.js', ['jquery', 'tssg-dom-core']);
        AssetConfig::script(
            'tssg-mailboxes', 'mailboxes.js',
            ['jquery', 'tssg-ajax-core', 'tssg-copy-button']
        );

        self::mailExport();
        self::mailExtras();
    }

    /**
     * The after-hours reply's hours on Settings > Mail and the alerts
     * on My Profile (MAIL.md, Part 14). Paid, and stripped from the
     * free build with what draws them.
     */
    private static function mailExtras(): void
    {
        if (!class_exists(Alerts::class)) {
            return;
        }

        AssetConfig::style('tssg-mail-extras', 'mail-extras.css', ['tssg-components']);
        AssetConfig::script('tssg-mail-extras-settings', 'mail-extras-settings.js', ['jquery', 'tssg-ajax-core', 'tssg-toast-core']);
    }

    /**
     * Export, auto-clean and the change-host assistant (MAIL.md, Part
     * 15), wherever they are drawn: Settings > Mail, a mailbox's page,
     * My Profile and a record's Conversation panel (EditAssets). Paid,
     * and stripped from the free build with their handler.
     */
    public static function mailExport(): void
    {
        if (!class_exists(MailExportHandler::class)) {
            return;
        }

        AssetConfig::style('tssg-mail-export', 'mail-export.css', ['tssg-components']);
        AssetConfig::script('tssg-mail-export', 'mail-export.js', ['jquery', 'tssg-ajax-core']);
    }

    private static function mailCheckup(): void
    {
        AssetConfig::script(
            'tssg-mail-checkup', 'mail-checkup.js',
            ['jquery', 'tssg-ajax-core', 'tssg-copy-button']
        );

        // The presses under a row, where the build carries them:
        // paid, and stripped from the free build with their handler.
        if (class_exists(MailCheckupFixHandler::class)) {
            AssetConfig::script(
                'tssg-mail-checkup-fixes', 'mail-checkup-fixes.js',
                ['jquery', 'tssg-ajax-core', 'tssg-mail-checkup']
            );
        }
    }

    /**
     * Enqueue feedback-toggle-guard.js with the
     * settings-context payload: count of surveys
     * with the testimonial invite turned on, the
     * AJAX action name for the cascade-off path,
     * and a fresh nonce.
     */
    private static function loadFeedbackToggleGuard(): void
    {
        AssetConfig::script(
            'tssg-feedback-toggle-guard',
            'feedback-toggle-guard.js',
            [], root: 'crm'
        );

        $count = 0;
        try {
            $count = (new SurveyRepository())->countWithTestimonialOption();
        } catch (\Throwable $e) {
            Log::debug(
                '[SettingsAssets::loadFeedbackToggleGuard] count failed: '
                . $e->getMessage()
            );
        }

        AssetConfig::localize(
            'tssg-feedback-toggle-guard',
            'tssgFeedbackGuard',
            [
                'context'                  => 'settings',
                'ajaxUrl'                  => admin_url('admin-ajax.php'),
                'cascadeDisableAction'     => 'tssg_disable_testimonials_with_cascade',
                'enableForSurveyAction'    => 'tssg_enable_testimonials_for_survey',
                'surveysWithOptionCount'   => $count,
                'testimonialsEnabledGlobal' => Settings::bool(
                    SettingKeys::ENABLE_TESTIMONIALS,
                    true
                ),
                'reloadUrl'                => Settings::sectionUrl(
                    'communication',
                    'tssg-settings-testimonials'
                ),
            ]
        );
    }

    /**
     * The wizard shell for an app's own setup page, drawn on
     * wizard-layout.blade.php (INSTALL_WIZARD.md, The shell): the
     * settings field stack, since a wizard's fields are settings,
     * then the shell's stylesheet and script. An app's enqueue()
     * calls it for the page its setupWizard() names.
     */
    public static function wizardShell(): void
    {
        self::load();
        self::wizard();
    }

    /**
     * Install wizard flow assets on top of the settings stack.
     * Field persistence rides the settings and user-settings
     * save cores; wizard.js only drives the flow, so it loads
     * after both.
     */
    private static function wizard(): void
    {
        if (self::$wizardLoaded) {
            return;
        }
        self::$wizardLoaded = true;

        AssetConfig::style(
            'tssg-wizard', 'wizard.css',
            ['tssg-settings']
        );
        AssetConfig::script(
            'tssg-wizard', 'wizard.js',
            [
                'jquery',
                'tssg-ajax-core',
                'tssg-settings-save',
                'tssg-user-settings-save',
            ]
        );
        AssetConfig::localize('tssg-wizard', 'tssgWizard', [
            'dashboardUrl' => admin_url('admin.php?page=tssg-works'),
        ]);
    }
}