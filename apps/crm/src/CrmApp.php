<?php
// src/CrmApp.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\AbstractApp;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\BillingSource;
use TSSG\Works\Contracts\Items;
use TSSG\Works\Contracts\Party;
use TSSG\Works\Contracts\Recipient;
use TSSG\Works\Controllers\Admin\DashboardController;
use TSSG\Works\Controllers\Admin\MailController;
use TSSG\Works\Crm\Database\CampaignSeeder;
use TSSG\Works\Crm\Database\PromoCodeSeeder;
use TSSG\Works\Crm\Database\SurveySeeder;
use TSSG\Works\Crm\Database\Tables as T;
use TSSG\Works\Events\Mail\MailBounced;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings as CoreSettings;

/**
 * Works CRM, the first app of the suite: everything the CRM
 * registers with the platform, seam by seam (CRM_V2.md, section 3).
 * Each method is one of the closed lists core used to hold, moved
 * behind the seam ARCHITECTURE.md names for it; core reads them
 * through Apps::merged() and still checks class_exists() before it
 * uses a class-string, so the free build strips a class and the
 * list holds. Names are written relative to this namespace
 * (Handlers\X, Model\X), so the lists read as the CRM's own.
 * Nothing here calls WordPress at load time.
 */
final class CrmApp extends AbstractApp
{
    public const SLUG         = 'crm';
    public const LABEL        = 'CRM';
    public const ICON         = 'client';
    public const PITCH        = 'Clients, proposals, jobs and invoices, with the messages between them.';
    public const VERSION      = '3.1.1';
    public const TABLE_MODULE = 'crm';
    public const REQUIRES     = [];
    public const GRANT        = 'tssg_works_app_crm';
    public const NAMESPACE    = 'TSSG\\Works\\Crm\\';

    // -- Assets

    /**
     * The CRM's assets for a page, after core's own stack: the
     * visit layer on the calendar and the dashboard's widget, the
     * module extras of a list page, the credit note view, and the
     * module stylesheets and scripts of an edit page (between
     * core's edit stack and its footer).
     */
    public static function enqueue(string $page, bool $isList): void
    {
        if ($page === 'tssg-works' || $page === 'tssg-calendar') {
            Bootstrap\Enqueue\CalendarAssets::load();
        } elseif ($isList) {
            Bootstrap\Enqueue\ListAssets::load($page);
        } elseif ($page === 'tssg-credit-note-view') {
            Bootstrap\Enqueue\EditAssets::creditNoteView();
        } elseif ($page === Move::PAGE) {
            Bootstrap\Enqueue\EditAssets::move();
        } elseif (class_exists(MailController::class) && $page === MailController::SLUG) {
            Bootstrap\Enqueue\EditAssets::mail();
        } else {
            Bootstrap\Enqueue\EditAssets::load($page);
        }
    }

    /** The CRM's list-type pages whose slug does not end in -list. */
    public static function listPages(): array
    {
        return [
            'tssg-proposal-activity',
            'tssg-client-activity',
            'tssg-job-activity',
            'tssg-invoice-activity',
            'tssg-testimonial-activity',
            'tssg-survey-activity',
            'tssg-invoice-receipts',
            'tssg-invoice-credit-notes',
        ];
    }

    /** The credit note detail is a read-only view, not an edit page. */
    public static function logViewPages(): array
    {
        return ['tssg-credit-note-view'];
    }

    // -- The assistant

    /**
     * The CRM's tools, in the order core registered them: the
     * context lookups, the reviewable creates, sub-record edits,
     * duplicates, conversions, recurring controls and state
     * changes, then the committed sends, money movement, meetings,
     * visits and complete-and-notify actions (CRM_V2.md, 3.11).
     */
    public static function aiTools(): array
    {
        return [
            AI\Tools\Context\FindClientByNameTool::class,
            AI\Tools\Context\FindPresetByNameTool::class,
            AI\Tools\Context\FindItemByNameTool::class,
            AI\Tools\Context\FindServiceForClientTool::class,
            AI\Tools\Context\ListJobOpenItemsTool::class,
            AI\Tools\Context\ListMyOpenVisitsTool::class,
            AI\Tools\Reviewable\CreateClientAction::class,
            AI\Tools\Reviewable\AddContactAction::class,
            AI\Tools\Reviewable\CreateProposalAction::class,
            AI\Tools\Reviewable\CreateJobAction::class,
            AI\Tools\Reviewable\CreateInvoiceAction::class,
            AI\Tools\Reviewable\CreateTaskAction::class,
            AI\Tools\Reviewable\CreateServiceLogAction::class,
            AI\Tools\Reviewable\CreatePresetAction::class,
            AI\Tools\Reviewable\CreateItemAction::class,
            AI\Tools\Reviewable\CreatePromoCodeAction::class,
            AI\Tools\Reviewable\CreateCampaignDraftAction::class,
            AI\Tools\Reviewable\CreateSurveyDraftAction::class,
            AI\Tools\Reviewable\CreateInvoiceLineItemAction::class,
            AI\Tools\Reviewable\CreateProposalLineItemAction::class,
            AI\Tools\Reviewable\CreatePresetLineItemAction::class,
            AI\Tools\Reviewable\CreateSurveyQuestionAction::class,
            AI\Tools\Reviewable\RemoveSubRecordAction::class,
            AI\Tools\Reviewable\SetAddressAction::class,
            AI\Tools\Reviewable\SetCampaignPromoCodeAction::class,
            AI\Tools\Reviewable\TestSendCampaignAction::class,
            AI\Tools\Reviewable\DuplicateInvoiceAction::class,
            AI\Tools\Reviewable\DuplicateProposalAction::class,
            AI\Tools\Reviewable\ConvertProposalAction::class,
            AI\Tools\Reviewable\ConvertProposalTypeAction::class,
            AI\Tools\Reviewable\SkipNextRecurringInvoiceAction::class,
            AI\Tools\Reviewable\PauseRecurringInvoiceAction::class,
            AI\Tools\Reviewable\ResumeRecurringInvoiceAction::class,
            AI\Tools\Reviewable\CompleteServiceLogAction::class,
            AI\Tools\Reviewable\CompleteTaskAction::class,
            AI\Tools\Reviewable\DeactivatePromoCodeAction::class,
            AI\Tools\Committed\SendInvoiceAction::class,
            AI\Tools\Committed\SendProposalAction::class,
            AI\Tools\Committed\SendCampaignAction::class,
            AI\Tools\Committed\RecordPaymentAction::class,
            AI\Tools\Committed\RequestTestimonialAction::class,
            AI\Tools\Committed\RequestSurveyAction::class,
            AI\Tools\Committed\SendClientOnboardingAction::class,
            AI\Tools\Committed\ActivatePromoCodeAction::class,
            AI\Tools\Committed\CreateMeetingAction::class,
            AI\Tools\Committed\CancelMeetingAction::class,
            AI\Tools\Committed\RescheduleMeetingAction::class,
            AI\Tools\Committed\SkipServiceVisitAction::class,
            AI\Tools\Committed\RescheduleServiceVisitAction::class,
            AI\Tools\Committed\RenewServiceAction::class,
            AI\Tools\Committed\CompleteAndNotifyServiceLogAction::class,
            AI\Tools\Committed\CompleteAndNotifyTaskAction::class,
        ];
    }

    public static function aiSpecs(): array
    {
        return [
            AI\Specs\ClientAiSpec::class,
            AI\Specs\ContactAiSpec::class,
            AI\Specs\InvoiceAiSpec::class,
            AI\Specs\ProposalAiSpec::class,
            AI\Specs\JobAiSpec::class,
            AI\Specs\ServiceAiSpec::class,
            AI\Specs\ServiceVisitAiSpec::class,
            AI\Specs\ServiceLogAiSpec::class,
            AI\Specs\TaskAiSpec::class,
            AI\Specs\MeetingAiSpec::class,
            AI\Specs\PaymentAiSpec::class,
            AI\Specs\CreditNoteAiSpec::class,
            AI\Specs\TestimonialAiSpec::class,
            AI\Specs\SurveyResponseAiSpec::class,
            AI\Specs\SurveyAiSpec::class,
            AI\Specs\SurveyQuestionAiSpec::class,
            AI\Specs\CampaignAiSpec::class,
            AI\Specs\PromoCodeAiSpec::class,
            AI\Specs\PresetAiSpec::class,
            AI\Specs\ItemAiSpec::class,
            AI\Specs\InvoiceLineItemAiSpec::class,
            AI\Specs\ProposalLineItemAiSpec::class,
            AI\Specs\PresetLineItemAiSpec::class,
        ];
    }

    public static function aiGuides(): array
    {
        return AI\CrmAiGuides::GUIDES;
    }

