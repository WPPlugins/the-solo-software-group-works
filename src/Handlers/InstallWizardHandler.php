<?php
// src/Handlers/InstallWizardHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\RewriteManager;
use TSSG\Works\Bootstrap\WizardSteps;
use TSSG\Works\Components\SetupChecklist;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\SetupEnvironment;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Install wizard flow actions.
 *
 * Field values never pass through here: every wizard field
 * autosaves through the existing settings and user-settings
 * paths. This handler owns only the flow itself: the resume
 * marker, the audience toggle, the two exit stamps, the
 * environment re-check, and the enable-permalinks fix.
 *
 * The self-mode owner designation writes here on the Profile
 * step's Next, and only while no owner exists, so a re-run
 * never clobbers an agency-set designation.
 */
final class InstallWizardHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_wizard';
    }

    protected static function actions(): array
    {
        return [
            'tssg_wizard_progress'   => 'progress',
            'tssg_wizard_audience'   => 'audience',
            'tssg_wizard_skip'       => 'skipAll',
            'tssg_wizard_finish'     => 'finish',
            'tssg_wizard_env'        => 'envRecheck',
            'tssg_wizard_permalinks' => 'enablePermalinks',
        ];
    }

    /**
     * Records the last completed step and the audience toggle.
     * advance distinguishes Next from Skip so the silent owner
     * write only rides an actual save-and-continue.
     */
    public static function progress(): array
    {
        $step     = self::optionalKey('step');
        $audience = self::optionalKey('audience', 'self');
        $advance  = self::optionalKey('advance', 'next');

        if (!in_array($step, WizardSteps::keys(), true)) {
            throw new AjaxException('Unknown wizard step.');
        }

        $audience = $audience === 'other' ? 'other' : 'self';

        Settings::set(SettingKeys::WIZARD_PROGRESS, wp_json_encode([
            'step'     => $step,
            'audience' => $audience,
        ]));

        if (
            $step === 'profile'
            && $advance === 'next'
            && $audience === 'self'
            && NotificationService::ownerId() === 0
        ) {
            Settings::set(SettingKeys::OWNER_USER_ID, get_current_user_id());
        }

        return ['step' => $step];
    }

    /**
     * Persists the audience toggle the moment it changes, so a
     * refresh never reverts it. Merges into the stored payload
     * without touching the resume step.
     */
    public static function audience(): array
    {
        $audience = self::optionalKey('audience', 'self');
        $audience = $audience === 'other' ? 'other' : 'self';

        $progress = Settings::json(SettingKeys::WIZARD_PROGRESS);
        $progress['audience'] = $audience;

        Settings::set(SettingKeys::WIZARD_PROGRESS, wp_json_encode($progress));

        return ['audience' => $audience];
    }

    /**
     * Global Skip setup: keep what the steps already showed, stamp
     * complete, and exit to the dashboard.
     */
    public static function skipAll(): array
    {
        self::keepShownDefaults();
        self::stampComplete();

        return ['redirect' => admin_url('admin.php?page=tssg-works')];
    }

    /**
     * Reaching Done stamps completion and returns fresh
     * checklist rows for the configured vs skipped summary.
     */
    public static function finish(): array
    {
        self::stampComplete();

        return ['rows' => SetupChecklist::rows()];
    }

    public static function envRecheck(): array
    {
        return [
            'checks'  => SetupEnvironment::checks(),
            'allPass' => SetupEnvironment::allPass(),
        ];
    }

    /**
     * Sets /%postname%/ permalinks and flushes with the plugin
     * rules registered, then returns fresh checks so the row
     * repaints green in place. Only plain permalinks are changed:
     * a site that already has a structure of its own keeps it, so
     * one click never rewrites every post URL.
     */
    public static function enablePermalinks(): array
    {
        global $wp_rewrite;

        if ((string) get_option('permalink_structure') === '') {
            $wp_rewrite->set_permalink_structure('/%postname%/');
            RewriteManager::activate();
        }

        return [
            'checks'  => SetupEnvironment::checks(),
            'allPass' => SetupEnvironment::allPass(),
        ];
    }

    /**
     * Commits the two defaults the steps put in front of the person
     * as already chosen, as their Next buttons would have. Welcome
     * shows the site title in an empty Company Name field, and the
     * Profile step names the person running setup as the owner when
     * they run the business. Without the company name nothing can
     * be sent, so skipping must not leave it empty. A value someone
     * has already saved is never replaced.
     */
    private static function keepShownDefaults(): void
    {
        if (Settings::string(SettingKeys::COMPANY_NAME, '') === '') {
            $siteTitle = sanitize_text_field(Settings::siteTitle());

            if ($siteTitle !== '') {
                Settings::set(SettingKeys::COMPANY_NAME, $siteTitle);
            }
        }

        $audience = Settings::json(SettingKeys::WIZARD_PROGRESS)['audience'] ?? 'self';

        if ($audience !== 'other' && NotificationService::ownerId() === 0) {
            Settings::set(SettingKeys::OWNER_USER_ID, get_current_user_id());
        }
    }

    private static function stampComplete(): void
    {
        Settings::set(SettingKeys::SETUP_COMPLETED, 1);
        Settings::delete(SettingKeys::WIZARD_PROGRESS);
    }
}
