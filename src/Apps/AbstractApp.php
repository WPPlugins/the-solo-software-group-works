<?php
// src/Apps/AbstractApp.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Apps;

defined('ABSPATH') || exit;

/**
 * One class per app, found by the Apps registry and read at boot:
 * the whole of what an app contributes to the platform, as the
 * constants and the seam methods ARCHITECTURE.md's seam table
 * lists. The precedent is the abstract bases with declared statics
 * the tree already has (AbstractAjaxHandler::actions(),
 * AbstractTable::MODULE, AbstractTask::hook()).
 *
 * Every method returns constants and class-strings, never the
 * result of a WordPress call made at load time, because
 * bin/prefix-gate.php loads the apps without WordPress to compile
 * every template. A method may call WordPress when it runs (a
 * checklist row reads a setting); it may not need WordPress to be
 * declared. A class-string never autoloads, and the core consumer
 * checks class_exists() before it uses one, so the free build can
 * strip a class and the list still holds.
 *
 * Each seam returns [] ('' or null where the shape is a scalar)
 * here. An app overrides the ones it has something for; the core
 * consumer reads its own entries plus Apps::merged('<method>').
 */
abstract class AbstractApp
{
    public const SLUG         = '';
    public const LABEL        = '';
    /** An assets/images/icons/ name, drawn with x-tssg.icon. */
    public const ICON         = '';
    /** One line for the app grid. */
    public const PITCH        = '';
    /**
     * The license feature covering the whole app; '' when every
     * license carries it. The grid draws the app locked when the
     * build carries the feature and the license does not.
     */
    public const FEATURE      = '';
    /** The app repo's version; the System report and the grid only. */
    public const VERSION      = '';
    /** AbstractTable::MODULE for the app's tables: 'crm', 'af'. */
    public const TABLE_MODULE = '';
    /** Slugs of the apps this one needs installed (ARCHITECTURE.md, Dependency). */
    public const REQUIRES     = [];
    /** The per-user grant that admits a person to the app (ROLES.md). */
    public const GRANT        = '';
    /** The app's PSR-4 namespace with its trailing separator. */
    public const NAMESPACE    = '';
    /**
     * True when the app's record attachments are staff papers that
     * never reach a client: core's file actions then refuse a person
     * who may not enter the app, and the file stream serves its files
     * to a signed-in person who may, and to no token holder besides
     * (Access::mayReachFiles(), FileStreamController).
     */
    public const STAFF_FILES  = false;
    /**
     * One line for the card that offers the app's setup to a Works
     * Admin on the dashboard (x-tssg.app-setup-offer); '' for an app
     * with no wizard.
     */
    public const SETUP_LINE   = '';

    // -- Location

    /**
     * The app's root with a trailing slash, from the class file:
     * apps/<slug>/src/<Slug>App.php sits one level under it.
     * Nothing at runtime reads apps.lock.
     */
    final public static function dir(): string
    {
        return dirname((new \ReflectionClass(static::class))->getFileName(), 2) . '/';
    }

    /** The app's root as a URL, under the plugin's. */
    final public static function url(): string
    {
        return TSSG_WORKS_PLUGIN_URL . 'apps/' . static::SLUG . '/';
    }

    /**
     * The app as prose names it: Works CRM, Works Books
     * (GLOSSARY.md). The grid and the bar show LABEL alone, under
     * the brand; prose reads the suite's short name in front of it.
     */
    final public static function displayName(): string
    {
        return 'Works ' . static::LABEL;
    }

    // -- Pages and navigation

    /** @return list<class-string> admin controllers AdminMenu registers through page(), each answering register() and pageSlug() */
    public static function pages(): array
    {
        return [];
    }

    /** @return list<array{slug: string, label: string, icon: string, color: string, order: int, section: string}> header entries, placed for this app */
    public static function nav(): array
    {
        return [];
    }

    /** @return array<string, string> page slug => title icon name */
    public static function titleIcons(): array
    {
        return [];
    }

    /** @return array<string, string> model class => icon name, where the model's family icon is not the right one */
    public static function modelIcons(): array
    {
        return [];
    }

    /** @return array<string, array{0: string, 1: class-string, 2: string}> page slug => [feature, controller, capability], the locked page the free build's Pro page lists */
    public static function lockedPages(): array
    {
        return [];
    }

    // -- Access

    /** @return array<string, string> nav slug => Access::CAP_* */
    public static function navCaps(): array
    {
        return [];
    }