    /**
     * Tool name => the entity whose record it changes, for the
     * tools that act on one existing record (AIToolRegistry).
     */
    public static function aiMutates(): array
    {
        return [
            'complete_task'                    => 'tasks',
            'complete_and_notify_task'         => 'tasks',
            'complete_service_log'             => 'service_logs',
            'complete_and_notify_service_log'  => 'service_logs',
            'record_payment'                   => 'invoices',
            'send_invoice'                     => 'invoices',
            'send_proposal'                    => 'proposals',
            'pause_recurring_invoice'          => 'invoices',
            'resume_recurring_invoice'         => 'invoices',
            'skip_next_recurring_invoice'      => 'invoices',
            'skip_service_visit'               => 'service_visits',
            'reschedule_service_visit'         => 'service_visits',
            'cancel_meeting'                   => 'meetings',
            'reschedule_meeting'               => 'meetings',
            'renew_service_contract'           => 'services',
            'send_client_onboarding'           => 'clients',
            'activate_promo_code'              => 'promo_codes',
            'deactivate_promo_code'            => 'promo_codes',
            'create_invoice_line_item'         => 'invoices',
            'create_proposal_line_item'        => 'proposals',
            'create_preset_line_item'          => 'presets',
            'create_survey_question'           => 'surveys',
            'set_address'                      => 'clients',
            'send_campaign'                    => 'campaigns',
        ];
    }

    public static function aiIdentity(): string
    {
        return 'You are working in ' . self::displayName() . ', the client app: clients, proposals, jobs, invoices, meetings, campaigns, surveys and testimonials, and the messages between them. An email to a client, or to a person at one, goes through create_email_draft and send_email, with find_recipient for the address, and the same email to many clients, each their own copy, is a campaign (create_campaign_draft, send_campaign), which leaves out whoever opted out.';
    }

    // -- Reports

    /**
     * The CRM's reports, in the order of the Reports page's tabs and
     * of the cards inside them (the Books repo's modules/reports.md
     * 10): Sales, then Pipeline. Each reads CRM tables through CRM
     * repositories and stands with Books absent; core's ReportRunner
     * checks the CRM grant and the report's tier, and nothing here
     * repeats that.
     */
    public static function reports(): array
    {
        return [
            Reports\ClientSalesReport::class,
            Reports\InvoiceAgingReport::class,
            Reports\PaymentsReceivedReport::class,
            Reports\ProposalWinRateReport::class,
            Reports\OpenProposalsReport::class,
            Reports\JobProfitabilityReport::class,
        ];
    }

    // -- Import and export

    /**
     * The datasets the CRM exports: clients through
     * ClientExportService, and each invoice preset (the generic
     * invoices, line items and payments, credit notes where the
     * build carries them, QuickBooks and Xero) through
     * InvoiceExportService.
     */
    public static function exportPresets(): array
    {
        $exporters = ['clients' => ImportExport\ClientExportService::class];

        foreach (array_keys(ImportExport\InvoiceExportService::presets()) as $id) {
            $exporters[$id] = ImportExport\InvoiceExportService::class;
        }

        return $exporters;
    }

    /**
     * The client import, and the CRM's three cards of the move from
     * QuickBooks, each under its importer id, so a run of a card is
     * read by the import handler's welcome and report as any import
     * is (core MOVE.md).
     */
    public static function importers(): array
    {
        return [
            'clients'      => ImportExport\ClientImportService::class,
            'qb_customers' => ImportExport\Move\QuickBooksCustomers::class,
            'qb_items'     => ImportExport\Move\QuickBooksItems::class,
            'qb_invoices'  => ImportExport\Move\QuickBooksInvoices::class,
        ];
    }

    /**
     * The CRM's cards on the Move from QuickBooks page, core's:
     * customers, products and services, and unpaid invoices with the
     * credits beside them (IMPORT_EXPORT.md, The move).
     */
    public static function moveCards(): array
    {
        return [
            ImportExport\Move\QuickBooksCustomers::class,
            ImportExport\Move\QuickBooksItems::class,
            ImportExport\Move\QuickBooksInvoices::class,
        ];
    }

    /**
     * What the CRM holds about a person, for WordPress's Export and
     * Erase Personal Data tools (core's Privacy\PrivacyTools).
     */
    public static function privacySources(): array
    {
        return [Privacy\CrmPersonalData::class];
    }

    /**
     * Whose an email address is among the clients, their contacts
     * and client drafts (core's Mail\Parties).
     */
    public static function mailParties(): array
    {
        return [Mail\ClientParties::class];
    }

    /**
     * The CRM's records an email can be about, each with its client,
     * and a meeting also with its job (Mail\MailRecords). A client is
     * one too, so Send Email on a client's page names the client. A
     * proposal and a job name their search for Link to... (core's
     * fileFind()), since their families' repositories are abstract.
     */
    public static function mailRecords(): array
    {
        $client = Mail\MailRecords::class . '::clientOf';

        // logged: the notifiers whose sends the record's own Activity
        // lists, which its Conversation panel leaves out (decision 212)
        return [
            'client'   => ['label' => 'Client', 'model' => Model\AbstractClient::class, 'client' => $client, 'logged' => ['sms-service-optin', 'sms-marketing-optin', 'email-marketing-optin']],
            'proposal' => ['label' => 'Proposal', 'model' => Model\AbstractProposal::class, 'client' => $client, 'search' => Mail\MailRecords::class . '::proposalsFound', 'logged' => ['proposal-sent']],
            'invoice'  => ['label' => 'Invoice', 'model' => Model\Invoice::class, 'client' => $client, 'logged' => ['invoice-sent']],
            'job'      => ['label' => 'Job', 'model' => Model\AbstractJob::class, 'client' => $client, 'search' => Mail\MailRecords::class . '::jobsFound', 'logged' => ['task-completed', 'service-log-complete']],
            'meeting'  => ['label' => 'Meeting', 'model' => Model\Meeting::class, 'client' => $client, 'also' => Mail\MailRecords::class . '::alsoOf'],
        ];
    }

    /**
     * What a person can do with a conversation for the CRM (MAIL.md,
     * Part 11). Paid, as conversations are: the free build strips
     * the classes and core's reader passes over a missing one.
     */
    public static function mailActions(): array
    {
        return [
            Mail\Actions\SaveAsLead::class,
            Mail\Actions\ScheduleMeeting::class,
            Mail\Actions\PhotosToRecord::class,
            Mail\Actions\AddToJob::class,
        ];
    }

    /** The client card at the head of a conversation with a client (Components\ClientMailCard, decision 102). */
    public static function mailPanels(): array
    {
        return ['client' => ['admin.modules.client.partials.client-mail-panel']];
    }

    // -- Messaging

    /** The CRM's merge tag groups, contexts and values (CrmMergeTags). */
    public static function mergeTagGroups(): array
    {
        return Data\CrmMergeTags::groups();
    }

    public static function mergeTagContexts(): array
    {
        return Data\CrmMergeTags::contexts();
    }

    public static function mergeTagContext(array $objects, string $channel): array
    {
        return Data\CrmMergeTags::context($objects, $channel);
    }

    public static function mmsMediaUrl(array $objects): ?string
    {
        return Data\CrmMergeTags::mmsMediaUrl($objects);
    }

    public static function sampleContext(string $channel): array
    {
        return Data\CrmMergeTags::sample($channel);
    }

    public static function sentTags(): array
    {
        return Data\CrmMergeTags::SENT_TAGS;
    }

    /** The CRM's stock notifiers, bodies under src/Data/StockNotifiers/ (CrmStockNotifiers). */
    public static function stockNotifiers(): array
    {
        return Data\CrmStockNotifiers::all();
    }

    /**
     * The CRM's kinds of send: Send on a campaign, the testimonials
     * list's Send Testimonial Requests and Send on a survey, each
     * opening core's one way to send on its own page (MAIL.md, Part 25).
     */
    public static function sends(): array
    {
        return [
            Sending\CampaignSend::class,
            Sending\TestimonialRequestSend::class,
            Sending\SurveyRequestSend::class,
        ];
    }

    /** The clients a picked list is drawn from (decision 111). */
    public static function sendAudiences(): array
    {
        return [Sending\ClientsAudience::class];
    }

    // -- Dashboard

    /**
     * The launcher's groups, built with core's tile builder: the
     * modules in Core, the marketing and feedback modules in
     * Features, and Reports and the Library, which join core's Tools
     * group. On a phone the bar is behind the menu, so the Reports
     * tile is the way in.
     */
    public static function dashboardTiles(): array
    {
        return [
            [
                'label' => 'Core',
                'tiles' => [
                    DashboardController::tile('tssg-clients-list',   'Clients',   'client', primary: true),
                    DashboardController::tile('tssg-proposals-list', 'Proposals', 'proposal'),
                    DashboardController::tile('tssg-jobs-list',      'Jobs',      'job'),
                    DashboardController::tile('tssg-invoices-list',  'Invoices',  'invoice'),
                ],
            ],
            [
                'label' => 'Features',
                'tiles' => [
                    DashboardController::tile('tssg-campaigns-list',    'Campaigns',    'campaign',    Access::FEATURE_CAMPAIGNS),
                    DashboardController::tile('tssg-surveys-list',      'Surveys',      'survey',      Access::FEATURE_SURVEYS),
                    DashboardController::tile('tssg-testimonials-list', 'Testimonials', 'testimonial', Access::FEATURE_TESTIMONIALS),
                ],
            ],
            [
                'label' => 'Tools',
                'tiles' => [
                    DashboardController::tile('tssg-reports', 'Reports', 'report'),
                    DashboardController::tile('tssg-library-list', 'Library', 'preset', Access::FEATURE_PRESETS),
                ],
            ],
        ];
    }

