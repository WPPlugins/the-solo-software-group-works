<?php
// src/Bootstrap/Access.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Handlers;
use TSSG\Works\Model;
use TSSG\Works\Utils\Vendor;

/**
 * Central access-control registry.
 *
 * Static registry mirroring HeaderRegistry and
 * DismissibleRegistry. Holds the tier capabilities, the tssg
 * role bundles, and the maps that assign every model, handler,
 * and nav module to a tier. Every gate in the plugin derives
 * from here; nothing checks role names directly. Core's maps are
 * the literal consts below; each installed app's navCaps(),
 * modelCaps(), deleteCaps(), handlerCaps(), features() and
 * fieldWriteModels() join them once, at first lookup
 * (Apps::merged()). The role map and the field grants stay
 * literal and app-free, because the build reads them from this
 * file on its own, with no autoloader.
 *
 * Tiers:
 *   field     the floor every staff account shares: Dashboard,
 *             Calendar, My Profile, and the visits and logs the
 *             person is on; the Servicer role holds only this
 *   core      day-to-day CRM work: clients, proposals, jobs,
 *             invoices (with payments, receipts, credit notes),
 *             meetings, presets, scoped activity
 *   features  marketing and feedback: campaigns, promo codes,
 *             surveys, testimonials
 *   tools     reserved; currently carries no surfaces
 *   admin     settings, notifiers, message logs, the global
 *             logs hub, team management
 *
 * Beside the tiers sit the field grants (FIELD_GRANTS): per-user
 * capabilities that let a Servicer take a payment or a signature,
 * or see amounts, from a visit they are on. Core already does all
 * three, so it implies every grant.
 *
 * Both maps fail closed: anything unmapped resolves to the
 * admin tier, so a forgotten entry denies lower tiers instead
 * of exposing data. Model resolution matches the exact class
 * first, then walks the map with is_subclass_of, so concrete
 * entries (scoped activity logs) win over their bases.
 *
 * WordPress administrators always hold every tier capability:
 * RoleInstaller grants the caps on its role and backstops with
 * a user_has_cap filter for manage_options holders.
 */
final class Access
{
    // -- Tier capabilities

    public const CAP_FIELD    = 'tssg_works_field';
    public const CAP_CORE     = 'tssg_works_core';
    public const CAP_FEATURES = 'tssg_works_features';
    public const CAP_TOOLS    = 'tssg_works_tools';
    public const CAP_ADMIN    = 'tssg_works_admin';

    // -- Role slugs

    public const ROLE_SERVICER = 'tssg_servicer';
    public const ROLE_USER     = 'tssg_user';
    public const ROLE_MANAGER  = 'tssg_manager';
    public const ROLE_ADMIN    = 'tssg_admin';

    /** Role slug to display name, in assignment order. */
    public const ROLE_LABELS = [
        self::ROLE_SERVICER => 'Servicer',
        self::ROLE_USER     => 'Works User',
        self::ROLE_MANAGER  => 'Works Manager',
        self::ROLE_ADMIN    => 'Works Admin',
    ];

    /**
     * Role slug to capability bundle. Every bundle carries
     * WordPress's read so an account whose only role is a tssg
     * role can enter wp-admin at all; without it, picking CRM
     * User as a primary WordPress role bricks the account
     * before any menu renders. CAP_FIELD rides in every bundle
     * because it is the floor.
     */
    public const ROLE_CAPS = [
        self::ROLE_SERVICER => ['read', self::CAP_FIELD],
        self::ROLE_USER     => ['read', self::CAP_FIELD, self::CAP_CORE],
        self::ROLE_MANAGER  => ['read', self::CAP_FIELD, self::CAP_CORE, self::CAP_FEATURES, self::CAP_TOOLS],
        self::ROLE_ADMIN    => ['read', self::CAP_FIELD, self::CAP_CORE, self::CAP_FEATURES, self::CAP_TOOLS, self::CAP_ADMIN],
    ];

    // -- Field grants

    public const GRANT_PAYMENTS   = 'tssg_works_field_payments';
    public const GRANT_SIGNATURES = 'tssg_works_field_signatures';
    public const GRANT_PRICING    = 'tssg_works_field_pricing';