    /** @return array<string, string> model class => Access::CAP_* */
    public static function modelCaps(): array
    {
        return [];
    }

    /** @return array<string, string> model class => Access::CAP_* for deleting it */
    public static function deleteCaps(): array
    {
        return [];
    }

    /** @return array<string, string> model class => Access::CAP_* for reading it through ListHandler; a model missing here reads at modelCaps() */
    public static function readCaps(): array
    {
        return [];
    }

    /** @return array<string, string> handler class => Access::CAP_* */
    public static function handlerCaps(): array
    {
        return [];
    }

    /** @return array<string, array{tier: string, class: string, title: string, line: string}> feature key => its tier, the class whose presence carries it, its title and its one line */
    public static function features(): array
    {
        return [];
    }

    /** @return list<class-string> models whose field path a Servicer may write (Access::capabilityForFieldPath()) */
    public static function fieldWriteModels(): array
    {
        return [];
    }

    // -- Registration

    /** @return list<class-string> AJAX handlers, admin and public */
    public static function handlers(): array
    {
        return [];
    }

    /** @return array<string, string> AJAX action => nonce action, still intersected with the registered actions */
    public static function nonces(): array
    {
        return [];
    }

    /** @return list<class-string> scheduler tasks */
    public static function tasks(): array
    {
        return [];
    }

    /** @return array<string, string> task class => the feature that gates it */
    public static function taskFeatures(): array
    {
        return [];
    }

    /** @return list<class-string> public controllers and webhook handlers (PublicRoutes) */
    public static function routes(): array
    {
        return [];
    }

    /** @return list<class-string> shortcode classes with a static register() */
    public static function shortcodes(): array
    {
        return [];
    }

    /** @return array<string, list<string>> event class or legacy hook name => 'Class::method' callables (EVENTS.md) */
    public static function listeners(): array
    {
        return [];
    }

    // -- Assets

    /** @return list<string> page slugs that take the list stack beside the list controllers' own */
    public static function listPages(): array
    {
        return [];
    }

    /** @return list<string> page slugs that take the log view stack */
    public static function logViewPages(): array
    {
        return [];
    }

    /** The app's own asset router, called by Enqueue::admin() for a page the app owns. */
    public static function enqueue(string $page, bool $isList): void
    {
    }

    /** @return list<string> icon names shipped under the app's assets/images/icons/ */
    public static function icons(): array
    {
        return [];
    }

    // -- Settings, dashboard, wizard

    /** @return array<string, array{label: string, view: string, cap: string, feature: string}> settings tab key => its tab */
    public static function settingsTabs(): array
    {
        return [];
    }

    /** The data a settings tab's panel renders with. */
    public static function settingsTabData(string $key): array
    {
        return [];
    }

    /** @return array<string, string> setting key => validator the autosave handler runs for it ('Class::method', taking the key and the posted value and returning ?ValidationError; '' for none); the sanitizer follows the key's shape */
    public static function settingKeys(): array
    {
        return [];
    }

    /**
     * The settings the app holds fixed, which may be another app's or
     * core's: setting key => 'Class::method', a callable string that
     * takes the key and answers the sentence a person reads in the
     * field's place, or null while the setting is free. Books holds
     * the home currency once its setup is finished. The settings save
     * refuses a held key with that sentence (Settings::heldBy()), and
     * a field drawn with it shows the value and the sentence.
     *
     * @return array<string, string>
     */
    public static function heldSettings(): array
    {
        return [];
    }

    /** @return list<array{label: string, tiles: list<array>}> dashboard tile groups, built with DashboardController::tile() */
    public static function dashboardTiles(): array
    {
        return [];
    }

    /**
     * The app's dashboard panels, each built with
     * DashboardController::panel(), in the order the app sets as
     * its default; DashboardController::calendar() places core's
     * calendar widget among them, and it is first where the app
     * does not. The person may keep an order of their own
     * (DashboardLayout), so a key never changes once shipped.
     *
     * @return list<array{key: string, label: string, view: string, pinned: bool}>
     */
    public static function dashboardPanels(): array
    {
        return [];
    }

    /** @return ?class-string the app's first-entry setup wizard controller */
    public static function setupWizard(): ?string
    {
        return null;
    }

    /**
     * The settings key that records the setup wizard as completed.
     * While it is unset a page the app alone owns sends a Works Admin
     * into the wizard and anyone else to the dashboard
     * (SetupRedirect; APPS.md, Wizards).
     */
    public static function setupCompletedKey(): string
    {
        return '';
    }