    /**
     * The calendar first, where core puts it, since the CRM's
     * dashboard opens on the day's work; then the Feedback widget,
     * in a partial the free build strips.
     */
    public static function dashboardPanels(): array
    {
        return [
            DashboardController::panel('feedback', 'Feedback', 'admin.partials.dashboard-feedback'),
        ];
    }

    // -- Settings

    /** The Billing, Documents and Communication tabs (CrmSettings). */
    public static function settingsTabs(): array
    {
        return Settings\CrmSettings::tabs();
    }

    public static function settingsTabData(string $key): array
    {
        return Settings\CrmSettings::tabData($key);
    }

    public static function settingKeys(): array
    {
        return Settings\CrmSettings::keys();
    }

    /**
     * The sends that reach a client with no send step, for the
     * wizard's Automatic messages card: the welcome on a new client,
     * switched by Auto Welcome as well as its notifier, and the
     * acceptance confirmation and the payment receipt, switched on
     * their notifiers.
     */
    public static function automaticSends(): array
    {
        return [
            [
                'label'   => __('Welcome email', 'the-solo-software-group-works'),
                'when'    => __('Goes out when a new client is saved with an email address or a phone number.', 'the-solo-software-group-works'),
                'setting' => SettingKeys::ENABLE_AUTO_WELCOME,
            ],
            [
                'label'   => __('Acceptance confirmation', 'the-solo-software-group-works'),
                'when'    => __('Goes out when a quote or estimate is accepted, on the client\'s link or signed in person, with the deposit invoice\'s pay link when there is one.', 'the-solo-software-group-works'),
                'setting' => '',
            ],
            [
                'label'   => __('Payment receipt', 'the-solo-software-group-works'),
                'when'    => __('Goes out when a payment is recorded, by card or by hand.', 'the-solo-software-group-works'),
                'setting' => '',
            ],
        ];
    }

    // -- Pages and navigation

    /**
     * The CRM's admin pages, in the order core registered them: each
     * module's list and edit pages, then its hidden pages (activity
     * logs behind the Activity pill, service logs and visits behind
     * row clicks, the task edit page, credit notes, receipts). A
     * class the build does not carry is skipped by AdminMenu.
     */
    public static function pages(): array
    {
        return [
            // Clients
            Controllers\Admin\Client\ClientListController::class,
            Controllers\Admin\Client\ResidentialEditController::class,
            Controllers\Admin\Client\CommercialEditController::class,
            Controllers\Admin\Client\ClientActivityListController::class,

            // Proposals
            Controllers\Admin\Proposal\ProposalListController::class,
            Controllers\Admin\Proposal\QuoteEditController::class,
            Controllers\Admin\Proposal\EstimateEditController::class,
            Controllers\Admin\Proposal\CustomProposalEditController::class,
            Controllers\Admin\Proposal\ServicePlanEditController::class,
            Controllers\Admin\Proposal\ProposalActivityListController::class,

            // Jobs, service logs and visits, the task edit page
            Controllers\Admin\Job\JobListController::class,
            Controllers\Admin\Job\ProjectEditController::class,
            Controllers\Admin\Job\ServiceEditController::class,
            Controllers\Admin\Job\ServiceLogEditController::class,
            Controllers\Admin\Job\ServiceLogListController::class,
            Controllers\Admin\Job\ServiceVisitEditController::class,
            Controllers\Admin\Job\ServiceVisitListController::class,
            Controllers\Admin\Job\TaskEditController::class,
            Controllers\Admin\Job\JobActivityListController::class,

            // Invoices, receipts and credit notes
            Controllers\Admin\Invoice\InvoiceListController::class,
            Controllers\Admin\Invoice\InvoiceEditController::class,
            Controllers\Admin\Invoice\InvoiceActivityListController::class,
            Controllers\Admin\Invoice\InvoiceReceiptListController::class,
            Controllers\Admin\Invoice\CreditNoteListController::class,
            Controllers\Admin\Invoice\CreditNoteViewController::class,

            // Campaigns and promo codes
            Controllers\Admin\Campaign\CampaignListController::class,
            Controllers\Admin\Campaign\PromoCodeEditController::class,
            Controllers\Admin\Campaign\CampaignEditController::class,

            // Testimonials
            Controllers\Admin\Testimonial\TestimonialListController::class,
            Controllers\Admin\Testimonial\TestimonialEditController::class,
            Controllers\Admin\Testimonial\TestimonialActivityListController::class,

            // Surveys
            Controllers\Admin\Survey\SurveyListController::class,
            Controllers\Admin\Survey\SurveyEditController::class,
            Controllers\Admin\Survey\SurveyResponseViewController::class,
            Controllers\Admin\Survey\SurveyActivityListController::class,

            // Presets
            Controllers\Admin\Preset\PresetListController::class,
            Controllers\Admin\Preset\PresetEditController::class,
            Controllers\Admin\Library\ItemEditController::class,
        ];
    }

    /**
     * The CRM's header bar: the core modules in gold, the marketing
     * and feedback modules in teal, Reports last before the tools
     * (core's page, placed here since the CRM has reports), and the
     * Library among the tools. Each entry is placed only when its
     * list controller registered, so the free build's bar carries
     * none of the paid modules.
     */
    public static function nav(): array
    {
        return [
            ['slug' => 'tssg-clients-list',      'label' => 'Clients',      'icon' => 'dashicons-groups',         'color' => 'gold',  'order' => 10, 'section' => 'core'],
            ['slug' => 'tssg-proposals-list',    'label' => 'Proposals',    'icon' => 'dashicons-media-document', 'color' => 'gold',  'order' => 20, 'section' => 'core'],
            ['slug' => 'tssg-jobs-list',         'label' => 'Jobs',         'icon' => 'dashicons-hammer',         'color' => 'gold',  'order' => 30, 'section' => 'core'],
            ['slug' => 'tssg-invoices-list',     'label' => 'Invoices',     'icon' => 'dashicons-money-alt',      'color' => 'gold',  'order' => 40, 'section' => 'core'],
            ['slug' => 'tssg-campaigns-list',    'label' => 'Campaigns',    'icon' => 'dashicons-megaphone',      'color' => 'teal',  'order' => 50, 'section' => 'features'],
            ['slug' => 'tssg-testimonials-list', 'label' => 'Testimonials', 'icon' => 'dashicons-format-quote',   'color' => 'teal',  'order' => 60, 'section' => 'features'],
            ['slug' => 'tssg-surveys-list',      'label' => 'Surveys',      'icon' => 'dashicons-clipboard',      'color' => 'teal',  'order' => 70, 'section' => 'features'],
            ['slug' => 'tssg-reports',           'label' => 'Reports',      'icon' => 'dashicons-chart-bar',      'color' => 'teal',  'order' => 85, 'section' => 'reports'],
            ['slug' => 'tssg-library-list',      'label' => 'Library',      'icon' => 'dashicons-portfolio',      'color' => 'slate', 'order' => 90, 'section' => 'tools'],
        ];
    }

    /** Title icon per nav module, for the context bar, row badges, tiles and pickers. */
    public static function titleIcons(): array
    {
        return [
            'tssg-clients-list'      => 'client',
            'tssg-proposals-list'    => 'proposal',
            'tssg-jobs-list'         => 'job',
            'tssg-invoices-list'     => 'invoice',
            'tssg-campaigns-list'    => 'campaign',
            'tssg-testimonials-list' => 'testimonial',
            'tssg-surveys-list'      => 'survey',
            'tssg-library-list'      => 'preset',
        ];
    }

    /**
     * Edit pages whose record type is more specific than its nav
     * module: a commercial client sits under the Clients nav (a
     * person icon) but reads better with the company icon on its
     * own edit screen.
     */
    public static function modelIcons(): array
    {
        return [
            Model\CommercialClient::class => 'company',
            Model\Project::class          => 'project',
            Model\Service::class          => 'service',
            Model\PromoCode::class        => 'promotion',
        ];
    }

    // -- Access

    /** Nav slug => tier, for the header, the tiles and the short links. */
    public static function navCaps(): array
    {
        return [
            'tssg-clients-list'      => Access::CAP_CORE,
            'tssg-proposals-list'    => Access::CAP_CORE,
            'tssg-jobs-list'         => Access::CAP_CORE,
            'tssg-invoices-list'     => Access::CAP_CORE,
            'tssg-library-list'      => Access::CAP_CORE,
            'tssg-campaigns-list'    => Access::CAP_FEATURES,
            'tssg-testimonials-list' => Access::CAP_FEATURES,
            'tssg-surveys-list'      => Access::CAP_FEATURES,
        ];
    }