    /**
     * What a person may do from a visit beyond logging it: take a
     * payment (and bill the visit), record a signature, see amounts.
     *
     * These are per-user WordPress capabilities, set with add_cap()
     * on the user, not tiers. TeamRoleHandler is the only code that
     * grants them, from the switches on the Team tab. Any role
     * change strips them: TeamRoleHandler does it itself, and
     * RoleInstaller hooks set_user_role, add_user_role and
     * remove_user_role for the Users screen and wp-cli, so a user
     * with no CRM role never keeps one. Core implies all three
     * (hasFieldGrant()): a Works User already records payments, signs
     * in person and creates invoices, so a grant would gate nothing.
     * Pricing is implied by the other two.
     *
     * They are never in a role bundle or allCaps(), so
     * RoleInstaller::sync() and the release build's role-map check
     * never see them. uninstall.php runs without the plugin and
     * carries the names as literals; bin/build-release.sh fails
     * when the two lists differ.
     */
    public const FIELD_GRANTS = [
        self::GRANT_PAYMENTS,
        self::GRANT_SIGNATURES,
        self::GRANT_PRICING,
    ];

    /** The roles a grant can be given to; core and up already imply every grant. */
    public const FIELD_GRANT_ROLES = [self::ROLE_SERVICER];

    /**
     * The prefix of an app grant, tssg_works_app_<slug>: the
     * per-user capability that says which apps a person may enter
     * (ROLES.md). Modelled on the field grants: set with add_cap()
     * from the Team tab, never in a role bundle or allCaps(), named
     * as literals in uninstall.php, which the release build compares
     * with appGrants(). Unlike a field grant it survives a tier
     * change and goes only when a person ends with no Works role.
     */
    public const GRANT_PREFIX_APP = 'tssg_works_app_';

    /** The abilities canActOn() answers for. */
    private const ABILITIES = ['view', 'edit', 'log', 'manage'];

    /**
     * Model class to tier, core's models; each app's modelCaps()
     * adds its own. Exact match first, then subclass walk, so
     * subtypes resolve through their base and a scoped activity
     * log beats the raw ActivityLog entry.
     */
    private const MODEL_CAPS = [
        // The assistant's calendar spec reads it. ListHandler and
        // the dispatch trait refuse it, so no generic write
        // reaches a row; CalendarReconciler is its only writer.
        Model\CalendarEntry::class   => self::CAP_CORE,

        // Admin: notifiers, message logs, raw activity
        Model\AbstractMessage::class => self::CAP_ADMIN,
        Model\MessageLog::class      => self::CAP_ADMIN,
        Model\MessageQueue::class    => self::CAP_ADMIN,
        Model\InboundSmsLog::class   => self::CAP_ADMIN,
        Model\ActivityLog::class     => self::CAP_ADMIN,

        // The record of a move, written by a card's run alone
        Model\ImportLink::class      => self::CAP_ADMIN,

        // A business mailbox, its conversations and its emails
        // (MAIL.md, Part 19). The tier is only the door: which
        // mailbox is the row's own answer (Mailbox::canActOn()).
        // ListHandler refuses all three and the dispatch trait the
        // first two, so the one generic write is a draft's
        // composing fields (MailItem::editableFields()).
        Model\Mailbox::class         => self::CAP_FIELD,
        Model\MailThread::class      => self::CAP_FIELD,
        Model\MailItem::class        => self::CAP_FIELD,

        // Who is on a shared mailbox, what Works reads of a folder,
        // what it knows of an address and the records a conversation
        // is filed on: written by Mail\Mailboxes, Mail\MailSync,
        // Mail\Bounces and Mail\Filing alone. Each model takes no
        // field from the autosave, and no list action names one.
        Model\MailboxMember::class   => self::CAP_ADMIN,
        Model\MailboxFolder::class   => self::CAP_ADMIN,
        Model\MailAddress::class     => self::CAP_ADMIN,
        Model\MailLink::class        => self::CAP_ADMIN,

        // A person in the address book (MAIL.md, Part 19): a Works
        // User's, listed, added, edited and trashed through core's
        // ListHandler and ModelSaveHandler with no handler of its own.
        Model\Correspondent::class   => self::CAP_CORE,
    ];

    /**
     * Core's own models a Servicer may write through the generic
     * save, beside each app's fieldWriteModels(): an email being
     * written, whose draft saves itself at every role that holds a
     * mailbox.
     */
    private const FIELD_WRITE_MODELS = [
        Model\MailItem::class,
    ];

    /**
     * Delete-tier overrides. Trash and restore normally follow
     * the model's access tier; an app bumps a record so a CRM
     * User can create and edit it but only Managers and up can
     * trash it (the CRM's financial records, through its
     * deleteCaps()). Core overrides none of its own. Hard delete
     * is flat admin for every model and never consults this map.
     */
    private const DELETE_CAPS = [];

