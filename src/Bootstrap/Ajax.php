<?php
// src/Bootstrap/Ajax.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Handlers\AIConfirmHandler;
use TSSG\Works\Handlers\AIPromptHandler;
use TSSG\Works\Handlers\AIUndoHandler;
use TSSG\Works\Handlers\ActivityRefreshHandler;
use TSSG\Works\Handlers\AiConnectionTestHandler;
use TSSG\Works\Handlers\AiConnectorAdminHandler;
use TSSG\Works\Handlers\AiConnectorHandler;
use TSSG\Works\Handlers\AiUsageRefreshHandler;
use TSSG\Works\Handlers\AppSetupHandler;
use TSSG\Works\Handlers\BugReportHandler;
use TSSG\Works\Handlers\BulkResendHandler;
use TSSG\Works\Handlers\CalendarHandler;
use TSSG\Works\Handlers\CorrespondenceHandler;
use TSSG\Works\Handlers\CronActionHandler;
use TSSG\Works\Handlers\DashboardHandler;
use TSSG\Works\Handlers\DismissHandler;
use TSSG\Works\Handlers\EmailEditorHandler;
use TSSG\Works\Handlers\ExportStreamHandler;
use TSSG\Works\Handlers\FileActionHandler;
use TSSG\Works\Handlers\FileUploadHandler;
use TSSG\Works\Handlers\ImportHandler;
use TSSG\Works\Handlers\InstallWizardHandler;
use TSSG\Works\Handlers\LicenseHandler;
use TSSG\Works\Handlers\ListHandler;
use TSSG\Works\Handlers\MailAttachmentHandler;
use TSSG\Works\Handlers\MailCheckupFixHandler;
use TSSG\Works\Handlers\MailCheckupHandler;
use TSSG\Works\Handlers\MailActionHandler;
use TSSG\Works\Handlers\MailComposeHandler;
use TSSG\Works\Handlers\MailExportHandler;
use TSSG\Works\Handlers\MailHandler;
use TSSG\Works\Handlers\MailHostHandler;
use TSSG\Works\Handlers\MailPrefsHandler;
use TSSG\Works\Handlers\MailSetupHandler;
use TSSG\Works\Handlers\MailboxHandler;
use TSSG\Works\Handlers\MailReadingHandler;
use TSSG\Works\Handlers\ManagedAiConsentHandler;
use TSSG\Works\Handlers\ModelSaveHandler;
use TSSG\Works\Handlers\MoveHandler;
use TSSG\Works\Handlers\MoveLayoutHandler;
use TSSG\Works\Handlers\NotifierPromotionalAckHandler;
use TSSG\Works\Handlers\OmniRefreshHandler;
use TSSG\Works\Handlers\QueueCancelHandler;
use TSSG\Works\Handlers\ReauthHandler;
use TSSG\Works\Handlers\MailAssistHandler;
use TSSG\Works\Handlers\ReportExplainHandler;
use TSSG\Works\Handlers\ResetToDefaultHandler;
use TSSG\Works\Handlers\SendHandler;
use TSSG\Works\Handlers\SendNotifierHandler;
use TSSG\Works\Handlers\SettingsSaveHandler;
use TSSG\Works\Handlers\SmsAttestationHandler;
use TSSG\Works\Handlers\StaffOptinHandler;
use TSSG\Works\Handlers\TeamRoleHandler;
use TSSG\Works\Handlers\TestSendHandler;
use TSSG\Works\Handlers\TwilioVerifyHandler;
use TSSG\Works\Handlers\UpdateHandler;
use TSSG\Works\Handlers\UserSettingsSaveHandler;
use TSSG\Works\Handlers\ZipLookupHandler;

/**
 * Registers every admin AJAX handler. Core's handlers are the
 * literal list below; each installed app's handlers() follow them
 * (Apps::merged()), and the nonce map GlobalAssets mints is
 * intersected with the actions the registered handlers declare.
 */