    /**
     * The messages the app sends to a client on its own, for the
     * wizard's Automatic messages card (INSTALL_WIZARD.md): the
     * label, when it goes out, and the setting that switches it off,
     * '' when only the notifier's own switch does.
     *
     * @return list<array{label: string, when: string, setting: string}>
     */
    public static function automaticSends(): array
    {
        return [];
    }

    /** @return list<class-string<\TSSG\Works\Reports\AbstractReport>> */
    public static function reports(): array
    {
        return [];
    }

    // -- The assistant

    /** @return list<class-string> AI tools and actions */
    public static function aiTools(): array
    {
        return [];
    }

    /** @return list<class-string> AI entity specs */
    public static function aiSpecs(): array
    {
        return [];
    }

    /** @return array<string, array{title: string, keywords: list<string>, body: string}> guide id => guide */
    public static function aiGuides(): array
    {
        return [];
    }

    /** @return array<string, string> tool class => the entity it mutates */
    public static function aiMutates(): array
    {
        return [];
    }

    /** One paragraph on the app for the system prompt when the app is active. */
    public static function aiIdentity(): string
    {
        return '';
    }

    // -- Messaging

    /** @return array<string, array> merge tag group => its tags, in the shape MergeTags::all() returns */
    public static function mergeTagGroups(): array
    {
        return [];
    }

    /** @return array<string, list<string>> notifier category => the groups it may use */
    public static function mergeTagContexts(): array
    {
        return [];
    }

    /** The merge tag values the app's records contribute to a message context. */
    public static function mergeTagContext(array $objects, string $channel): array
    {
        return [];
    }

    /** Sample values for a test send, covering every tag the app registers and every tag of sentTags(). */
    public static function sampleContext(string $channel): array
    {
        return [];
    }

    /** @return list<string> the tags the app's own sends fill at dispatch that no group offers (a skipped visit's reason): known to the editor's warning, never offered in the picker */
    public static function sentTags(): array
    {
        return [];
    }

    /** An image to attach to a text built from these objects (the CRM's servicer photo on a visit notice), or null. */
    public static function mmsMediaUrl(array $objects): ?string
    {
        return null;
    }

    /** @return array<string, array> stock notifier slug => meta in StockMessages' shape, with 'file' (the content file base) and 'audience' ('internal' to staff, 'external' to a client); core adds 'app' */
    public static function stockNotifiers(): array
    {
        return [];
    }

    /**
     * The app's kinds of send (MAIL.md, Part 25, One way to send): a
     * campaign, a testimonial or survey request. Every send walks the
     * same box, picker, steps and confirm, and SendHandler asks the
     * app's grant as every handler does (Sending\Sends, read app by
     * app as Mail\Parties reads its sources).
     *
     * @return list<class-string<\TSSG\Works\Sending\SendKind>>
     */
    public static function sends(): array
    {
        return [];
    }

    /**
     * The people the app's picked lists are drawn from, by the key
     * each answers: the CRM's clients for a campaign or Mail's bulk
     * send (Sending\Sends).
     *
     * @return list<class-string<\TSSG\Works\Contracts\SendAudience>>
     */
    public static function sendAudiences(): array
    {
        return [];
    }

    // -- Import and export

    /** @return array<string, class-string> export dataset id => the exporter that streams it (stream(dataset, format, params), and preflight(dataset, params) where the dataset has one) */
    public static function exportPresets(): array
    {
        return [];
    }

    /** @return array<string, class-string<\TSSG\Works\ImportExport\Importer>> import dataset id => importer */
    public static function importers(): array
    {
        return [];
    }

    /**
     * The cards the app hands the Move from QuickBooks page (MOVE.md):
     * one per list it brings in, drawn in each card's own order()
     * whichever app it is of. A card that reads rows is listed in
     * importers() as well, under its importerId().
     *
     * @return list<class-string<\TSSG\Works\ImportExport\Move\AbstractMoveCard>>
     */
    public static function moveCards(): array
    {
        return [];
    }

    /**
     * Views the app adds under the result of a move card that is not
     * its own (MOVE.md, A card's own panel), by the card's source and
     * list. Each is drawn after the card's own result, through
     * @includeIf, with the run's $token and the card's $list: Books
     * offers an income account for the items the CRM's card brought
     * in. A view that has nothing to say draws nothing.
     *
     * @return list<string>
     */
    public static function moveResultPanels(string $source, string $list): array
    {
        return [];
    }