    /**
     * Specific action handlers to tier, core's handlers; each
     * app's handlerCaps() adds its own. Model-dispatched handlers
     * (ModelSaveHandler, FileActionHandler, FileUploadHandler,
     * ActivityRefreshHandler, TestSendHandler, EmailEditorHandler)
     * resolve their tier from the posted model instead, through
     * capabilityForFieldPath() where a Servicer may write, and are
     * intentionally absent so a removed override fails closed.
     */
    private const HANDLER_CAPS = [
        // Field: the floor every staff account shares
        Handlers\UserSettingsSaveHandler::class => self::CAP_FIELD,
        Handlers\DismissHandler::class          => self::CAP_FIELD,
        Handlers\BugReportHandler::class        => self::CAP_FIELD,
        // Whoever can be asked for their password can answer.
        Handlers\ReauthHandler::class           => self::CAP_FIELD,
        // Answering the SMS consent box on your own profile. The
        // bulk send in the same class checks admin for itself.
        Handlers\StaffOptinHandler::class       => self::CAP_FIELD,
        // Every staff account reads its own schedule; the gate is
        // CalendarService's scope narrowing and canActOn() in detail.
        Handlers\CalendarHandler::class         => self::CAP_FIELD,
        // Arranging one's own dashboard; DashboardHandler holds the
        // app to one the person may enter.
        Handlers\DashboardHandler::class        => self::CAP_FIELD,
        // Writing and sending an email as a mailbox one holds. Each
        // action asks the email's own row, or the mailbox.
        Handlers\MailComposeHandler::class      => self::CAP_FIELD,
        // Opening a file an email carried. The email's own row
        // answers, and the attachment gate after it.
        Handlers\MailAttachmentHandler::class   => self::CAP_FIELD,
        // The Mail page: reading, pressing and assigning a conversation,
        // and one's own view and notice. Each action asks the
        // conversation's own row, or the person's own mailboxes.
        Handlers\MailHandler::class             => self::CAP_FIELD,
        Handlers\MailPrefsHandler::class        => self::CAP_FIELD,
        // The actions on a conversation. Each run asks the action's own
        // capability, its app's grant and the conversation's row.
        Handlers\MailActionHandler::class       => self::CAP_FIELD,
        // Export of a mailbox or a client's mail, and the iPhone
        // profile. Each action asks the row: the client at the core
        // tier, a mailbox's holder or a Works Admin.
        Handlers\MailExportHandler::class       => self::CAP_FIELD,

        // Core: client work
        Handlers\ZipLookupHandler::class        => self::CAP_CORE,

        // Core: user-facing utilities
        Handlers\SendNotifierHandler::class     => self::CAP_CORE,
        // One way to send. Each action asks its kind's own tier,
        // feature and app (Sending\Sends::allowed()) and the
        // subject's row.
        Handlers\SendHandler::class             => self::CAP_CORE,
        Handlers\AIPromptHandler::class         => self::CAP_CORE,
        // Disconnecting one's own AI app; never license-gated, so a
        // lapsed license can still cut a connection off.
        Handlers\AiConnectorHandler::class      => self::CAP_CORE,
        Handlers\AIUndoHandler::class           => self::CAP_CORE,
        Handlers\AIConfirmHandler::class        => self::CAP_CORE,
        // Explain on a report: the door. The report's own app grant,
        // tier and license feature are ReportRunner's, inside.
        Handlers\ReportExplainHandler::class    => self::CAP_CORE,
        // The AI presses on mail: the assistant's own tier. Each press
        // asks the draft's row or the conversation's, inside.
        Handlers\MailAssistHandler::class       => self::CAP_CORE,

        // Admin: settings, notifiers, logs, team
        Handlers\SettingsSaveHandler::class     => self::CAP_ADMIN,
        Handlers\TwilioVerifyHandler::class     => self::CAP_ADMIN,
        Handlers\CronActionHandler::class       => self::CAP_ADMIN,
        Handlers\ResetToDefaultHandler::class   => self::CAP_ADMIN,
        Handlers\BulkResendHandler::class       => self::CAP_ADMIN,
        Handlers\QueueCancelHandler::class      => self::CAP_ADMIN,
        Handlers\TeamRoleHandler::class         => self::CAP_ADMIN,
        Handlers\LicenseHandler::class          => self::CAP_ADMIN,
        Handlers\UpdateHandler::class           => self::CAP_ADMIN,
        Handlers\InstallWizardHandler::class    => self::CAP_ADMIN,
        Handlers\AppSetupHandler::class         => self::CAP_ADMIN,
        Handlers\MailSetupHandler::class        => self::CAP_ADMIN,
        Handlers\MailboxHandler::class          => self::CAP_ADMIN,
        Handlers\MailHostHandler::class         => self::CAP_ADMIN,
        Handlers\MailReadingHandler::class      => self::CAP_ADMIN,
        Handlers\MailCheckupHandler::class      => self::CAP_ADMIN,
        Handlers\MailCheckupFixHandler::class   => self::CAP_ADMIN,
        Handlers\AiConnectionTestHandler::class => self::CAP_ADMIN,
        Handlers\AiUsageRefreshHandler::class   => self::CAP_ADMIN,
        Handlers\AiConnectorAdminHandler::class => self::CAP_ADMIN,
        Handlers\ImportHandler::class           => self::CAP_ADMIN,
        Handlers\ExportStreamHandler::class     => self::CAP_ADMIN,
        Handlers\MoveHandler::class             => self::CAP_ADMIN,
        Handlers\MoveLayoutHandler::class       => self::CAP_ADMIN,
    ];