final class Ajax
{
    /**
     * Core's AJAX handlers, in registration order. A handler the build
     * does not carry is skipped: the free build omits each paid
     * module's handlers and leans on that skip, while the paid build
     * has every class and registers exactly this list. Class
     * constants never autoload, so naming a stripped class here is
     * safe.
     *
     * @var array<int, class-string>
     */
    private const HANDLERS = [
        // Save-flow handlers (AbstractAjaxHandler + HandlesSaveSequence)
        ModelSaveHandler::class,
        SettingsSaveHandler::class,
        UserSettingsSaveHandler::class,
        // File handlers
        FileUploadHandler::class,
        FileActionHandler::class,
        // List handler (standalone, per-action nonces)
        ListHandler::class,
        // Utility handlers
        ZipLookupHandler::class,
        DismissHandler::class,
        // Bug reporting (global support modal)
        BugReportHandler::class,
        // The password asked for again (the global prompt)
        ReauthHandler::class,
        // AI assistant
        AIPromptHandler::class,
        AIUndoHandler::class,
        AIConfirmHandler::class,
        // AI app connections (paid; absent from the free build)
        AiConnectorHandler::class,
        AiConnectorAdminHandler::class,
        // Calendar
        CalendarHandler::class,
        // Dashboard: the person's order for its panels
        DashboardHandler::class,
        // Messaging handlers
        SendNotifierHandler::class,
        // One way to send: the box, the picker, the steps, the confirm
        SendHandler::class,
        TestSendHandler::class,
        EmailEditorHandler::class,
        ResetToDefaultHandler::class,
        BulkResendHandler::class,
        QueueCancelHandler::class,
        ActivityRefreshHandler::class,
        // A record's Conversation panel, redrawn after an email leaves
        CorrespondenceHandler::class,
        // Settings
        TwilioVerifyHandler::class,
        CronActionHandler::class,
        InstallWizardHandler::class,
        AppSetupHandler::class,
        MailSetupHandler::class,
        MailboxHandler::class,
        // The email a person writes and sends
        MailComposeHandler::class,
        // Create at the host, reading's Try again and the checkup's
        // presses (paid; absent from the free build)
        MailHostHandler::class,
        MailReadingHandler::class,
        MailAttachmentHandler::class,
        MailCheckupFixHandler::class,
        MailCheckupHandler::class,
        // The Mail page: its list, a conversation and its presses, and
        // the person's view and notice (paid; absent from the free build)
        MailHandler::class,
        MailPrefsHandler::class,
        // The actions on a conversation, core's and the apps' (paid)
        MailActionHandler::class,
        // Export, the iPhone profile and the change-host assistant's
        // test (paid; held by no license)
        MailExportHandler::class,
        TeamRoleHandler::class,
        LicenseHandler::class,
        UpdateHandler::class,
        AiConnectionTestHandler::class,
        AiUsageRefreshHandler::class,
        ManagedAiConsentHandler::class,
        SmsAttestationHandler::class,
        NotifierPromotionalAckHandler::class,
        StaffOptinHandler::class,
        OmniRefreshHandler::class,
        // Import / export: the engine; each app brings its datasets
        ImportHandler::class,
        ExportStreamHandler::class,
        // The move from another product: the page's engine; each
        // app brings its cards. Reading a file with AI is paid and
        // absent from the free build
        MoveHandler::class,
        MoveLayoutHandler::class,
        // Reports: Explain (paid; absent from the free build)
        ReportExplainHandler::class,
        // Mail's AI presses (paid; absent from the free build)
        MailAssistHandler::class,
    ];

    /**
     * Every wp_ajax action a handler this build carries registers,
     * which is what the nonce map may mint for.
     *
     * @return string[]
     */
    public static function registeredActions(): array
    {
        $actions = [];

        foreach (self::handlers() as $handler) {
            if (class_exists($handler)) {
                $actions = array_merge($actions, $handler::registeredActions());
            }
        }

        return $actions;
    }

    public static function register(): void
    {
        foreach (self::handlers() as $handler) {
            if (class_exists($handler)) {
                $handler::register();
            }
        }
    }

    /** @return list<class-string> core's handlers, then each installed app's */
    private static function handlers(): array
    {
        return Apps::merged('handlers', self::HANDLERS);
    }
}