    /**
     * Model class => tier. Access matches the exact class first,
     * then walks the merged map with is_subclass_of, so the scoped
     * activity logs beat core's raw ActivityLog entry and the bases
     * cover every subtype.
     */
    public static function modelCaps(): array
    {
        return [
            // Core: client work
            Model\Contact::class             => Access::CAP_CORE,
            Model\Address::class             => Access::CAP_CORE,
            Model\CompanyRelation::class     => Access::CAP_CORE,
            Model\Meeting::class             => Access::CAP_CORE,

            // Visits and logs stay core even though a Servicer works
            // them: lowering these would open ListHandler and every
            // generic model path to the field tier. The explicit field
            // routes (the visit and log pages, ServiceLogHandler, the
            // log's notes and files) open only what a Servicer needs,
            // with canActOn() behind each.
            Model\ServiceLog::class          => Access::CAP_CORE,
            Model\ServiceVisit::class        => Access::CAP_CORE,

            // Core: billing
            Model\Invoice::class             => Access::CAP_CORE,
            Model\Payment::class             => Access::CAP_CORE,
            Model\Receipt::class             => Access::CAP_CORE,
            Model\CreditNote::class          => Access::CAP_CORE,

            // Core: tasks (extend AbstractModel directly; the Tasks
            // namespace AbstractTask is the cron base, not a model)
            Model\JobTask::class             => Access::CAP_CORE,
            Model\PresetTask::class          => Access::CAP_CORE,

            // Core: presets (additive, open to every CRM user)
            Model\Preset::class              => Access::CAP_CORE,

            // Core: items, the catalog beside presets in the Library
            Model\Item::class                => Access::CAP_CORE,

            // Core: scoped activity (exact entries beat ActivityLog)
            Model\ClientActivityLog::class   => Access::CAP_CORE,
            Model\ProposalActivityLog::class => Access::CAP_CORE,
            Model\JobActivityLog::class      => Access::CAP_CORE,
            Model\InvoiceActivityLog::class  => Access::CAP_CORE,
            Model\ItemActivityLog::class     => Access::CAP_CORE,

            // Core: bases covering all subtypes
            Model\AbstractClient::class      => Access::CAP_CORE,
            Model\AbstractProposal::class    => Access::CAP_CORE,
            Model\AbstractJob::class         => Access::CAP_CORE,
            Model\AbstractLineItem::class    => Access::CAP_CORE,

            // Features: marketing and feedback
            Model\Campaign::class               => Access::CAP_FEATURES,
            Model\PromoCode::class              => Access::CAP_FEATURES,
            Model\Testimonial::class            => Access::CAP_FEATURES,
            Model\Survey::class                 => Access::CAP_FEATURES,
            Model\SurveyQuestion::class         => Access::CAP_FEATURES,
            Model\SurveyResponse::class         => Access::CAP_FEATURES,
            Model\SurveyAnswer::class           => Access::CAP_FEATURES,
            Model\SurveyActivityLog::class      => Access::CAP_FEATURES,
            Model\TestimonialActivityLog::class => Access::CAP_FEATURES,
        ];
    }

    /**
     * Financial records are bumped so a CRM User can create and
     * edit them but only Managers and up can trash them.
     */
    public static function deleteCaps(): array
    {
        return [
            Model\Invoice::class    => Access::CAP_FEATURES,
            Model\Payment::class    => Access::CAP_FEATURES,
            Model\Receipt::class    => Access::CAP_FEATURES,
            Model\CreditNote::class => Access::CAP_FEATURES,
        ];
    }

    /**
     * Handler class => tier. A handler missing here falls closed to
     * the admin tier in Access::capabilityForHandler().
     */
    public static function handlerCaps(): array
    {
        return [
            // Field: the tier only lets a Servicer in; canActOn() on the
            // log or its visit is the real gate on every action.
            Handlers\ServiceLogHandler::class           => Access::CAP_FIELD,
            // The tier lets every servicer in to request a quote; the
            // grants and canActOn($visit, 'log') are its real gates.
            Handlers\FieldActionHandler::class          => Access::CAP_FIELD,

            // Core: client work
            Handlers\AddressSaveHandler::class          => Access::CAP_CORE,
            Handlers\AddressRoleHandler::class          => Access::CAP_CORE,
            Handlers\AddressDeleteHandler::class        => Access::CAP_CORE,
            Handlers\ContactHandler::class              => Access::CAP_CORE,
            Handlers\CompanyRelationHandler::class      => Access::CAP_CORE,
            Handlers\ResendVerificationHandler::class   => Access::CAP_CORE,

            // Core: proposals and jobs
            Handlers\ProposalLineItemHandler::class     => Access::CAP_CORE,
            Handlers\ProposalSendHandler::class         => Access::CAP_CORE,
            Handlers\ProposalDuplicateHandler::class    => Access::CAP_CORE,
            Handlers\ProposalConvertHandler::class      => Access::CAP_CORE,
            Handlers\ProposalAddendumHandler::class     => Access::CAP_CORE,
            Handlers\ClientContactsHandler::class       => Access::CAP_CORE,
            Handlers\ProposalInPersonSignHandler::class => Access::CAP_CORE,
            Handlers\ProposalViewRefreshHandler::class  => Access::CAP_CORE,
            Handlers\ServicePlanProvisionHandler::class => Access::CAP_CORE,
            Handlers\CreateJobHandler::class            => Access::CAP_CORE,
            Handlers\JobTaskHandler::class              => Access::CAP_CORE,
            // Core though the log handler is field: every action on
            // a visit is manage, which a Servicer never holds.
            Handlers\ServiceVisitHandler::class         => Access::CAP_CORE,
            Handlers\ServiceScheduleHandler::class      => Access::CAP_CORE,
            Handlers\MeetingHandler::class              => Access::CAP_CORE,
            Handlers\DepositCheckHandler::class         => Access::CAP_CORE,

            // Core: invoicing
            Handlers\InvoiceLineItemHandler::class      => Access::CAP_CORE,
            Handlers\InvoiceSendHandler::class          => Access::CAP_CORE,
            // Releasing one held invoice is the sender's; a whole run's
            // is asked of a Works Admin inside the handler.
            Handlers\InvoiceChaseHandler::class         => Access::CAP_CORE,
            Handlers\InvoiceDuplicateHandler::class     => Access::CAP_CORE,
            Handlers\InvoiceConsolidateHandler::class   => Access::CAP_CORE,
            Handlers\InvoiceViewRefreshHandler::class   => Access::CAP_CORE,
            Handlers\PaymentHandler::class              => Access::CAP_CORE,
            Handlers\AdjustmentHandler::class           => Access::CAP_CORE,
            Handlers\RefundHandler::class               => Access::CAP_CORE,
            Handlers\RecurringInvoiceHandler::class     => Access::CAP_CORE,
            Handlers\CreditNoteHandler::class           => Access::CAP_CORE,
            Handlers\DepositApplyHandler::class         => Access::CAP_CORE,
            Handlers\BulkResendReceiptHandler::class    => Access::CAP_CORE,

            // Core: presets (additive, open to every CRM user)
            Handlers\PresetActionHandler::class         => Access::CAP_CORE,
            Handlers\PresetLineItemHandler::class       => Access::CAP_CORE,
            Handlers\PresetTaskHandler::class           => Access::CAP_CORE,

            // Core: the Library's items, picked on a line by every CRM user
            Handlers\ItemHandler::class                 => Access::CAP_CORE,

            // Features: marketing and feedback
            Handlers\QuickCreatePromoHandler::class     => Access::CAP_FEATURES,
            Handlers\TestimonialActionHandler::class    => Access::CAP_FEATURES,
            Handlers\SurveyActionHandler::class         => Access::CAP_FEATURES,
            Handlers\SurveyQuestionHandler::class       => Access::CAP_FEATURES,

            // Admin: the feedback module settings
            Handlers\TestimonialChannelsHandler::class        => Access::CAP_ADMIN,
            Handlers\SurveyChannelsHandler::class             => Access::CAP_ADMIN,
            Handlers\TestimonialsCascadeDisableHandler::class => Access::CAP_ADMIN,
            Handlers\SurveyEnableTestimonialsHandler::class   => Access::CAP_ADMIN,
            // Fell closed to admin unmapped; listed so who can renew holds.
            Handlers\ServiceRenewalHandler::class             => Access::CAP_ADMIN,
        ];
    }