    /**
     * The role WordPress accounts fall back to when their only
     * role was a CRM one. It carries read and nothing else, so it
     * counts as no WordPress presence for hasWordPressNav().
     */
    public const WP_FLOOR_ROLE = 'subscriber';

    /**
     * Nav slug to tier for AdminHeader filtering and the
     * dashboard tiles, core's pages; each app's navCaps() adds its
     * own. Header sections are layout groups, not tiers (Notifiers
     * and Logs sit in the tools section but are admin data), so
     * the mapping lives here. Settings is field because every
     * staff account, a Servicer included, has My Profile there;
     * the admin tabs gate themselves inside the page. Reports is
     * the door alone, at the core tier: each report's own tier, app
     * grant and license feature are ReportRunner's to check.
     */
    private const NAV_CAPS = [
        'tssg-works'          => self::CAP_FIELD,
        'tssg-calendar'       => self::CAP_FIELD,
        'tssg-settings'       => self::CAP_FIELD,
        'tssg-reports'        => self::CAP_CORE,
        // The Mail page: anyone who holds a mailbox, a Servicer with a
        // work email included. The page refuses one who holds none.
        'tssg-mail'           => self::CAP_FIELD,
        // The address book, reached from the Mail page.
        'tssg-address-book'   => self::CAP_CORE,
        // The move from another product is an import, a Works Admin's.
        'tssg-move'           => self::CAP_ADMIN,
        'tssg-messaging-list' => self::CAP_ADMIN,
        'tssg-logs'           => self::CAP_ADMIN,
        // The one Pro page on the free build: only the owner buys.
        'tssg-pro'            => self::CAP_ADMIN,
    ];

    // -- License tiers
    //
    // Install-level licensing, distinct from the user-role caps
    // above: roles say who inside the install may act, the
    // license says what the install itself has paid for. Backed
    // by LicenseService's cached state; every check here is a
    // local read, no network in any gate path.

    // The paid build's license code, named as a string rather than
    // imported: the free zip strips the class, and a use statement
    // for an absent class is the kind of reference the wp.org
    // review greps for.
    private const LICENSE_SERVICE = 'TSSG\\Works\\Service\\LicenseService';

    public const TIER_FREE      = 'free';
    public const TIER_PREMIUM   = 'premium';
    public const TIER_SOVEREIGN = 'sovereign';

    // Feature keys checked through allows(). The values are the
    // plain strings that controller overrides and component
    // props pass around; these constants are the registry.
    public const FEATURE_AUTOMATIONS      = 'automations';
    public const FEATURE_RECURRING        = 'recurring';
    public const FEATURE_CONSOLIDATION    = 'consolidation';
    public const FEATURE_CREDIT_NOTES     = 'credit_notes';
    public const FEATURE_SMS              = 'sms';
    public const FEATURE_CAMPAIGNS        = 'campaigns';
    public const FEATURE_SURVEYS          = 'surveys';
    public const FEATURE_TESTIMONIALS     = 'testimonials';
    public const FEATURE_PRESETS          = 'presets';
    public const FEATURE_SERVICES         = 'services';
    public const FEATURE_BULK_SEND        = 'bulk_send';
    public const FEATURE_CUSTOM_PROPOSALS = 'custom_proposals';
    public const FEATURE_SERVICE_PLANS    = 'service_plans';
    public const FEATURE_TEAM             = 'team';
    public const FEATURE_AI               = 'ai';
    public const FEATURE_MANAGED_AI       = 'managed_ai';
    public const FEATURE_AI_CONNECTOR     = 'ai_connector';
    public const FEATURE_MAIL             = 'mail';

    private const TIER_RANK = [
        self::TIER_FREE      => 0,
        self::TIER_PREMIUM   => 1,
        self::TIER_SOVEREIGN => 2,
    ];

