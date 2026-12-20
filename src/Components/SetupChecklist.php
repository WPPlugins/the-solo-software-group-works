<?php
// src/Components/SetupChecklist.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\AI\AISettings;
use TSSG\Works\AI\Mcp\McpRouter;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\DismissibleRegistry;
use TSSG\Works\Bootstrap\UpgradeRunner;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Mail\MailSetup;
use TSSG\Works\Service\LicenseService;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\SetupEnvironment;
use TSSG\Works\Service\SmsAttestation;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Tasks\Scheduler;

/**
 * Setup checklist card for the dashboard.
 *
 * Carries whatever the install wizard skipped: each row is a
 * label, an is-configured predicate, and a deep link to the
 * Settings tab or the setup page that completes it. Admin tier only, per-user
 * dismissible (key setup_checklist), and auto-hidden once
 * every applicable row is complete.
 *
 * rows() is the single source for setup-state predicates; the
 * wizard Done step renders the same rows as its configured vs
 * skipped summary, and InstallWizardHandler::finish() returns
 * them fresh for the in-page repaint.
 *
 * The external-cron row absorbs the retired CronNotice: same
 * condition (no external hit ever recorded), same self-resolve
 * once a real hit lands.
 *
 * A failed update leads the list while it stands. The dashboard
 * card and the wizard Done step both read rows(), so the failure
 * shows in both and clears from both once UpgradeRunner completes
 * a pass. The row links to the Update section on Settings >
 * System, which says where the pass stopped.
 *
 * The dismissal hides the setup rows, never that one: an admin
 * who dismissed the card long ago is exactly the one an update
 * reaches, and while the failure stands every scheduled task
 * waits. So a dismissed card comes back carrying only the update
 * row, with no dismiss button, until a pass completes.
 *
 * The card's rows are $items, not $rows: a component's public
 * methods reach its view under their own names and win over a
 * property of the same name, so a $rows property would be
 * replaced by a fresh rows() call in the view.
 */
class SetupChecklist extends Component
{
    public bool  $visible;
    public bool  $upgradeOnly = false;
    public array $items;

    public function __construct()
    {
        $this->items = self::rows();

        $incomplete = array_filter(
            $this->items,
            static fn (array $row) => !$row['complete']
        );

        $dismissed   = DismissibleRegistry::isDismissed('setup_checklist');
        $upgradeOwed = UpgradeRunner::lastError() !== [];

        if ($dismissed && $upgradeOwed) {
            $this->upgradeOnly = true;
            $this->items = array_values(array_filter(
                $this->items,
                static fn (array $row) => $row['key'] === 'upgrade'
            ));
        }

        $this->visible = Access::can(Access::CAP_ADMIN)
            && ($upgradeOwed || (!$dismissed && !empty($incomplete)));
    }