    /**
     * The CRM's features, keyed by Access's constants: the minimum
     * license tier, the one class whose presence means the build
     * carries the module ('' when every build does), the title and
     * the one line for locked surfaces.
     */
    public static function features(): array
    {
        return [
            // Automations are free everywhere: the free edition gains
            // the reminder and follow-up loop, and the tasks and
            // notifiers behind it ship in both builds.
            Access::FEATURE_AUTOMATIONS => [
                'tier'  => Access::TIER_FREE,
                'class' => '',
                'title' => 'Automations',
                'line'  => 'Reminders, follow-ups, expiry checks, late fees, and re-engagement run themselves.',
            ],
            Access::FEATURE_RECURRING => [
                'tier'  => Access::TIER_PREMIUM,
                'class' => Service\InvoiceRecurringService::class,
                'title' => 'Recurring Invoices',
                'line'  => 'Bill on a schedule: invoices generate and send themselves on your cadence.',
            ],
            Access::FEATURE_CONSOLIDATION => [
                'tier'  => Access::TIER_PREMIUM,
                'class' => Handlers\InvoiceConsolidateHandler::class,
                'title' => 'Invoice Consolidation',
                'line'  => 'Roll open invoices into one clean bill.',
            ],
            Access::FEATURE_CREDIT_NOTES => [
                'tier'  => Access::TIER_PREMIUM,
                'class' => Service\CreditNoteService::class,
                'title' => 'Credit Notes',
                'line'  => 'Issue credit notes and apply them across invoices.',
            ],
            Access::FEATURE_CAMPAIGNS => [
                'tier'  => Access::TIER_PREMIUM,
                'class' => Service\CampaignSendService::class,
                'title' => 'Campaigns',
                'line'  => 'Email and text campaigns with promo codes that fill quiet weeks.',
            ],
            Access::FEATURE_SURVEYS => [
                'tier'  => Access::TIER_PREMIUM,
                'class' => Service\SurveyService::class,
                'title' => 'Surveys',
                'line'  => 'Structured client feedback collected automatically after every job.',
            ],
            Access::FEATURE_TESTIMONIALS => [
                'tier'  => Access::TIER_PREMIUM,
                'class' => Service\TestimonialService::class,
                'title' => 'Testimonials',
                'line'  => 'Request, approve, and publish client testimonials on your site.',
            ],
            // Presets and custom proposals are free: retyping
            // conveniences with no timer, no provider, and no send
            // volume behind them. The free build ships their code.
            Access::FEATURE_PRESETS => [
                'tier'  => Access::TIER_FREE,
                'class' => '',
                'title' => 'Presets',
                'line'  => 'Save any proposal, job, or invoice as a reusable preset and apply it in one tap.',
            ],
            Access::FEATURE_SERVICES => [
                'tier'  => Access::TIER_PREMIUM,
                'class' => Service\ServicePlanService::class,
                'title' => 'Services',
                'line'  => 'Recurring service schedules with generated visits and service logs.',
            ],
            Access::FEATURE_BULK_SEND => [
                'tier'  => Access::TIER_PREMIUM,
                'class' => Sending\ClientsAudience::class,
                'title' => 'Bulk Send',
                'line'  => 'Pick an audience and send to everyone at once.',
            ],
            Access::FEATURE_CUSTOM_PROPOSALS => [
                'tier'  => Access::TIER_FREE,
                'class' => '',
                'title' => 'Custom Proposals',
                'line'  => 'Free-form proposals beyond quotes and estimates.',
            ],
            Access::FEATURE_SERVICE_PLANS => [
                'tier'  => Access::TIER_PREMIUM,
                'class' => Controllers\Admin\Proposal\ServicePlanEditController::class,
                'title' => 'Service Plans',
                'line'  => 'Signed service agreements that set up the service, visit schedule, and recurring billing on acceptance.',
            ],
        ];
    }

    /** The service log's notes and files are written in the field. */
    public static function fieldWriteModels(): array
    {
        return [Model\ServiceLog::class];
    }

    /**
     * The pages the free build answers with its Pro page, slug =>
     * [feature, the controller that owns the slug when shipped,
     * capability]. The visit and log pages belong here because a
     * site moved from Pro keeps the ServiceVisit and ServiceLog
     * models, whose adminEditUrl() and older reminder links still
     * name them.
     */
    public static function lockedPages(): array
    {
        return [
            'tssg-campaigns-list'        => [Access::FEATURE_CAMPAIGNS,     Controllers\Admin\Campaign\CampaignListController::class,       Access::CAP_FEATURES],
            'tssg-testimonials-list'     => [Access::FEATURE_TESTIMONIALS,  Controllers\Admin\Testimonial\TestimonialListController::class, Access::CAP_FEATURES],
            'tssg-surveys-list'          => [Access::FEATURE_SURVEYS,       Controllers\Admin\Survey\SurveyListController::class,           Access::CAP_FEATURES],
            'tssg-proposal-service-plan' => [Access::FEATURE_SERVICE_PLANS, Controllers\Admin\Proposal\ServicePlanEditController::class,    Access::CAP_CORE],
            'tssg-job-service'           => [Access::FEATURE_SERVICES,      Controllers\Admin\Job\ServiceEditController::class,             Access::CAP_CORE],
            'tssg-service-visit-edit'    => [Access::FEATURE_SERVICES,      Controllers\Admin\Job\ServiceVisitEditController::class,        Access::CAP_FIELD],
            'tssg-service-log-edit'      => [Access::FEATURE_SERVICES,      Controllers\Admin\Job\ServiceLogEditController::class,          Access::CAP_FIELD],
        ];
    }

    /**
     * Converge the reminders the CRM addresses to an account after
     * a role change: as a lead first, then as a visit assignee
     * (RoleChangeReminders). The cursor is the walk's own.
     */
    public static function settleRoleChange(int $userId, float $deadline, ?array $cursor, bool $resumed): ?array
    {
        return Service\RoleChangeReminders::settle($userId, $deadline, $cursor);
    }

    // -- AJAX

    /**
     * The CRM's AJAX handlers, in the order core registered them:
     * the save-flow handlers, then the modules, the consent panel
     * and the token-authenticated public handlers last (CRM_V2.md,
     * section 3.4). Core's own handlers register before these.
     */
    public static function handlers(): array
    {
        return [
            // Save-flow handlers (AbstractAjaxHandler + HandlesSaveSequence)
            Handlers\AddressSaveHandler::class,
            Handlers\ContactHandler::class,
            Handlers\InvoiceLineItemHandler::class,
            Handlers\ProposalLineItemHandler::class,
            Handlers\PresetLineItemHandler::class,
            Handlers\PresetTaskHandler::class,
            Handlers\ItemHandler::class,
            Handlers\JobTaskHandler::class,
            Handlers\ServiceLogHandler::class,
            Handlers\SurveyQuestionHandler::class,
            // Client handlers
            Handlers\AddressRoleHandler::class,
            Handlers\AddressDeleteHandler::class,
            Handlers\CompanyRelationHandler::class,
            Handlers\ResendVerificationHandler::class,
            // Proposal handlers
            Handlers\ProposalSendHandler::class,
            Handlers\ProposalDuplicateHandler::class,
            Handlers\ProposalConvertHandler::class,
            Handlers\ProposalAddendumHandler::class,
            Handlers\ClientContactsHandler::class,
            Handlers\ProposalInPersonSignHandler::class,
            Handlers\ProposalViewRefreshHandler::class,
            Handlers\ServicePlanProvisionHandler::class,
            Handlers\CreateJobHandler::class,
            // Job handlers
            Handlers\MeetingHandler::class,
            Handlers\FieldActionHandler::class,
            Handlers\ServiceVisitHandler::class,
            Handlers\ServiceScheduleHandler::class,
            Handlers\ServiceRenewalHandler::class,
            Handlers\DepositCheckHandler::class,
            // Invoice handlers
            Handlers\InvoiceSendHandler::class,
            Handlers\InvoiceChaseHandler::class,
            Handlers\InvoiceDuplicateHandler::class,
            Handlers\PaymentHandler::class,
            Handlers\AdjustmentHandler::class,
            Handlers\RefundHandler::class,
            Handlers\RecurringInvoiceHandler::class,
            Handlers\CreditNoteHandler::class,
            Handlers\DepositApplyHandler::class,
            Handlers\InvoiceConsolidateHandler::class,
            Handlers\BulkResendReceiptHandler::class,
            Handlers\InvoiceViewRefreshHandler::class,
            // Preset handler (apply + undo + save-as)
            Handlers\PresetActionHandler::class,
            // Promo code handlers
            Handlers\QuickCreatePromoHandler::class,
            Handlers\PromoCodeApplyHandler::class,
            // Public, token authenticated. The consent box on a
            // proposal, invoice, verification result, or subscription
            // page posts here; the page's own public_token stands in
            // for a nonce.
            Handlers\SmsConsentPanelHandler::class,
            // Feedback module handlers
            Handlers\TestimonialActionHandler::class,
            Handlers\TestimonialChannelsHandler::class,
            Handlers\TestimonialsCascadeDisableHandler::class,
            Handlers\SurveyActionHandler::class,
            Handlers\SurveyChannelsHandler::class,
            Handlers\SurveyEnableTestimonialsHandler::class,
            // Public-auth handlers
            Handlers\StripeCheckoutHandler::class,
            Handlers\RefundRequestHandler::class,
            Handlers\CreditRefundRequestHandler::class,
            Handlers\TestimonialPhotoHandler::class,
        ];
    }