    /**
     * Core's features: the minimum license tier, the one class
     * whose presence means the build carries the module, the title
     * and the one-line pitch for locked surfaces. Each app's
     * features() adds its own, keyed by the FEATURE_* constants
     * above, which every app shares. A ::class constant is resolved
     * at compile time without loading anything, and class_exists()
     * on a missing class returns false rather than fataling, so the
     * free zip can hold the map with every class stripped; '' means
     * every build carries the feature. Fails closed: a feature in
     * no map requires Sovereign, so a forgotten entry locks a
     * feature instead of leaking it to Free.
     */
    private const FEATURES = [
        self::FEATURE_SMS => [
            'tier'  => self::TIER_PREMIUM,
            'class' => \TSSG\Works\Service\MmsService::class,
            'title' => 'Text Messaging',
            'line'  => 'Reach clients by text everywhere email appears, through your Twilio number.',
        ],
        self::FEATURE_TEAM => [
            'tier'  => self::TIER_PREMIUM,
            'class' => Handlers\TeamRoleHandler::class,
            'title' => 'Team Members',
            'line'  => 'Give teammates their own Works access with role-based permissions.',
        ],
        self::FEATURE_AI => [
            'tier'  => self::TIER_PREMIUM,
            'class' => Handlers\AIPromptHandler::class,
            'title' => 'AI Assistant',
            'line'  => 'An assistant that works your CRM for you: drafts, lookups, and actions by chat or text.',
        ],
        self::FEATURE_MANAGED_AI => [
            'tier'  => self::TIER_SOVEREIGN,
            'class' => \TSSG\Works\Service\WorkerClient::class,
            'title' => 'Managed AI',
            'line'  => 'Managed AI is included with Sovereign: ' . Vendor::COMPANY . ' runs the AI service for you. No API keys or provider accounts needed.',
        ],
        // The app's own subscription runs the model, so connections
        // cost the service nothing and sit at the assistant's floor.
        self::FEATURE_AI_CONNECTOR => [
            'tier'  => self::TIER_PREMIUM,
            'class' => \TSSG\Works\AI\Mcp\McpRouter::class,
            'title' => 'AI App Connections',
            'line'  => 'Work your CRM from Claude, ChatGPT, Grok or Meta Muse, on the web or their phone apps, on your own subscription. What each app allows depends on its plan.',
        ],
        // MAIL.md, Part 22. The title and the line say what the
        // release holds and no more. 3.1.1 wrote them again for the
        // release that brings the inbox (decision 219): until then
        // they were One-Press Mailboxes, and named only the mailbox
        // made at the host and the bounce.
        self::FEATURE_MAIL => [
            'tier'  => self::TIER_PREMIUM,
            'class' => \TSSG\Works\Mail\Hosts\CpanelHost::class,
            'title' => 'Mail',
            'line'  => 'Read and answer your business\'s email in Works: every mailbox you connect, shared ones for your team, and each conversation beside its client. On a cPanel host, Works makes a mailbox in one press and fixes what its checkup finds.',
        ],
    ];

    /**
     * The effective license tier. Free when the install is the free
     * edition or ships no license code at all. LicenseService is
     * reached through the class-string constant, never an import:
     * class_exists() on a string returns false without a fatal on
     * the build that stripped it, and the call goes through a
     * variable so the file names no absent class. Memoized because
     * the feature gates ask many times per request.
     */
    public static function licenseTier(): string
    {
        static $free = null;

        if ($free === null) {
            $free = Edition::isFree() || !class_exists(self::LICENSE_SERVICE);
        }

        if ($free) {
            return self::TIER_FREE;
        }

        $service = self::LICENSE_SERVICE;

        return $service::tier();
    }

    public static function isPremium(): bool
    {
        return self::tierRank(self::licenseTier())
            >= self::TIER_RANK[self::TIER_PREMIUM];
    }

    public static function isSovereign(): bool
    {
        return self::tierRank(self::licenseTier())
            >= self::TIER_RANK[self::TIER_SOVEREIGN];
    }

    public static function hasAi(): bool
    {
        return self::allows(self::FEATURE_AI);
    }

    public static function allows(string $feature): bool
    {
        return self::tierRank(self::licenseTier())
            >= self::TIER_RANK[self::featureTier($feature)];
    }

    /** Whether this build ships the module behind a feature. */
    public static function carries(string $feature): bool
    {
        $class = self::feature($feature)['class'] ?? '';

        return $class === '' || class_exists($class);
    }

    /** Carried and licensed: the only test a template needs. */
    public static function available(string $feature): bool
    {
        return self::carries($feature) && self::allows($feature);
    }

    public static function featureTitle(string $feature): string
    {
        return self::feature($feature)['title'] ?? 'This feature';
    }

    public static function featureLine(string $feature): string
    {
        return self::feature($feature)['line'] ?? '';
    }

    /** Minimum license tier for a feature, for locked-surface labels. */
    public static function featureTier(string $feature): string
    {
        return self::feature($feature)['tier'] ?? self::TIER_SOVEREIGN;
    }