    /**
     * Checklist rows with live predicates and deep links.
     * Tier-gated rows compose only where the feature applies, and
     * each installed app adds its own through setupChecklist().
     *
     * @return array<int, array{key: string, label: string, complete: bool, url: string}>
     */
    public static function rows(): array
    {
        $rows = [];

        // An update that stopped part way comes before everything
        // else: until a pass completes, scheduled tasks wait. Like
        // the attestation row it is composed only while it stands,
        // so it never shows as a completed step.
        if (UpgradeRunner::lastError() !== []) {
            $rows[] = [
                'key'      => 'upgrade',
                'label'    => __('Plugin update finished', 'the-solo-software-group-works'),
                'complete' => false,
                'url'      => Settings::sectionUrl('system', 'tssg-upgrade'),
            ];
        }

        // A PHP build without the October 2026 security fixes is the
        // host's to update, so this is advisory, composed only while
        // it stands, and links to the wizard's Welcome step, whose
        // environment card carries the full hint.
        if (!SetupEnvironment::phpPatched()) {
            $rows[] = [
                'key'      => 'php_patch',
                'label'    => __('PHP security patches current', 'the-solo-software-group-works'),
                'complete' => false,
                'url'      => admin_url('admin.php?page=tssg-setup'),
            ];
        }

        // The license row belongs to the paid build; the free build
        // ships no license code and has nothing to activate.
        if (class_exists(LicenseService::class)) {
            $license = LicenseService::statusPayload();

            $rows[] = [
                'key'      => 'license',
                'label'    => __('License activated', 'the-solo-software-group-works'),
                'complete' => !empty($license['isActive']),
                'url'      => Settings::sectionUrl('system', 'tssg-license'),
            ];
        }

        $rows = array_merge($rows, [
            [
                'key'      => 'company',
                'label'    => __('Company identity set', 'the-solo-software-group-works'),
                'complete' => Settings::companyName() !== '',
                'url'      => Settings::sectionUrl('company'),
            ],
            [
                'key'      => 'owner',
                'label'    => __('Owner designated', 'the-solo-software-group-works'),
                'complete' => NotificationService::ownerId() > 0,
                'url'      => self::ownerUrl(),
            ],
            // Automatic email is set up once its setup is finished and
            // a test email has gone out through the mailbox it leaves
            // through (MAIL.md, Part 20). The row opens setup at its
            // Test step once setup is finished, and setup leads back
            // to the dashboard (decision 64); the install wizard's last
            // step draws this list too, and leads to the dashboard.
            [
                'key'      => 'email',
                'label'    => __('Automatic email set up and tested', 'the-solo-software-group-works'),
                'complete' => MailSetup::isDone() && MailSetup::tested(Mailboxes::automatic()) !== null,
                'url'      => MailSetup::url(MailSetup::isDone() ? 'test' : '', MailSetup::FROM_DASHBOARD),
            ],
        ]);

        // The sends that reach a client with no send step are worth
        // one look. Opening the Notifiers list writes the flag
        // (MessageListController); the row is composed only where an
        // installed app names such a send.
        if (Apps::merged('automaticSends') !== []) {
            $rows[] = [
                'key'      => 'notifiers',
                'label'    => __('Automatic messages reviewed', 'the-solo-software-group-works'),
                'complete' => Settings::bool(SettingKeys::NOTIFIERS_REVIEWED),
                'url'      => admin_url('admin.php?page=tssg-messaging-list'),
            ];
        }

        // Each app's rows (the CRM's Stripe connection) sit with the
        // connections, ahead of the channels and the cron row.
        foreach (Apps::all() as $app) {
            array_push($rows, ...$app::setupChecklist());
        }

        if (Access::available(Access::FEATURE_SMS)) {
            $rows[] = [
                'key'      => 'twilio',
                'label'    => __('Twilio connected', 'the-solo-software-group-works'),
                'complete' => Settings::string(SettingKeys::TWILIO_ACCOUNT_SID, '') !== ''
                    && Settings::string(SettingKeys::TWILIO_AUTH_TOKEN, '') !== ''
                    && Settings::string(SettingKeys::TWILIO_FROM_PHONE, '') !== '',
                'url'      => Settings::sectionUrl('integrations', 'tssg-twilio-section'),
            ];
        }

        // The attestation is the express tier's basis, and an
        // install that never answers it can only reach that tier
        // through a round trip per client. Shown only where it
        // applies and only while unanswered: a decline is an
        // answer, and nagging someone who deliberately chose the
        // email path is what recording the decline prevents.
        if (class_exists(SmsAttestation::class)
            && SmsAttestation::needsAnswer()
            && Settings::string(SettingKeys::TWILIO_ACCOUNT_SID, '') !== ''
        ) {
            $rows[] = [
                'key'      => 'sms_attestation',
                'label'    => __('Text consent practice confirmed', 'the-solo-software-group-works'),
                'complete' => false,
                'url'      => Settings::sectionUrl('integrations', 'tssg-twilio-section'),
            ];
        }

        // The passive net for Managed AI. The dialog is raised by
        // events -- a dashboard load, a license activation, a move
        // of the provider toggle -- and one case has no event at
        // all: a plan upgraded at the vendor flips the tier
        // through scheduled revalidation with nobody pressing
        // anything. This row is what finds that customer.
        if (Access::isSovereign() && class_exists(AISettings::class)) {
            $rows[] = [
                'key'      => 'managed_ai',
                'label'    => __('Managed AI reviewed', 'the-solo-software-group-works'),
                'complete' => AISettings::managedAnswered(),
                'url'      => Settings::sectionUrl('ai'),
            ];
        }

        // AI app connections start off, behind a disclosure, and
        // nothing else on the dashboard says they exist. Shown where
        // the build carries them and the license covers them, until
        // an administrator turns them on.
        if (class_exists(McpRouter::class) && Access::available(Access::FEATURE_AI_CONNECTOR)) {
            $rows[] = [
                'key'      => 'ai_apps',
                'label'    => __('AI app connections turned on', 'the-solo-software-group-works'),
                'complete' => AISettings::connectorEnabled(),
                'url'      => Settings::sectionUrl('ai', 'tssg-ai-connector-section'),
            ];
        }

        $rows[] = [
            'key'      => 'cron',
            'label'    => __('External cron connected', 'the-solo-software-group-works'),
            'complete' => Scheduler::externalHitSeen(),
            'url'      => Settings::sectionUrl('system', 'tssg-background-tasks'),
        ];

        return $rows;
    }

    /**
     * Where the owner is chosen. The Team tab picks one where the
     * build carries team seats; the free build has no such tab, so
     * the row opens the wizard's Profile step, whose Next names the
     * person running setup as the owner.
     */
    private static function ownerUrl(): string
    {
        if (class_exists(\TSSG\Works\Handlers\TeamRoleHandler::class)) {
            return Settings::sectionUrl('team');
        }

        return admin_url('admin.php?page=tssg-setup&step=profile');
    }

    public function render(): string
    {
        return 'admin.components.setup-checklist';
    }
}