    /**
     * Action => nonce action for every action the handlers above
     * register; core mints each nonce into window.tssgNonces and
     * keeps only the actions a handler this build carries
     * registers (NONCES.md). Multi-action handlers share one nonce.
     */
    public static function nonces(): array
    {
        return [
            // -- Save-flow (HandlesSaveSequence)
            'tssg_autosave_address'    => 'tssg_address_save',
            'tssg_address_clear'       => 'tssg_address_save',
            'tssg_address_copy_client' => 'tssg_address_save',
            'tssg_contact'             => 'tssg_contact',
            'tssg_invoice_line_item'   => 'tssg_invoice_line_item',
            'tssg_proposal_line_item'  => 'tssg_proposal_line_item',
            'tssg_preset_line_item'    => 'tssg_preset_line_item',
            'tssg_preset_task'         => 'tssg_preset_task',
            'tssg_item_search'         => 'tssg_item',
            'tssg_item_suggestion'     => 'tssg_item',
            'tssg_job_task'            => 'tssg_job_task',
            'tssg_service_log'         => 'tssg_service_log',
            'tssg_service_visit'       => 'tssg_service_visit',
            'tssg_service_renew'       => 'tssg_service_renew',
            'tssg_survey_question'     => 'tssg_survey_question',

            // -- Clients
            'tssg_address_role'        => 'tssg_address_role',
            'tssg_address_delete'      => 'tssg_address_delete',
            'tssg_company_relation'    => 'tssg_company_relation',
            'tssg_resend_verification' => 'tssg_resend_verification',

            // -- Proposals
            'tssg_proposal_send'           => 'tssg_proposal_send',
            'tssg_proposal_duplicate'      => 'tssg_proposal_duplicate',
            'tssg_proposal_convert'        => 'tssg_proposal_convert',
            'tssg_proposal_addendum'       => 'tssg_proposal_addendum',
            'tssg_proposal_standalone'     => 'tssg_proposal_addendum',
            'tssg_client_contacts'         => 'tssg_client_contacts',
            'tssg_proposal_sign_in_person' => 'tssg_proposal_sign_in_person',
            'tssg_proposal_view_refresh'   => 'tssg_proposal_view_refresh',
            'tssg_service_plan_provision'  => 'tssg_service_plan_provision',
            'tssg_create_job'              => 'tssg_create_job',

            // -- Jobs and the field
            'tssg_meeting_send'            => 'tssg_meeting_send',
            'tssg_check_deposit'           => 'tssg_check_deposit',
            'tssg_service_schedule_change' => 'tssg_service_schedule',
            'tssg_service_schedule_reset'  => 'tssg_service_schedule',
            'tssg_field_action'            => 'tssg_field_action',

            // -- Invoices
            'tssg_invoice_send'           => 'tssg_invoice_send',
            // The hold on a brought-in invoice (two actions, one nonce)
            'tssg_invoice_chase_release'  => 'tssg_invoice_chase',
            'tssg_move_invoices_release'  => 'tssg_invoice_chase',
            'tssg_invoice_view_refresh'   => 'tssg_invoice_view_refresh',
            'tssg_invoice_duplicate'      => 'tssg_invoice_duplicate',
            'tssg_invoice_record_payment' => 'tssg_invoice_record_payment',
            'tssg_invoice_apply_deposit'  => 'tssg_invoice_apply_deposit',
            'tssg_stripe_create_session'  => 'tssg_stripe_create_session',
            'tssg_invoice_adjust'         => 'tssg_invoice_adjust',
            'tssg_invoice_issue_refund'   => 'tssg_invoice_issue_refund',
            // RefundHandler dispatches approve/deny under the same nonce.
            'tssg_invoice_approve_refund' => 'tssg_invoice_issue_refund',
            'tssg_invoice_deny_refund'    => 'tssg_invoice_issue_refund',
            'tssg_bulk_resend_receipt'    => 'tssg_bulk_resend_receipt',

            // -- Recurring invoice (multi-action, shared nonce)
            'tssg_invoice_recurring_skip'      => 'tssg_recurring_invoice',
            'tssg_invoice_recurring_skip_undo' => 'tssg_recurring_invoice',
            'tssg_invoice_child_skip'          => 'tssg_recurring_invoice',
            'tssg_invoice_recurring_disable'   => 'tssg_recurring_invoice',
            'tssg_invoice_recurring_set_up'    => 'tssg_recurring_invoice',
            'tssg_invoice_recurring_adopt'     => 'tssg_recurring_invoice',
            'tssg_invoice_recurring_stop'      => 'tssg_recurring_invoice',
            'tssg_invoice_recurring_stop_undo' => 'tssg_recurring_invoice',
            'tssg_invoice_one_off'             => 'tssg_recurring_invoice',

            // -- Credit note (multi-action, shared nonce)
            'tssg_invoice_create_credit_note' => 'tssg_credit_note',
            'tssg_invoice_apply_credit'       => 'tssg_credit_note',
            'tssg_invoice_unapply_credit'     => 'tssg_credit_note',
            'tssg_invoice_void_credit'        => 'tssg_credit_note',
            'tssg_invoice_refund_credit'      => 'tssg_credit_note',
            'tssg_invoice_send_credit_memo'   => 'tssg_credit_note',

            // -- Consolidation (multi-action, shared nonce)
            'tssg_invoice_consolidate'   => 'tssg_invoice_consolidate',
            'tssg_list_bulk_consolidate' => 'tssg_invoice_consolidate',

            // -- Presets (apply, undo, save as)
            'tssg_preset_apply'   => 'tssg_preset_action',
            'tssg_preset_undo'    => 'tssg_preset_action',
            'tssg_save_as_preset' => 'tssg_preset_action',

            // -- Promo codes
            'tssg_quick_create_promo' => 'tssg_quick_create_promo',
            'tssg_apply_promo_code'   => 'tssg_promo_code_apply',
            'tssg_remove_promo_code'  => 'tssg_promo_code_apply',

            // -- Feedback modules
            // TestimonialActionHandler dispatches 7 actions under one nonce.
            'tssg_testimonial_action'               => 'tssg_testimonial_action',
            'tssg_testimonial_approve'              => 'tssg_testimonial_action',
            'tssg_testimonial_reject'               => 'tssg_testimonial_action',
            'tssg_testimonial_unapprove'            => 'tssg_testimonial_action',
            'tssg_testimonial_reconsider'           => 'tssg_testimonial_action',
            'tssg_testimonial_resend_request'       => 'tssg_testimonial_action',
            'tssg_testimonial_bulk_approve'         => 'tssg_testimonial_action',
            'tssg_testimonial_bulk_reject'          => 'tssg_testimonial_action',
            'tssg_testimonial_set_channels'         => 'tssg_testimonial_channels',
            'tssg_disable_testimonials_with_cascade' => 'tssg_testimonial_cascade_disable',
            'tssg_survey_action'                    => 'tssg_survey_action',
            'tssg_survey_set_channels'              => 'tssg_survey_channels',
            'tssg_enable_testimonials_for_survey'   => 'tssg_survey_enable_testimonials',
        ];
    }

    // -- Tasks

    /** The CRM's scheduled tasks, in the order core registered them. */
    public static function tasks(): array
    {
        return [
            Tasks\GenerateRecurringInvoices::class,
            Tasks\GenerateServiceVisits::class,
            Tasks\RenewServices::class,
            Tasks\StartScheduledJobs::class,
            Tasks\ApplyLateFees::class,
            Tasks\CheckProposalExpiry::class,
            Tasks\SendSurveyRequests::class,
            Tasks\SendTestimonialRequests::class,
            Tasks\CleanupPastMeetings::class,
            Tasks\ProveWrittenAddresses::class,
        ];
    }

    /** The paid tasks and the feature that gates each, for the runner's tier gate. */
    public static function taskFeatures(): array
    {
        return [
            Tasks\GenerateRecurringInvoices::class => Access::FEATURE_RECURRING,
            Tasks\GenerateServiceVisits::class     => Access::FEATURE_SERVICES,
            Tasks\SendSurveyRequests::class        => Access::FEATURE_SURVEYS,
            Tasks\SendTestimonialRequests::class   => Access::FEATURE_TESTIMONIALS,
            Tasks\ProveWrittenAddresses::class     => Access::FEATURE_MAIL,
        ];
    }

    // -- Public routes, shortcodes and listeners