    /**
     * Every paid feature with its title, value line, and minimum
     * tier, in registry order (core's, then each app's), for the
     * Pro page on the free build. Free-tier features are left out:
     * they are not a pitch.
     *
     * @return array<int, array{feature: string, title: string, line: string, tier: string}>
     */
    public static function features(): array
    {
        $features = [];

        foreach (self::map('features', self::FEATURES) as $feature => $row) {
            if ($row['tier'] === self::TIER_FREE) {
                continue;
            }

            $features[] = [
                'feature' => $feature,
                'title'   => $row['title'],
                'line'    => $row['line'],
                'tier'    => $row['tier'],
            ];
        }

        return $features;
    }

    /** One feature's row from the merged map, or [] when unmapped. */
    private static function feature(string $feature): array
    {
        return self::map('features', self::FEATURES)[$feature] ?? [];
    }

    private static function tierRank(string $tier): int
    {
        return self::TIER_RANK[$tier] ?? 0;
    }

    // -- Checks

    public static function can(string $capability): bool
    {
        return current_user_can($capability);
    }

    /** Hard page-level guard; dies with a 403 on denial. */
    public static function requireCan(string $capability): void
    {
        if (!self::can($capability)) {
            wp_die(
                'You do not have permission to access this page.',
                'Access denied',
                403
            );
        }
    }

    /**
     * Whether the visitor is CRM staff rather than a client.
     *
     * Public token pages are written for the client, but the
     * operator opens the same URL to check what was sent. Without
     * this, that visit flips the document to Viewed, writes
     * "Client viewed" into the activity log, and mails the
     * operator a notice about their own page load. The field tier
     * is the right line: it is the floor, so every CRM role holds
     * it, WordPress administrators hold it through RoleInstaller's
     * backstop, and a site subscriber who happens to be the client
     * does not, so their visit still counts. Core would be too
     * high: a Servicer opening a client's proposal or invoice link
     * would count as the client, flip it to Viewed, and could
     * accept the proposal in the client's name.
     */
    public static function isStaff(): bool
    {
        return is_user_logged_in() && self::can(self::CAP_FIELD);
    }

    public static function canHardDelete(): bool
    {
        return self::can(self::hardDeleteCapability());
    }

    /** Permanent destruction is flat admin for every model. */
    public static function hardDeleteCapability(): string
    {
        return self::CAP_ADMIN;
    }

    /**
     * Whether a WordPress user is CRM staff: they hold the
     * core tier (directly, through a tssg role, or as a
     * WordPress administrator). Replaces the old
     * UserSettings::hasDisplayName() staff gate.
     *
     * This is the lead check. Leads stay core: the lead pickers,
     * a service's renewal notice and canActOn() ask this, so a
     * Servicer can be given a visit but never a service.
     */
    public static function isCrmUser(int $userId): bool
    {
        return $userId > 0 && user_can($userId, self::CAP_CORE);
    }

    /**
     * Whether a WordPress user can be given field work: they
     * hold the floor tier every staff role carries. Assignee and
     * recipient checks ask this rather than isCrmUser(), so a
     * Servicer can be assigned a visit and receive its notices.
     */
    public static function isFieldUser(int $userId): bool
    {
        return $userId > 0 && user_can($userId, self::CAP_FIELD);
    }

    /**
     * Whether a WordPress user sees every schedule rather than
     * their own: managers and up. The scopes and canActOn() both
     * ask this, so who sees everything is decided on this line.
     */
    public static function canViewAllSchedules(int $userId): bool
    {
        return $userId > 0 && user_can($userId, self::CAP_FEATURES);
    }

    /**
     * Whether a WordPress user may be the business's owner: they
     * hold the admin tier, as a Works Admin or a WordPress
     * administrator (the owner's rule, 18 December 2026). The owner
     * receives every notice meant for the business and sends its
     * automatic emails when nobody is signed in, so the settings
     * save, the Team tab, the install wizard and the notices all
     * ask this (SECURITY.md, SEC-144).
     */
    public static function mayOwn(int $userId): bool
    {
        return $userId > 0 && user_can($userId, self::CAP_ADMIN);
    }

    /**
     * One grant per installed app, each app's GRANT, in app order.
     *
     * @return list<string>
     */
    public static function appGrants(): array
    {
        $grants = [];
        foreach (Apps::all() as $app) {
            $grants[] = $app::GRANT;
        }

        return $grants;
    }