    // -- Data

    /** @return list<class-string<\TSSG\Works\Database\Tables\AbstractTable>> table classes in foreign-key order */
    public static function tables(): array
    {
        return [];
    }

    /** @return list<class-string> seeders with a static seed(), run after the tables */
    public static function seeders(): array
    {
        return [];
    }

    /**
     * What the app holds about a person, answered to WordPress's
     * Export Personal Data and Erase Personal Data tools after core's
     * own sources (Privacy\PrivacyTools).
     *
     * @return list<class-string<\TSSG\Works\Privacy\PersonalData>>
     */
    public static function privacySources(): array
    {
        return [];
    }

    /**
     * Who the app knows at an email address: the CRM's clients, their
     * contacts and client drafts. Mail asks each source whose an
     * arriving email's address is and who to offer in To, after
     * core's own answer for the team (Mail\Parties).
     *
     * @return list<class-string<\TSSG\Works\Contracts\MailParties>>
     */
    public static function mailParties(): array
    {
        return [];
    }

    /**
     * The app's records an email can be about, by type: a proposal,
     * an invoice, a job. Mail files a conversation on such a record
     * and on its client, a record's Conversation panel lists what was
     * filed there, and Send Email on a record names it (Mail\Filing,
     * which reads each type with the app that named it). client is a
     * 'Class::method' that answers the client id of a record, or
     * null; also, where a conversation about the record is filed on
     * more, one that answers those records (a meeting's job).
     *
     * logged names the notifiers, by slug, whose sends the record's
     * own Activity already lists (an invoice's Sent): the Conversation
     * panel leaves those sends out, since the record says them once
     * already, and lists every other send (MAIL.md, decision 212).
     *
     * @return array<string, array{label: string, model: class-string<\TSSG\Works\Model\AbstractModel>, client: string, also?: string, search?: string, logged?: list<string>}> client answers ?int, also list<array{model: class-string, id: int}>
     */
    public static function mailRecords(): array
    {
        return [];
    }

    /**
     * What a person can do with a conversation for the app: Save as
     * lead, Add to job. Core draws the actions a conversation offers
     * in its Actions and on an address-book person's page, and runs
     * them through MailActionHandler, which asks the app's grant as
     * every handler does (Mail\Seams::actions()).
     *
     * @return list<class-string<\TSSG\Works\Mail\Actions\ThreadAction>>
     */
    public static function mailActions(): array
    {
        return [];
    }

    /**
     * Views the client card beside a conversation draws, by the kind
     * of party the conversation is with (Mail\Parties' kinds). Each is
     * drawn through @includeIf and given $party, Parties' answer for
     * the address, and $thread (Mail\Seams::panels()).
     *
     * @return array<string, list<string>>
     */
    public static function mailPanels(): array
    {
        return [];
    }

    /**
     * Mail the app takes for itself, by key: each email that arrives
     * in a mailbox marked with the key is handed to the class, and
     * what it takes need not show in the Inbox (Mail\MailSync, the
     * mailbox's consumer column, Mail\Seams::consumers()). A key is
     * the app's slug, a dot and a word, at most 40 characters:
     * 'af.receipts'.
     *
     * @return array<string, class-string<\TSSG\Works\Contracts\MailConsumer>>
     */
    public static function mailConsumers(): array
    {
        return [];
    }

    /**
     * Upgrade steps for what dbDelta cannot express, version =>
     * list of 'Class::method' strings naming public static methods,
     * each idempotent. UpgradeRunner runs them after core's own for
     * the same version; one that needs a class the free build lacks
     * owes itself with UpgradeRunner::owe(__METHOD__) and settles
     * with settle() once it has run to the end.
     *
     * @return array<string, list<string>>
     */
    public static function upgradeSteps(): array
    {
        return [];
    }

    /**
     * Settle the work the app's requests had to owe (the CRM's
     * visit work while the catch-up was pending, behind a busy lock
     * or past a bulk restore's budget): the number of records
     * settled. UpgradeRunner::run() calls it after the steps and
     * before the stamps with no deadline, where a throw fails the
     * pass; the tick calls it through UpgradeRunner::drainOwed()
     * within $deadline and leaves what throws for the next tick.
     * Both hold the pass's lock. With nothing owed it costs one
     * option read.
     */
    public static function settleOwed(?float $deadline): int
    {
        return 0;
    }