    /**
     * The CRM's public controllers and its Stripe webhook, in the
     * order core registered them (CRM_V2.md, section 3.6).
     */
    public static function routes(): array
    {
        return [
            Controllers\Public\EmailVerifyController::class,
            Controllers\Public\ProposalViewController::class,
            Controllers\Public\MeetingViewController::class,
            Controllers\Public\InvoiceViewController::class,
            Handlers\StripeWebhookHandler::class,
            Controllers\Public\ReceiptViewController::class,
            Controllers\Public\CreditMemoViewController::class,
            Controllers\Public\ServiceRenewController::class,
            Controllers\Public\VisitIcsController::class,
            Controllers\Public\FieldReturnController::class,
            Controllers\Public\TestimonialSubmitController::class,
            Controllers\Public\SurveySubmitController::class,
        ];
    }

    public static function shortcodes(): array
    {
        return [Shortcodes\TestimonialShortcodes::class];
    }

    /**
     * The CRM's subscribers to the legacy hooks (EVENTS.md, The six
     * existing hooks): the client_created event and the welcome and
     * SMS opt-in triggers on a draft's promotion, and campaign
     * completion on the queue's terminal hooks. Events::listen()
     * skips a callable whose class the build does not carry, so the
     * free build binds no campaign tracking. One event of core's is
     * listened for, an address marked bounced (core's MAIL.md, Part
     * 8, Bounces), in both editions.
     */
    public static function listeners(): array
    {
        $campaign = Service\CampaignSendService::class . '::onQueueRowFinished';

        return [
            'tssg_draft_promoted'      => [Events\CrmListeners::class . '::onDraftPromoted'],
            'tssg_queue_row_sent'      => [$campaign],
            'tssg_queue_row_failed'    => [$campaign],
            'tssg_queue_row_cancelled' => [$campaign],
            MailBounced::class         => [Events\CrmListeners::class . '::onMailBounced'],
        ];
    }

    // -- Records and the calendar

    /**
     * The groups of a client's Related panel, in panel order: each
     * type's model is the shared-table entry point whose repository
     * answers findRecentByClient() and countByClient() across the
     * subtypes (RelatedRecordsService).
     */
    public static function relatedRecordTypes(): array
    {
        return [
            'proposals' => ['label' => 'Proposals', 'model' => Model\Quote::class,   'listSlug' => 'tssg-proposals-list'],
            'jobs'      => ['label' => 'Jobs',      'model' => Model\Project::class, 'listSlug' => 'tssg-jobs-list'],
            'invoices'  => ['label' => 'Invoices',  'model' => Model\Invoice::class, 'listSlug' => 'tssg-invoices-list'],
        ];
    }

    /**
     * The four kinds on the calendar, in the Show menu's order. A
     * visit shows to the field tier, the rest to whoever may open
     * the subject. The parent columns follow the schema's keys:
     * fk_service_visit_job and fk_task_job are ON DELETE CASCADE
     * from the job and fk_meeting_client from the client, and a
     * project's own rows carry its job id; fk_meeting_job keeps a
     * job's meetings and fk_job_client a client's jobs, whose
     * visits, tasks and projects declare the job's client_id. A
     * project's two dates are a span; a multi-day visit keeps a row
     * per day instead.
     */
    public static function calendarKinds(): array
    {
        return [
            'visit' => [
                'label'         => 'Visit',
                'plural'        => 'Visits',
                'feature'       => Access::FEATURE_SERVICES,
                'subject'       => Model\ServiceVisit::class,
                'dates'         => ['scheduled_date', 'end_date'],
                'span'          => false,
                'capability'    => Access::CAP_FIELD,
                'parentCascade' => ['job_id'],
                'parentSetNull' => ['client_id'],
                'jobColumn'     => 'service_id',
                'fallbackTitle' => 'Service visit',
                'personLabel'   => 'Servicer',
                'statuses'      => Model\ServiceVisit::statuses(),
            ],
            'meeting' => [
                'label'         => 'Meeting',
                'plural'        => 'Meetings',
                'feature'       => '',
                'subject'       => Model\Meeting::class,
                'dates'         => ['proposed_date', 'client_proposed_date'],
                'span'          => false,
                'capability'    => Access::capabilityForModel(Model\Meeting::class),
                'parentCascade' => ['client_id'],
                'parentSetNull' => ['job_id'],
                'jobColumn'     => '',
                'fallbackTitle' => 'Meeting',
                'personLabel'   => 'Host',
                'statuses'      => [
                    'pending'     => 'Awaiting reply',
                    'accepted'    => 'Accepted',
                    'rescheduled' => 'New time proposed',
                ],
            ],
            'task' => [
                'label'         => 'Task',
                'plural'        => 'Tasks',
                'feature'       => '',
                'subject'       => Model\JobTask::class,
                'dates'         => ['due_date'],
                'span'          => false,
                'capability'    => Access::capabilityForModel(Model\JobTask::class),
                'parentCascade' => ['job_id'],
                'parentSetNull' => ['client_id'],
                'jobColumn'     => 'job_id',
                'fallbackTitle' => 'Task',
                'personLabel'   => 'Lead',
                'statuses'      => ['completed' => 'Done', 'open' => 'Open'],
            ],
            'project' => [
                'label'         => 'Project',
                'plural'        => 'Projects',
                'feature'       => '',
                'subject'       => Model\Project::class,
                'dates'         => ['start_date', 'due_date'],
                'span'          => true,
                'capability'    => Access::capabilityForModel(Model\Project::class),
                'parentCascade' => ['job_id'],
                'parentSetNull' => ['client_id'],
                'jobColumn'     => '',
                'fallbackTitle' => 'Project',
                'personLabel'   => 'Lead',
                'statuses'      => Model\AbstractJob::statuses(),
            ],
        ];
    }

    // -- Logs and links

    /**
     * The row partials the CRM's lists ask ListHandler to render in
     * place of the standard rows.
     */
    public static function rowTemplates(): array
    {
        return [
            'admin.modules.job.partials.service-log-list-rows',
            'admin.modules.job.partials.service-visit-list-rows',
            'admin.modules.invoice.invoice-receipt-list-rows',
            'admin.modules.invoice.credit-note-list-rows',
        ];
    }

    /**
     * Each module log and the classes its rows are logged against:
     * the records themselves and the sub-records the assistant
     * acts on (a service's visits and logs, a survey's questions
     * and responses). A service plan is a proposal, so it files
     * under Proposals, as its name's "Service" once filed it under
     * Jobs.
     */
    public static function activityScopes(): array
    {
        return [
            Model\ClientActivityLog::class      => [Model\ResidentialClient::class, Model\CommercialClient::class],
            Model\ProposalActivityLog::class    => [
                Model\Quote::class, Model\Estimate::class, Model\CustomProposal::class, Model\ServicePlan::class,
                Model\ProposalLineItem::class,
            ],
            Model\JobActivityLog::class         => [
                Model\Project::class, Model\Service::class, Model\ServiceVisit::class, Model\ServiceLog::class,
            ],
            Model\InvoiceActivityLog::class     => [Model\Invoice::class, Model\InvoiceLineItem::class],
            Model\TestimonialActivityLog::class => [Model\Testimonial::class],
            Model\SurveyActivityLog::class      => [
                Model\Survey::class, Model\SurveyQuestion::class, Model\SurveyResponse::class,
            ],
            Model\ItemActivityLog::class        => [Model\Item::class],
        ];
    }

    /**
     * The module lists whose activity tabs pass their own slug, and
     * the module activity pages themselves.
     */
    public static function activityReturnSlugs(): array
    {
        return [
            'tssg-clients-list',
            'tssg-proposals-list',
            'tssg-jobs-list',
            'tssg-invoices-list',
            'tssg-invoice-credit-notes',
            'tssg-surveys-list',
            'tssg-testimonials-list',
            'tssg-client-activity',
            'tssg-proposal-activity',
            'tssg-job-activity',
            'tssg-invoice-activity',
            'tssg-survey-activity',
            'tssg-testimonial-activity',
        ];
    }

    /** The records whose sidebar timeline the activity refresh may rebuild. */
    public static function activityRefreshModels(): array
    {
        return [
            Model\Quote::class,
            Model\Estimate::class,
            Model\CustomProposal::class,
            Model\ServicePlan::class,
            Model\Project::class,
            Model\Service::class,
            Model\ResidentialClient::class,
            Model\CommercialClient::class,
            Model\Invoice::class,
            Model\Testimonial::class,
            Model\Survey::class,
            Model\Item::class,
        ];
    }