    /**
     * Whether a person may touch the files of a record of this class:
     * always, unless the class belongs to an app that keeps its files
     * to staff (AbstractApp::STAFF_FILES), when they must be able to
     * enter that app. The tier still comes from the model; this is the
     * app's door, which core's own file handlers would otherwise skip
     * (an app's handlers meet it in HandlesAjaxDispatch::doDispatch()).
     * Apps whose files reach clients are left as they are, since their
     * shared pages admit any owner's grant.
     */
    public static function mayReachFiles(string $modelClass, ?int $userId = null): bool
    {
        $app = Apps::staffFilesOwnerOf($modelClass);

        return $app === null || self::hasApp($app, $userId);
    }

    /**
     * Whether a person may enter an app. WordPress administrators
     * and the admin tier hold every app; everyone else needs the
     * field tier (so a plain subscriber never qualifies) and the
     * app's grant.
     */
    public static function hasApp(string $slug, ?int $userId = null): bool
    {
        $app = Apps::get($slug);
        if ($app === null) {
            return false;
        }

        $userId ??= get_current_user_id();

        if ($userId <= 0) {
            return false;
        }
        if (user_can($userId, 'manage_options') || user_can($userId, self::CAP_ADMIN)) {
            return true;
        }

        return self::isFieldUser($userId) && user_can($userId, $app::GRANT);
    }

    /**
     * Whether a user holds one of the FIELD_GRANTS. Only a field
     * user can, so a grant left on an account that lost its CRM
     * role counts for nothing. Core implies every grant, since it
     * already takes payments and signatures, and either of the
     * other two implies pricing.
     */
    public static function hasFieldGrant(string $grant, ?int $userId = null): bool
    {
        if (!in_array($grant, self::FIELD_GRANTS, true)) {
            return false;
        }

        $userId ??= get_current_user_id();

        if ($userId <= 0 || !self::isFieldUser($userId)) {
            return false;
        }

        if (self::isCrmUser($userId)) {
            return true;
        }

        if ($grant === self::GRANT_PRICING) {
            return user_can($userId, self::GRANT_PRICING)
                || user_can($userId, self::GRANT_PAYMENTS)
                || user_can($userId, self::GRANT_SIGNATURES);
        }

        return user_can($userId, $grant);
    }

    /**
     * Whether a user sees amounts on a visit's invoices and
     * proposals: core already shows them every invoice (and so
     * implies the pricing grant), and below core it takes the grant.
     */
    public static function canSeeAmounts(?int $userId = null): bool
    {
        return self::hasFieldGrant(self::GRANT_PRICING, $userId);
    }

    // -- Row-level checks

    /**
     * Whether a user may act on one record, by ability.
     *
     * Row-level only: the tier check stays the caller's, so a
     * page or handler still asks for its capability first. The
     * abilities are view, edit, log and manage; anything else is
     * refused. A record that implements RowScoped answers for its
     * own rows (the CRM's visits, logs, services and their jobsite
     * addresses say who leads, who is assigned and what manage
     * covers; a Books trip says whose it is); any other record is
     * unscoped. edit is a field change through the autosave path,
     * which ModelSaveHandler asks of every record it writes, so a
     * record that lets a tier read its own rows and change them
     * answers view and edit alike, and one that is never trashed
     * or restored by hand refuses manage alone.
     *
     * Scoping is never inside find(). Scheduled tasks run on the
     * shutdown of whatever request comes in, a Servicer's page load
     * included, and a scoped find() would have the message worker
     * cancel client reminders whose subject it could not see. So
     * every by-id path asks this after its load, and lists apply
     * the repositories' scopeToAssignee().
     */
    public static function canActOn(object $record, string $ability, ?int $userId = null): bool
    {
        if (!in_array($ability, self::ABILITIES, true)) {
            return false;
        }

        $userId ??= get_current_user_id();

        if ($userId <= 0) {
            return false;
        }

        return $record instanceof RowScoped ? $record->canActOn($ability, $userId) : true;
    }

    /**
     * Whether the user is a record's lead and still core tier, for
     * the RowScoped models. TeamRoleHandler swaps roles without
     * touching jobs.assigned_to, so an account moved from CRM User
     * to Servicer can still sit there as lead; leads stay core, and
     * that account keeps only the visits it is the effective
     * assignee of.
     */
    public static function leads(int $userId, int $leadId): bool
    {
        return $leadId > 0 && $leadId === $userId && self::isCrmUser($userId);
    }

    // -- Resolution

    public static function capabilityForModel(string $modelClass): string
    {
        $caps = self::map('modelCaps', self::MODEL_CAPS);

        if (isset($caps[$modelClass])) {
            return $caps[$modelClass];
        }

        foreach ($caps as $class => $cap) {
            if (is_subclass_of($modelClass, $class)) {
                return $cap;
            }
        }

        return self::CAP_ADMIN;
    }