    /**
     * Converge the app's per-user records after a role change, in
     * slices: the cursor to resume from, or null when the user is
     * settled. RoleInstaller::settleUser() drives it.
     */
    public static function settleRoleChange(int $userId, float $deadline, ?array $cursor, bool $resumed): ?array
    {
        return null;
    }

    // -- Records and the calendar

    /** @return array<string, array{label: string, model: string, listSlug: string}> related record type => its row */
    public static function relatedRecordTypes(): array
    {
        return [];
    }

    /** @return list<string> sidebar panel views the app adds to another app's edit page */
    public static function sidebarPanels(string $editSlug): array
    {
        return [];
    }

    /**
     * The calendar kinds the app declares, kind => everything the
     * engine reads per kind: label; plural (the Show menu's switch,
     * lower-cased its layer key and preference); feature (the
     * license feature that shows the kind, '' for none); subject
     * (the class that declares the entries); dates (the columns
     * the daily re-declare reads); span (whether the two dates are
     * the first and last of one row); capability (who may see the
     * kind); parentCascade and parentSetNull (the entry columns
     * whose parent's hard delete takes the subject with it, or
     * leaves it with the key NULL); jobColumn (the subject table's
     * job id column, '' for none); fallbackTitle (a row whose
     * subject cannot be read); personLabel (who the detail sheet
     * names); statuses (status => label as the calendar words
     * them). The detail sheet's body is the kind's own partial,
     * admin.modules.calendar.partials.detail-<kind>, in the app's
     * template root.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function calendarKinds(): array
    {
        return [];
    }

    // -- Logs and links

    /** @return array<string, array> logs hub tab key => its tab config */
    public static function logTabs(): array
    {
        return [];
    }

    /** @return list<string> row template views ListHandler may render */
    public static function rowTemplates(): array
    {
        return [];
    }

    /**
     * The app's scoped activity logs, each an ActivityLog subclass,
     * => the exact loggable classes its rows carry; ActivityLog::repo()
     * reads it, and the match is by whole class name.
     *
     * @return array<class-string, list<class-string>>
     */
    public static function activityScopes(): array
    {
        return [];
    }

    /** @return list<string> page slugs that link into the activity view, which its Back link may return to */
    public static function activityReturnSlugs(): array
    {
        return [];
    }

    /** @return list<class-string> models whose activity region the refresh handler may rebuild */
    public static function activityRefreshModels(): array
    {
        return [];
    }

    /**
     * The short record routes, slug => row: model (the class the id
     * is resolved through, a shared-table parent for a subtype),
     * match (the class a record is matched by when a link is built
     * for it; a subclass's row goes before its parent's), and for a
     * page that opens at the field tier, field (true) and feature
     * (the one whose absence sends a field-only account to the
     * dashboard instead).
     *
     * @return array<string, array{model: class-string, match: class-string, field?: bool, feature?: string}>
     */
    public static function goRecords(): array
    {
        return [];
    }

    /** @return array<string, string> short-link list slug => page slug */
    public static function goLists(): array
    {
        return [];
    }

    /** @return array<string, string> short-link fallbacks, record slug => page slug */
    public static function goFallbacks(): array
    {
        return [];
    }

    /** @return array<string, string> omni results root entity => the list slug its Back link opens */
    public static function omniLists(): array
    {
        return [];
    }

    /**
     * The MCP link policy's slug maps: params (a staged action's
     * parameter => the record slug its proposal opens, in the order
     * they are tried) and entities (an entity name as update_record
     * takes it => its slug).
     *
     * @return array{params?: array<string, string>, entities?: array<string, string>}
     */
    public static function mcpLinkSlugs(): array
    {
        return [];
    }

    /** @return list<string> dismissible notice keys */
    public static function dismissibles(): array
    {
        return [];
    }

    /** @return list<array{key: string, label: string, complete: bool, url: string}> setup checklist rows */
    public static function setupChecklist(): array
    {
        return [];
    }

    // -- Public surface and cross-app reach

    /** @return list<class-string> REST controllers under tssg-works/v1; [] at 2.0.0 (API.md) */
    public static function restRoutes(): array
    {
        return [];
    }

    /** @return list<class-string> domain events offered to outbound subscriptions; [] at 2.0.0 (EVENTS.md) */
    public static function webhookEvents(): array
    {
        return [];
    }

    /** @return array<class-string, class-string> contract interface => the app's implementation (src/Contracts/) */
    public static function provides(): array
    {
        return [];
    }
}