    /**
     * The short record routes (/tssg/{slug}/{id}): a job or a
     * proposal is resolved through its shared-table parent and
     * matched by its own class. A visit or log opens at the field
     * tier, so a Servicer can follow a link to their own, and sends
     * a field-only account to the dashboard on a build without the
     * services module.
     */
    public static function goRecords(): array
    {
        $field = ['field' => true, 'feature' => Access::FEATURE_SERVICES];

        return [
            'client'      => ['model' => Model\AbstractClient::class,   'match' => Model\AbstractClient::class],
            'proposal'    => ['model' => Model\AbstractProposal::class, 'match' => Model\AbstractProposal::class],
            'invoice'     => ['model' => Model\Invoice::class,          'match' => Model\Invoice::class],
            'project'     => ['model' => Model\AbstractJob::class,      'match' => Model\Project::class],
            'service'     => ['model' => Model\AbstractJob::class,      'match' => Model\Service::class],
            'task'        => ['model' => Model\JobTask::class,          'match' => Model\JobTask::class],
            'service-log' => ['model' => Model\ServiceLog::class,       'match' => Model\ServiceLog::class] + $field,
            'visit'       => ['model' => Model\ServiceVisit::class,     'match' => Model\ServiceVisit::class] + $field,
            'preset'      => ['model' => Model\Preset::class,           'match' => Model\Preset::class],
            'item'        => ['model' => Model\Item::class,             'match' => Model\Item::class],
            'campaign'    => ['model' => Model\Campaign::class,         'match' => Model\Campaign::class],
            'promo'       => ['model' => Model\PromoCode::class,        'match' => Model\PromoCode::class],
            'survey'      => ['model' => Model\Survey::class,           'match' => Model\Survey::class],
            'response'    => ['model' => Model\SurveyResponse::class,   'match' => Model\SurveyResponse::class],
            'testimonial' => ['model' => Model\Testimonial::class,      'match' => Model\Testimonial::class],
            'credit-note' => ['model' => Model\CreditNote::class,       'match' => Model\CreditNote::class],
        ];
    }

    public static function goLists(): array
    {
        return [
            'clients'      => 'tssg-clients-list',
            'proposals'    => 'tssg-proposals-list',
            'jobs'         => 'tssg-jobs-list',
            'invoices'     => 'tssg-invoices-list',
            'campaigns'    => 'tssg-campaigns-list',
            'testimonials' => 'tssg-testimonials-list',
            'surveys'      => 'tssg-surveys-list',
            'library'      => 'tssg-library-list',
            // The Presets tab of the Library; the tab rides with the slug.
            'presets'      => 'tssg-library-list&tab=presets',
        ];
    }

    public static function goFallbacks(): array
    {
        return [
            'client'      => 'tssg-clients-list',
            'proposal'    => 'tssg-proposals-list',
            'invoice'     => 'tssg-invoices-list',
            'project'     => 'tssg-jobs-list',
            'service'     => 'tssg-jobs-list',
            'task'        => 'tssg-jobs-list',
            'service-log' => 'tssg-jobs-list',
            'visit'       => 'tssg-jobs-list',
            'preset'      => 'tssg-library-list',
            'item'        => 'tssg-library-list',
            'campaign'    => 'tssg-campaigns-list',
            'promo'       => 'tssg-campaigns-list',
            'survey'      => 'tssg-surveys-list',
            'response'    => 'tssg-surveys-list',
            'testimonial' => 'tssg-testimonials-list',
            'credit-note' => 'tssg-invoices-list',
        ];
    }

    /** The omni results' root entities and the list each one's Back link opens. */
    public static function omniLists(): array
    {
        return [
            'clients'             => 'tssg-clients-list',
            'proposals'           => 'tssg-proposals-list',
            'proposal_line_items' => 'tssg-proposals-list',
            'invoices'            => 'tssg-invoices-list',
            'invoice_line_items'  => 'tssg-invoices-list',
            'payments'            => 'tssg-invoices-list',
            'jobs'                => 'tssg-jobs-list',
            'services'            => 'tssg-jobs-list',
            'tasks'               => 'tssg-jobs-list',
            'service_visits'      => 'tssg-jobs-list',
            'service_logs'        => 'tssg-jobs-list',
            'testimonials'        => 'tssg-testimonials-list',
            'survey_responses'    => 'tssg-surveys-list',
        ];
    }

    /**
     * A staged action's parameters, in the order a proposal's link
     * tries them, and the entities update_record takes, each to the
     * record slug it opens; a meeting has no page of its own.
     */
    public static function mcpLinkSlugs(): array
    {
        return [
            'params' => [
                'invoice_id'       => 'invoice',
                'proposal_id'      => 'proposal',
                'client_id'        => 'client',
                'campaign_id'      => 'campaign',
                'survey_id'        => 'survey',
                'visit_id'         => 'visit',
                'service_visit_id' => 'visit',
                'service_id'       => 'service',
                'job_id'           => 'project',
                'task_id'          => 'task',
                'service_log_id'   => 'service-log',
                'promo_code_id'    => 'promo',
                'testimonial_id'   => 'testimonial',
                'meeting_id'       => '',
            ],
            'entities' => [
                'clients'        => 'client',
                'proposals'      => 'proposal',
                'invoices'       => 'invoice',
                'jobs'           => 'project',
                'services'       => 'service',
                'tasks'          => 'task',
                'service_logs'   => 'service-log',
                'service_visits' => 'visit',
                'presets'        => 'preset',
                'items'          => 'item',
                'campaigns'      => 'campaign',
                'promo_codes'    => 'promo',
                'surveys'        => 'survey',
                'testimonials'   => 'testimonial',
                'credit_notes'   => 'credit-note',
            ],
        ];
    }

    public static function setupChecklist(): array
    {
        return [
            [
                'key'      => 'stripe',
                'label'    => __('Stripe connected', 'the-solo-software-group-works'),
                'complete' => Service\StripeService::isConfigured(),
                'url'      => CoreSettings::sectionUrl('integrations'),
            ],
        ];
    }

    // -- Data

    /**
     * The 27 CRM tables in creation order: clients and contacts
     * first, then proposals, jobs, service visits before service
     * logs (the log keys to the visit), invoices, then payments,
     * receipts and credit notes, presets, items, promo codes,
     * campaigns and the feedback modules. A key between two tables
     * that reference each other is added by the one created second,
     * and so are the line tables' keys to items.
     */
    public static function tables(): array
    {
        return [
            T\ClientTable::class,
            T\ContactTable::class,
            T\CompanyRelationTable::class,
            T\ProposalTable::class,
            T\ProposalLineItemTable::class,
            T\AddressTable::class,
            T\JobTable::class,
            T\JobTaskTable::class,
            T\ServiceVisitTable::class,
            T\ServiceLogTable::class,
            T\MeetingTable::class,
            T\InvoiceTable::class,
            T\InvoiceLineItemTable::class,
            T\PaymentTable::class,
            T\ReceiptTable::class,
            T\CreditNoteTable::class,
            T\PresetTable::class,
            T\PresetLineItemTable::class,
            T\PresetTaskTable::class,
            T\ItemTable::class,
            T\PromoCodeTable::class,
            T\CampaignTable::class,
            T\TestimonialTable::class,
            T\SurveyTable::class,
            T\SurveyQuestionTable::class,
            T\SurveyResponseTable::class,
            T\SurveyAnswerTable::class,
        ];
    }

    /**
     * PromoCodeSeeder runs before CampaignSeeder because stock
     * campaigns written around an offer link their stock code at
     * creation. All three belong to paid modules the free build does
     * not carry; the installer checks class_exists() on each.
     */
    public static function seeders(): array
    {
        return [PromoCodeSeeder::class, CampaignSeeder::class, SurveySeeder::class];
    }

    // -- Upgrade

    /**
     * The service steps of 1.1.0 and 1.1.3, in the order they ran
     * when UpgradeRunner held them, and the 2.0.0 steps the
     * namespace move and the app grant need (MIGRATION.md, Step 5);
     * core's own steps for a version run first.
     */
    public static function upgradeSteps(): array
    {
        $steps = Upgrade\CrmUpgradeSteps::class;

        return [
            '1.1.0' => [
                $steps . '::backfillVisitRoots',
                $steps . '::backfillVisitOrigin',
                $steps . '::dropVisitAssignedIndex',
                $steps . '::dropServiceLogJobIndex',
                $steps . '::backfillMeetingHosts',
                $steps . '::stopCompletedServices',
                $steps . '::convergeLiveServices',
            ],
            '1.1.3' => [$steps . '::convergeServiceBilling'],
            '2.0.0' => [
                $steps . '::rewriteStoredClassNames',
                $steps . '::backfillAppGrant',
            ],
            '3.0.0' => [
                $steps . '::dedupeConsolidatedPayments',
                $steps . '::copyInvoiceTaxToLines',
                $steps . '::backfillLineKinds',
                $steps . '::holdPaidSourcesLeftBehind',
            ],
        ];
    }

    public static function settleOwed(?float $deadline): int
    {
        return Upgrade\OwedServiceSchedules::settle($deadline);
    }

    // -- Public surface and cross-app reach

    /**
     * What Books reads through core's contracts: the billing
     * documents, the party behind them, a party's channels
     * (CRM_V2.md, section 5) and the Library's items (section 12).
     */
    public static function provides(): array
    {
        return [
            BillingSource::class => Providers\CrmBillingSource::class,
            Party::class         => Providers\CrmParty::class,
            Recipient::class     => Providers\CrmRecipient::class,
            Items::class         => Providers\CrmItems::class,
        ];
    }
}