    /**
     * Tier for a model-dispatched write a Servicer may make: field
     * for a model an app lists in fieldWriteModels() (the CRM's
     * service log, whose notes and files are written in the field),
     * and the model's own tier for everything else. The handler
     * that asks this still checks canActOn() on the record.
     */
    public static function capabilityForFieldPath(string $modelClass): string
    {
        foreach (self::map('fieldWriteModels', self::FIELD_WRITE_MODELS) as $class) {
            if (is_a($modelClass, $class, true)) {
                return self::CAP_FIELD;
            }
        }

        return self::capabilityForModel($modelClass);
    }

    /**
     * Trash and restore tier for a model. Financial records
     * override upward; everything else follows its access tier.
     */
    public static function deleteCapabilityForModel(string $modelClass): string
    {
        $caps = self::map('deleteCaps', self::DELETE_CAPS);

        if (isset($caps[$modelClass])) {
            return $caps[$modelClass];
        }

        foreach ($caps as $class => $cap) {
            if (is_subclass_of($modelClass, $class)) {
                return $cap;
            }
        }

        return self::capabilityForModel($modelClass);
    }

    /**
     * Tier for a model's list reads (ListHandler's partials and
     * counts). An app may open a list to a tier below the one that
     * writes it, as Books does for the chart of accounts, which a
     * Works Manager reads and a Works Admin edits; a model missing
     * from readCaps() reads at its access tier.
     */
    public static function readCapabilityForModel(string $modelClass): string
    {
        $caps = self::map('readCaps');

        if (isset($caps[$modelClass])) {
            return $caps[$modelClass];
        }

        foreach ($caps as $class => $cap) {
            if (is_subclass_of($modelClass, $class)) {
                return $cap;
            }
        }

        return self::capabilityForModel($modelClass);
    }

    public static function capabilityForHandler(string $handlerClass): string
    {
        return self::map('handlerCaps', self::HANDLER_CAPS)[$handlerClass] ?? self::CAP_ADMIN;
    }

    public static function capabilityForNavSlug(string $slug): string
    {
        return self::map('navCaps', self::NAV_CAPS)[$slug] ?? self::CAP_ADMIN;
    }

    /**
     * One merged map, built once per request: core's entries first,
     * then each installed app's $seam() (Apps::merged()). The maps
     * fail closed exactly as the consts do, since an entry an app
     * forgets is simply absent.
     *
     * @var array<string, array>
     */
    private static array $maps = [];

    private static function map(string $seam, array $core = []): array
    {
        return self::$maps[$seam] ??= Apps::merged($seam, $core);
    }

    /**
     * Whether the current account has WordPress work beyond the
     * CRM, and so should be offered the toolbar's menu handle on
     * CRM pages.
     *
     * CRM roles are additive: TeamRoleHandler adds one alongside
     * whatever WordPress role the account already holds, and drops
     * it back to the floor role if that would leave it with none.
     * So the question is simply whether anything remains once the
     * CRM roles and that floor are set aside. An account with only
     * CRM roles reaches its profile and sign-out through Account in
     * the nav instead.
     */
    public static function hasWordPressNav(): bool
    {
        $user = wp_get_current_user();

        if (!$user || !$user->ID) {
            return false;
        }

        $beyondCrm = array_diff(
            (array) $user->roles,
            array_keys(self::ROLE_LABELS),
            [self::WP_FLOOR_ROLE]
        );

        return $beyondCrm !== [];
    }

    // -- Presentation

    /**
     * Current user's tier label for the header access badge.
     * Empty for users with no CRM presence (who never see the
     * header anyway).
     */
    public static function currentTierLabel(): string
    {
        return self::tierLabelFor(get_current_user_id());
    }

    /**
     * A user's tier label by id: what the header calls the
     * signed-in person, and what a consent page or a connected-apps
     * row calls the account an AI app will act as.
     */
    public static function tierLabelFor(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }

        if (user_can($userId, 'manage_options')) {
            return 'Administrator';
        }
        if (user_can($userId, self::CAP_ADMIN)) {
            return 'Admin';
        }
        if (user_can($userId, self::CAP_TOOLS) || user_can($userId, self::CAP_FEATURES)) {
            return 'Manager';
        }
        if (user_can($userId, self::CAP_CORE)) {
            return 'User';
        }
        if (user_can($userId, self::CAP_FIELD)) {
            return 'Servicer';
        }

        return '';
    }

    /** Every tier capability, for role syncing and grants. */
    public static function allCaps(): array
    {
        return [
            self::CAP_FIELD,
            self::CAP_CORE,
            self::CAP_FEATURES,
            self::CAP_TOOLS,
            self::CAP_ADMIN,
        ];
    }
}
