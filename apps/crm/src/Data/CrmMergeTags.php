<?php
// src/Data/CrmMergeTags.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Data;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Public\GoController;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\JobTask;
use TSSG\Works\Crm\Model\PromoCode;
use TSSG\Works\Crm\Model\ServiceLog;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Data\MergeTags;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\NotifierHtml;
use TSSG\Works\Utils\PhotoHtmlBuilder;
use TSSG\Works\Utils\RawHtml;

/**
 * The CRM's merge tags: the groups the picker offers for its
 * records, the categories its notifiers belong to, the context a
 * notice about its records renders with, the image a visit text
 * carries, and the sample values a test send uses. Core's
 * MergeTags keeps the engine and the sender and branding tags;
 * CrmApp hands these to it through the messaging seams
 * (CRM_V2.md, 3.12).
 */
final class CrmMergeTags
{
    /**
     * The tags the CRM's sends fill at dispatch that no group offers:
     * a skipped or moved visit's reason and dates (ServiceVisitService),
     * a field quote request's who and notes (FieldActionService) and
     * the service plan notice's lines (ProposalService). A stock body
     * holds them, so the editor's warning knows them (CrmApp::sentTags()),
     * and sample() samples each.
     */
    public const SENT_TAGS = [
        'visit_skip_reason', 'reschedule_from', 'reschedule_to',
        'requested_by', 'request_notes',
        'plan_first_bill_line', 'plan_visits_line', 'plan_setup_fee_line',
    ];

    /**
     * The tag groups for CRM records, in the picker's order.
     *
     * @return array<string, array<array>>
     */
    public static function groups(): array
    {
        return [
            'Client' => [
                ['tag' => 'client_name',             'label' => 'Client full name'],
                ['tag' => 'client_first_name',       'label' => 'Client first name'],
                ['tag' => 'recipient_greeting_name', 'label' => 'Greeting name (full name, or company persona)'],
                ['tag' => 'client_last_name',        'label' => 'Client last name'],
                ['tag' => 'client_full_label',       'label' => 'Client with company (admin notifications)'],
                ['tag' => 'client_email',            'label' => 'Client email'],
                ['tag' => 'client_phone',            'label' => 'Client phone'],
                ['tag' => 'client_company',          'label' => 'Client company name'],
            ],
            'Proposal' => [
                ['tag' => 'proposal_title',       'label' => 'Proposal title'],
                ['tag' => 'proposal_id',          'label' => 'Proposal reference (QUO-0001)'],
                ['tag' => 'proposal_total',       'label' => 'Proposal total'],
                ['tag' => 'document_type',        'label' => 'Document noun (quote / estimate / proposal)'],
                ['tag' => 'document_type_label',  'label' => 'Document noun capitalized (Quote / Estimate / Proposal)'],
                ['tag' => 'reject_reason',        'label' => 'Rejection reason (if any)'],
                ['tag' => 'deposit_status_line',  'label' => 'Deposit or setup fee status sentence (acceptance confirmation)'],
                ['tag' => 'deposit_cta',          'label' => 'Deposit or setup fee pay button block (acceptance confirmation email)'],
                ['tag' => 'credit_status_line',   'label' => 'Credit status sentence (acceptance confirmation)'],
            ],
            'Project' => [
                ['tag' => 'project_name',       'label' => 'Project title (internal label, admin only)'],
                ['tag' => 'project_id',         'label' => 'Project reference (PROJ-0001)'],
                ['tag' => 'job_reference',      'label' => 'Job reference, project or service (client-safe)'],
                ['tag' => 'project_start_date', 'label' => 'Project start date'],
                ['tag' => 'project_due_date',   'label' => 'Project due date'],
                ['tag' => 'project_admin_link', 'label' => 'Open project in CRM link (admin)'],
            ],
            'Task' => [
                ['tag' => 'task_title',   'label' => 'Task title'],
                ['tag' => 'task_notes',   'label' => 'Task completion notes (email)'],
                ['tag' => 'task_photos',  'label' => 'Task photos (email)'],
                ['tag' => 'completed_by', 'label' => 'Completed by user name'],
            ],
            'Service' => [
                ['tag' => 'service_name',          'label' => 'Service title (internal label, admin only)'],
                ['tag' => 'service_id',            'label' => 'Service reference (SERV-0001)'],
                ['tag' => 'job_reference',         'label' => 'Job reference, project or service (client-safe)'],
                ['tag' => 'service_date',          'label' => 'Next service date'],
                ['tag' => 'service_admin_link',    'label' => 'Open service in CRM link (admin)'],
                ['tag' => 'visit_admin_link',      'label' => 'Open visit in CRM link (servicer)'],
                ['tag' => 'service_renewed_to',    'label' => 'Contract end date'],
                ['tag' => 'service_log_notes',     'label' => 'Service log notes'],
                ['tag' => 'service_log_photos',    'label' => 'Service log photos (email)'],
                ['tag' => 'completed_by',          'label' => 'Completed by user name'],
                ['tag' => 'visit_date',            'label' => 'Visit date'],
                ['tag' => 'visit_time',            'label' => 'Visit time (blank when unset)'],
                ['tag' => 'visit_duration',        'label' => 'Visit duration (blank when unset)'],
                ['tag' => 'service_address',       'label' => 'Visit jobsite address (servicer)'],
                ['tag' => 'visit_address_line',    'label' => 'Visit address block (client, omits when switched off)'],
                ['tag' => 'servicer_name',         'label' => 'Assigned servicer name'],
                ['tag' => 'servicer_photo',        'label' => 'Servicer photo (email)'],
                ['tag' => 'photo_message',         'label' => 'Servicer photo message'],
                ['tag' => 'service_visit_details', 'label' => 'Per-visit note block (omits when empty)'],
                ['tag' => 'visit_calendar_cta',    'label' => 'Add to calendar block (omits until the visit has a link)'],
                ['tag' => 'renewal_terms_line',    'label' => 'Contract term sentence (renewal notice)'],
                ['tag' => 'renewal_cta',           'label' => 'Renewal action block (renewal notice)'],
            ],
            'Meeting' => [
                ['tag' => 'meeting_title',      'label' => 'Meeting title'],
                ['tag' => 'meeting_date',       'label' => 'Meeting date'],
                ['tag' => 'meeting_time',       'label' => 'Meeting time'],
                ['tag' => 'meeting_link',       'label' => 'Meeting page link (client)'],
                ['tag' => 'meeting_ics_link',   'label' => 'Calendar (.ics) download link'],
                ['tag' => 'meeting_admin_link', 'label' => 'Open in CRM link (admin)'],
            ],
            'Invoice' => [
                ['tag' => 'invoice_number',      'label' => 'Invoice number'],
                ['tag' => 'invoice_total',       'label' => 'Invoice total'],
                ['tag' => 'invoice_due_date',    'label' => 'Invoice due date'],
                ['tag' => 'invoice_balance',     'label' => 'Invoice balance due'],
                ['tag' => 'invoice_public_link', 'label' => 'Invoice page link (client)'],
                ['tag' => 'invoice_admin_link',  'label' => 'Open invoice in CRM link (admin)'],
                ['tag' => 'credit_number',       'label' => 'Credit note reference'],
                ['tag' => 'credit_amount',       'label' => 'Credit note amount'],
                ['tag' => 'credit_reason',       'label' => 'Credit note reason'],
                ['tag' => 'credit_memo_link',    'label' => 'Credit memo link (client)'],
                ['tag' => 'job_cta_link',        'label' => 'Job action link (admin)'],
                ['tag' => 'job_cta_label',       'label' => 'Job action label (admin)'],
                ['tag' => 'payment_amount',      'label' => 'Payment amount'],
                ['tag' => 'payment_method',      'label' => 'Payment method'],
                ['tag' => 'receipt_number',      'label' => 'Receipt reference'],
                ['tag' => 'deposit_amount',      'label' => 'Deposit amount'],
                ['tag' => 'refund_amount',       'label' => 'Refund amount'],
                ['tag' => 'refund_reason',       'label' => 'Refund reason'],
                ['tag' => 'line_item_titles',    'label' => 'Line item titles (privacy-gated)'],
            ],
            'Campaign' => [
                ['tag' => 'promo_code',        'label' => 'Promo code (campaign only)'],
                ['tag' => 'promo_amount',      'label' => 'Promo discount amount (campaign only)'],
                ['tag' => 'promo_offer_block', 'label' => 'Promo offer panel, blank with no code (email)'],
                ['tag' => 'promo_offer_line',  'label' => 'Promo offer sentence, blank with no code (MMS)'],
            ],
            'Links' => [
                ['tag' => 'payment_link',             'label' => 'Payment page link'],
                ['tag' => 'receipt_link',             'label' => 'Receipt page link'],
                ['tag' => 'proposal_link',            'label' => 'Proposal page link'],
                ['tag' => 'proposal_admin_link',      'label' => 'Open in CRM link (admin)'],
                ['tag' => 'portal_link',              'label' => 'Client portal link'],
                ['tag' => 'client_admin_link',        'label' => 'Client record link (admin)'],
                ['tag' => 'client_new_proposal_link', 'label' => 'New quote with client prefilled (admin)'],
                ['tag' => 'verify_link',              'label' => 'Email verify link'],
                ['tag' => 'survey_link',              'label' => 'Survey page link'],
                ['tag' => 'survey_response_link',     'label' => 'Survey response admin link'],
                ['tag' => 'survey_score',             'label' => 'Survey response avg score'],
                ['tag' => 'survey_title',             'label' => 'Survey title (internal, for admin notifiers)'],
                ['tag' => 'survey_promo_amount',     'label' => 'Survey reward, e.g. 20% or $15'],
                ['tag' => 'survey_promo_invitation',  'label' => 'Survey promo invitation copy (MMS)'],
                ['tag' => 'survey_promo_block',       'label' => 'Survey promo invitation panel, blank with no promo (email)'],
                ['tag' => 'testimonial_link',         'label' => 'Testimonial link'],
                ['tag' => 'testimonial_admin_link',   'label' => 'Testimonial admin edit link'],
                ['tag' => 'testimonial_rating_stars', 'label' => 'Testimonial rating (star glyphs)'],
                ['tag' => 'testimonial_title',        'label' => 'Testimonial headline the client entered'],
                ['tag' => 'testimonial_quote',        'label' => 'Testimonial body as a quote block (email)'],
                ['tag' => 'sms_optin_link',           'label' => 'SMS opt-in page link'],
                ['tag' => 'marketing_optin_link',     'label' => 'Marketing opt-in page link'],
            ],
        ];
    }

    /**
     * The notifier categories the CRM's records give rise to and
     * the groups each may use. A campaign goes to a client with its
     * promo code and nothing else, so no Links tag has a value
     * there: a survey or payment link would send an empty button.
     *
     * @return array<string, list<string>> category => group names
     */
    public static function contexts(): array
    {
        return [
            'proposal'   => array_merge(MergeTags::UNIVERSAL_GROUPS, ['Proposal']),
            'project'    => array_merge(MergeTags::UNIVERSAL_GROUPS, ['Project', 'Task']),
            'service'    => array_merge(MergeTags::UNIVERSAL_GROUPS, ['Service']),
            'job'        => array_merge(MergeTags::UNIVERSAL_GROUPS, ['Project', 'Task', 'Service']),
            'invoice'    => array_merge(MergeTags::UNIVERSAL_GROUPS, ['Invoice']),
            'engagement' => MergeTags::UNIVERSAL_GROUPS,
            'meeting'    => array_merge(MergeTags::UNIVERSAL_GROUPS, ['Meeting']),
            'campaign'   => ['Client', 'Sender', 'Branding', 'Campaign'],
        ];
    }

    /**
     * The CRM's tags for a notice's records, in the order core's
     * context builder set them: the client, then the invoice and
     * credit note, the project and service, the completed task or
     * service log, the visit, the proposal, the meeting, the
     * testimonial, the survey response and the survey, then the
     * link and promo tags a caller passes in, each defaulting to ''
     * so a tag never reaches a client as a literal. Core's sender
     * and company tags are already set when this runs.
     *
     * @return array<string, mixed> tag => value
     */
    public static function context(array $objects, string $channel): array
    {
        $ctx = [];

        // Client
        if ($client = $objects['client'] ?? null) {
            if (method_exists($client, 'recipientName')) {
                $ctx['client_name']             = $client->recipientName();
                $ctx['client_full_label']       = method_exists($client, 'recipientFullLabel')
                    ? $client->recipientFullLabel()
                    : $client->recipientName();
                $ctx['client_first_name']       = $client->recipientFirstName();
                $ctx['client_last_name']        = $client->recipientLastName();
                $ctx['client_email']            = $client->recipientEmail() ?? '';
                $ctx['client_phone']            = $client->recipientPhone() ?? '';
                $ctx['recipient_greeting_name'] = $client->recipientGreetingName();
            } else {
                $ctx['client_name'] = method_exists($client, 'fullName')
                    ? $client->fullName()
                    : trim(($client->first_name ?? '') . ' ' . ($client->last_name ?? ''));
                $ctx['client_first_name']       = $client->first_name ?? '';
                $ctx['client_full_label']       = $ctx['client_name'];
                $ctx['client_last_name']        = $client->last_name ?? '';
                $ctx['client_email']            = $client->email ?? '';
                $ctx['client_phone']            = $client->phone ?? '';
                $ctx['recipient_greeting_name'] = $ctx['client_name'];
            }
            $ctx['client_company']    = $client->company_name ?? '';
            $ctx['client_admin_link'] = GoController::urlFor($client);
            $cid = (int) ($client->id ?? 0);
            $ctx['client_new_proposal_link'] = $cid
                ? admin_url('admin.php?page=' . AbstractProposal::slugForType('quote') . '&client_id=' . $cid)
                : '';
        }

        // Invoice
        if ($inv = $objects['invoice'] ?? null) {
            $ctx['invoice_number']   = $inv->reference_number ?? '';
            $ctx['invoice_total']    = $inv->formattedTotal();
            $ctx['invoice_due_date'] = $inv->due_date
                ? \TSSG\Works\Utils\FormatUtils::date($inv->due_date)
                : '';
            $ctx['invoice_balance']     = $inv->formattedBalance();
            $ctx['invoice_public_link'] = method_exists($inv, 'publicUrl')
                ? $inv->publicUrl()
                : '';
            $ctx['invoice_admin_link']  = GoController::urlFor($inv);

            // The pay link is the invoice's own public page. Defaulting it
            // here keeps a scheduled reminder, which carries no extra
            // context of its own, from rendering an empty href. An explicit
            // payment_link still wins because extraCtx merges over this
            // context at dispatch time.
            if ($ctx['invoice_public_link'] !== '') {
                $ctx['payment_link'] = $ctx['invoice_public_link'];
            }

            // Privacy-gated line item titles
            $showDetails = Settings::bool(SettingKeys::INCLUDE_LINE_DETAILS_IN_NOTIFICATIONS, false);
            if ($showDetails && $inv->id) {
                $liRepo = new InvoiceLineItemRepository();
                $items  = $liRepo->findByInvoice($inv->id);
                $titles = array_filter(array_map(
                    fn($i) => trim($i->title ?? ''),
                    $items
                ));
                $ctx['line_item_titles'] = implode(', ', $titles);
            } else {
                $ctx['line_item_titles'] = '';
            }
        }

        // Credit note
        if ($cn = $objects['credit_note'] ?? null) {
            $ctx['credit_number'] = $cn->reference_number ?? '';
            $ctx['credit_amount'] = method_exists($cn, 'formattedAmount')
                ? $cn->formattedAmount()
                : (string) ($cn->amount ?? '');
            $ctx['credit_reason'] = $cn->reason ?? '';
            $ctx['credit_memo_link'] = method_exists($cn, 'publicUrl')
                ? $cn->publicUrl()
                : '';
        }

        // Project
        if ($proj = $objects['project'] ?? null) {
            $ctx['project_name']       = $proj->title ?? '';
            $ctx['project_id']         = $proj->reference_number ?? '';
            $ctx['project_start_date'] = !empty($proj->start_date)
                ? FormatUtils::date((string) $proj->start_date)
                : '';
            $ctx['project_due_date']   = !empty($proj->due_date)
                ? FormatUtils::date((string) $proj->due_date)
                : '';
            $ctx['project_admin_link'] = GoController::urlFor($proj);
        }

        // Service
        if ($svc = $objects['service'] ?? null) {
            $ctx['service_name']       = $svc->title ?? '';
            $ctx['service_id']         = $svc->reference_number ?? '';
            $ctx['service_date']       = $svc->next_service_date
                ? FormatUtils::date((string) $svc->next_service_date)
                : '';
            $ctx['service_admin_link'] = GoController::urlFor($svc);
            $ctx['service_renewed_to'] = !empty($svc->contract_end)
                ? FormatUtils::date((string) $svc->contract_end)
                : '';

            $ctx += self::renewalTags($svc, $channel);
        }

        // Client-safe identity for the job behind a notice, whatever
        // type it is. A title is an internal index label the client
        // was never shown; the reference is what they can quote back.
        if ($job = $objects['project'] ?? $objects['service'] ?? null) {
            $ctx['job_reference'] = $job->reference_number ?? '';
        }

        // Completed task, for the client notification
        if ($task = $objects['task'] ?? null) {
            $ctx['task_title']  = $task->title ?: 'Untitled task';
            $ctx['task_notes']  = MergeTags::noteBlock(
                (string) ($task->completed_notes ?? ''),
                $channel,
                'Notes'
            );
            $ctx['task_photos'] = $channel === MergeTags::CHANNEL_MMS
                ? ''
                : PhotoHtmlBuilder::build(JobTask::class, (int) $task->id);
        }

        // Completed service log, for the client notification
        if ($serviceLog = $objects['service_log'] ?? null) {
            $ctx['service_log_notes']  = MergeTags::noteBlock(
                (string) ($serviceLog->notes ?? ''),
                $channel,
                'Notes'
            );
            $ctx['service_log_photos'] = $channel === MergeTags::CHANNEL_MMS
                ? ''
                : PhotoHtmlBuilder::build(ServiceLog::class, (int) $serviceLog->id);
        }

        // Service visit reminders
        if ($visit = $objects['service_visit'] ?? null) {
            $ctx += self::visitTags(
                $visit,
                $objects['service'] ?? null,
                $channel,
                MergeTags::senderUserId($objects)
            );
        }

        // Proposal
        if ($prop = $objects['proposal'] ?? null) {
            $ctx['proposal_title'] = $prop->title ?? '';
            $ctx['proposal_id']    = $prop->reference_number ?? '';
            $ctx['proposal_total'] = $prop->total ?? '';
            $ctx['document_type']  = method_exists($prop, 'documentNoun')
                ? $prop->documentNoun()
                : 'proposal';
            $ctx['document_type_label'] = ucfirst($ctx['document_type']);
            $ctx['proposal_admin_link'] = GoController::urlFor($prop);
            $ctx['reject_reason'] = MergeTags::reasonBlock((string) ($prop->reject_reason ?? ''), $channel);
            $ctx['deposit_status_line'] = '';
            $ctx['deposit_cta']         = '';
            $ctx['credit_status_line']  = '';
        }

        // Meeting: a client's decline. Its title and date ride the
        // caller's extra context, which is the same on every channel;
        // the reason is built here, where the channel is known.
        if ($meeting = $objects['meeting'] ?? null) {
            $ctx['reject_reason'] = MergeTags::reasonBlock((string) ($meeting->reject_reason ?? ''), $channel);
        }

        // Testimonial
        if ($t = $objects['testimonial'] ?? null) {
            $rating = (int) ($t->rating ?? 0);
            $stars  = '';
            for ($i = 1; $i <= 5; $i++) {
                $stars .= $i <= $rating ? "\xE2\x98\x85" : "\xE2\x98\x86";
            }
            $ctx['testimonial_rating_stars'] = $stars;
            $ctx['testimonial_title'] = (string) ($t->title ?? '');

            // The client picked how they wanted to be credited on the
            // public form; fall back to the account name when they
            // left it blank.
            $ctx['testimonial_quote'] = NotifierHtml::quote(
                (string) ($t->body ?? ''),
                trim((string) ($t->display_name ?? ''))
                    ?: (string) ($ctx['client_name'] ?? '')
            );

            if (method_exists($t, 'publicUrl')) {
                $ctx['testimonial_link'] = $t->publicUrl();
            }
            $ctx['testimonial_admin_link'] = GoController::urlFor($t);
        }

        // Survey response
        if ($r = $objects['survey_response'] ?? null) {
            if (method_exists($r, 'publicUrl')) {
                $ctx['survey_link'] = $r->publicUrl();
            }
            $ctx['survey_response_link'] = GoController::urlFor($r);
            if (isset($r->avg_score) && $r->avg_score !== null && $r->avg_score !== '') {
                $ctx['survey_score'] = number_format((float) $r->avg_score, 0) . ' / 100';
            }
        }

        // Survey (template-level fields).
        //
        // survey_promo_invitation only resolves to the saved
        // copy when the survey actually has an active promo
        // configured. "Configured" is mode-dependent:
        //   existing    requires a non-zero template id
        //   single_use  requires both type and amount to be
        //               filled in (the column-level config
        //               for the ad-hoc generator)
        // Otherwise the key is set to '' so the merge tag
        // silently disappears at resolve() time -- the
        // literal never leaks into the recipient's view.
        if ($s = $objects['survey'] ?? null) {
            $ctx['survey_title'] = method_exists($s, 'displayTitle')
                ? $s->displayTitle()
                : (string) ($s->title ?? '');

            $invitation = '';
            $allowCta   = (int) ($s->allow_testimonial_cta ?? 0) === 1;
            $promoMode  = (string) ($s->promo_mode ?? 'none');

            $promoConfigured = false;
            if ($promoMode === 'existing') {
                $promoConfigured = (int) ($s->promo_template_id ?? 0) > 0;
            } elseif ($promoMode === 'single_use') {
                $type   = (string) ($s->single_use_discount_type ?? '');
                $amount = (float) ($s->single_use_discount_amount ?? 0);
                $promoConfigured = $type !== '' && $amount > 0;
            }

            if ($allowCta && $promoConfigured) {
                $msg = trim((string) ($s->promo_invitation_message ?? ''));
                if ($msg !== '') {
                    $invitation = $msg;
                }
            }

            // Two shapes off one gate: the bare sentence for MMS, and
            // the panel for email, which has to carry its own block
            // element so an unconfigured promo leaves no empty gap.
            $ctx['survey_promo_invitation'] = $invitation;
            $ctx['survey_promo_amount'] = $promoConfigured
                ? self::surveyDiscountLabel($s)
                : '';
            $ctx['survey_promo_block'] = $invitation === ''
                ? ''
                : NotifierHtml::callout(esc_html($invitation), 'money');
        }

        // Links -- populated by caller or NotificationService at send time.
        $linkTags = [
            'payment_link', 'receipt_link',
            'proposal_link', 'proposal_admin_link', 'portal_link',
            'client_admin_link', 'client_new_proposal_link',
            'survey_link', 'survey_response_link',
            'survey_score',
            'survey_title', 'survey_promo_invitation',
            'survey_promo_block', 'survey_promo_amount',
            'testimonial_link',
            'testimonial_admin_link',
            'testimonial_rating_stars',
            'testimonial_title', 'testimonial_quote',
        ];

        foreach ($linkTags as $tag) {
            if (!isset($ctx[$tag])) {
                $ctx[$tag] = $objects[$tag] ?? '';
            }
        }

        // Campaign -- promo values injected by CampaignSendService.
        // Every one defaults to empty so a notifier reusing a campaign
        // template never leaks a literal tag to a client.
        $promoTags = [
            'promo_code', 'promo_amount',
            'promo_offer_block', 'promo_offer_line',
        ];

        foreach ($promoTags as $tag) {
            if (!isset($ctx[$tag])) {
                $ctx[$tag] = $objects[$tag] ?? '';
            }
        }

        return $ctx;
    }

    /**
     * Visit reminder tags.
     *
     * The address resolves twice on purpose. {service_address} is
     * the bare line for the servicer, who always needs to know
     * where they are going. {visit_address_line} is the
     * client-facing block the service can switch off, and it
     * carries its own wrapper so switching it off removes the whole
     * line rather than leaving an empty one.
     *
     * @param object      $visit   ServiceVisit
     * @param object|null $service Parent service when the caller
     *                             already holds it
     */
    private static function visitTags(
        object  $visit,
        ?object $service,
        string  $channel,
        int     $senderUserId = 0
    ): array {
        $svc = $service
            ?? (method_exists($visit, 'service') ? $visit->service() : null);

        $servicer     = self::visitServicer($visit, $svc);
        $servicerId   = $servicer['id'];
        $servicerName = $servicer['name'];

        // A multi-day visit names its whole span ("Oct 10 - Oct 19,
        // 2026"); a single day reads as before.
        // The visit's own page opens at the field tier, so this is
        // the link a servicer notice carries: a Servicer cannot open
        // the service or the client.
        $ctx = [
            'servicer_name'    => $servicerName,
            'visit_admin_link' => empty($visit->id)
                ? ''
                : GoController::recordUrl('visit', (int) $visit->id),
            'visit_date'       => match (true) {
                empty($visit->scheduled_date)           => '',
                method_exists($visit, 'formattedDates') => $visit->formattedDates(),
                default                                 => FormatUtils::date($visit->scheduled_date),
            },
        ];

        $time = method_exists($visit, 'effectiveTime')
            ? $visit->effectiveTime($svc)
            : null;
        $ctx['visit_time'] = $time
            ? ' at ' . FormatUtils::time($time)
            : '';

        $duration = method_exists($visit, 'effectiveDuration')
            ? $visit->effectiveDuration($svc)
            : null;
        $ctx['visit_duration'] = $duration
            ? FormatUtils::duration($duration)
            : '';

        $ctx['service_visit_details'] = MergeTags::noteBlock(
            (string) ($visit->details ?? ''),
            $channel
        );

        $ctx['visit_calendar_cta'] = self::calendarCta($visit, $channel);

        $jobsite = method_exists($visit, 'effectiveJobsite')
            ? $visit->effectiveJobsite($svc)
            : null;
        $address = $jobsite ? $jobsite->singleLine() : '';

        // A servicer notice names where the work is. With no jobsite
        // on file, say so: an empty cell reads as a rendering fault,
        // and a blank in the MMS sentence reads as a dropped word.
        $ctx['service_address']    = $address !== ''
            ? $address
            : 'No location given';
        $ctx['visit_address_line'] = MergeTags::addressBlock(
            $address,
            !empty($svc->include_visit_address),
            $channel
        );

        // The photo block renders only when the toggle is on and
        // the servicer is a resolvable CRM user. The name is
        // pre-resolved into the message (the {sender_name} into
        // {signoff} precedent) so tag order can never leave a
        // dangling token in the rendered output.
        //
        // photo_message carries its own wrapper for the same reason
        // visit_address_line does: a service with the toggle off
        // would otherwise leave an empty centered paragraph behind in
        // the email.
        $showServicer = self::showsServicerPhoto($servicer, $svc);

        if ($showServicer) {
            $template = trim((string) ($svc->client_reminder_message ?? ''))
                ?: self::defaultReminderMessage($servicerId, $senderUserId);
            $ctx['photo_message'] = MergeTags::photoMessageBlock(
                str_replace(
                    '{servicer_name}', $servicerName, (string) $template
                ),
                $channel
            );
            $ctx['servicer_photo'] = PhotoHtmlBuilder::fromUserPhoto($servicerId);
        } else {
            $ctx['photo_message']  = '';
            $ctx['servicer_photo'] = '';
        }

        return $ctx;
    }


    /**
     * The user responsible for a visit: the visit's own assignee,
     * else the service's. The name is the CRM display name only,
     * per the client-facing rule, so an account that never filled
     * in My Profile resolves to id > 0 with an empty name.
     *
     * @return array{id:int,name:string}
     */
    private static function visitServicer(object $visit, ?object $svc): array
    {
        $managerId  = (int) ($svc->assigned_to ?? 0);
        $servicerId = method_exists($visit, 'assignedUserId')
            ? $visit->assignedUserId($managerId)
            : 0;

        return [
            'id'   => $servicerId,
            'name' => $servicerId > 0
                ? UserSettings::displayNameOverride($servicerId)
                : '',
        ];
    }


    /**
     * Whether a visit notice introduces its servicer: the service
     * toggle is on and the servicer resolves to a named CRM user.
     * One answer for the email block and the MMS media, so the two
     * channels can never disagree about whether the photo appears.
     *
     * @param array{id:int,name:string} $servicer
     */
    private static function showsServicerPhoto(array $servicer, ?object $svc): bool
    {
        return $servicer['name'] !== ''
            && !empty($svc->include_servicer_photo);
    }


    /**
     * Image to attach to a text built from these objects, or null.
     *
     * A text cannot carry {servicer_photo}: the tag renders email
     * markup, and an MMS shows an image only as Twilio media. So
     * the reminder's photo rides beside the body instead, resolved
     * here under exactly the conditions the email block uses.
     * NotificationService hands the URL to MmsService::send(),
     * where a notifier's own image attachment still takes
     * precedence.
     *
     * The URL is the servicer's profile photo, which is a pasted
     * public URL, never a file in the private uploads tree, so
     * Twilio can fetch it.
     */
    public static function mmsMediaUrl(array $objects): ?string
    {
        $visit = $objects['service_visit'] ?? null;
        if (!$visit) {
            return null;
        }

        $svc = $objects['service']
            ?? (method_exists($visit, 'service') ? $visit->service() : null);

        $servicer = self::visitServicer($visit, $svc);
        if (!self::showsServicerPhoto($servicer, $svc)) {
            return null;
        }

        $url = PhotoHtmlBuilder::userPhotoUrl($servicer['id']);

        return $url !== '' ? $url : null;
    }


    /**
     * Add-to-calendar block for a visit notice.
     *
     * The link serves an .ics file, which every mainstream calendar
     * opens, rather than a provider-specific URL that would work for
     * one client's calendar and not another's. A visit with no link
     * yet renders nothing at all, so the surrounding copy never
     * points at a dead button.
     *
     * @param object $visit ServiceVisit
     */
    private static function calendarCta(object $visit, string $channel): RawHtml|string
    {
        $url = method_exists($visit, 'calendarUrl')
            ? $visit->calendarUrl()
            : '';

        if ($url === '') {
            return '';
        }

        return $channel === MergeTags::CHANNEL_MMS
            ? 'Add to your calendar: ' . $url
            : NotifierHtml::button($url, 'Add to calendar', 'periwinkle');
    }


    /**
     * Contract renewal tags for the renewal notice.
     *
     * Both are computed here rather than passed in, because the
     * notice is queued weeks ahead of its send date and the
     * operator can flip auto-renew in between. Reading the service
     * at render time means the message always describes the
     * arrangement that is actually in force.
     *
     * @param object $service Service
     */
    private static function renewalTags(object $service, string $channel): array
    {
        if (!method_exists($service, 'renewedEndDate')) {
            return ['renewal_terms_line' => '', 'renewal_cta' => ''];
        }

        $end = $service->contract_end ?? null;
        if (empty($end)) {
            return ['renewal_terms_line' => '', 'renewal_cta' => ''];
        }

        $endLabel = FormatUtils::date((string) $end);
        $newEnd   = $service->renewedEndDate();
        $newLabel = $newEnd ? FormatUtils::date($newEnd) : '';

        if (!empty($service->auto_renew)) {
            return [
                'renewal_terms_line' => 'Your current term ends on ' . $endLabel
                    . ', and your service renews automatically through '
                    . $newLabel . '. There is nothing you need to do.',
                'renewal_cta' => '',
            ];
        }

        $line = 'Your current term ends on ' . $endLabel . '.';

        if (!$service->clientRenewalAvailable()) {
            return [
                'renewal_terms_line' => $line,
                'renewal_cta' => self::renewalContactLine($channel),
            ];
        }

        $url = $service->publicRenewUrl();

        return [
            'renewal_terms_line' => $line,
            'renewal_cta' => $channel === MergeTags::CHANNEL_MMS
                ? 'Renew through ' . $newLabel . ': ' . $url
                : RawHtml::from(
                    NotifierHtml::button($url, 'Renew my service', 'money')
                    . NotifierHtml::note(
                        'One tap renews your service through ' . $newLabel . '.'
                    )
                ),
        ];
    }


    private static function renewalContactLine(string $channel): RawHtml|string
    {
        $copy = 'Reach out to us and we will take care of the renewal for you.';

        return $channel === MergeTags::CHANNEL_MMS
            ? $copy
            : RawHtml::from('<p>' . $copy . '</p>');
    }


    /**
     * Default introduction for the servicer photo block.
     *
     * On a one-person business the servicer and the sender are the
     * same human, and the third-person default has them announce
     * themselves by name and then sign that same name at the foot of
     * the message. Speaking in the first person when the two match
     * reads the way the recipient expects.
     *
     * Deliberately says nothing about what the work is or what will
     * happen: any service, any trade, any visit length. A message the
     * operator wrote themselves wins over both of these.
     */
    private static function defaultReminderMessage(
        int $servicerId,
        int $senderUserId
    ): string {
        return ($servicerId > 0 && $servicerId === $senderUserId)
            ? 'I will be your servicer.'
            : 'Your servicer will be {servicer_name}.';
    }


    /**
     * The survey's reward as a client would read it: the linked
     * template's discount in existing mode, or the configured
     * single-use discount otherwise.
     *
     * This exists so invitation copy has a tag for the amount.
     * Without one the only survey promo tag available was
     * survey_promo_invitation, which resolves to the invitation
     * itself, so anything reaching for it inside that field
     * rendered the sentence nested inside a copy of itself.
     */
    private static function surveyDiscountLabel(object $survey): string
    {
        $mode = (string) ($survey->promo_mode ?? 'none');

        if ($mode === 'existing') {
            $template = PromoCode::find((int) ($survey->promo_template_id ?? 0));

            return $template ? $template->formattedDiscount() : '';
        }

        $type   = (string) ($survey->single_use_discount_type ?? '');
        $amount = (float) ($survey->single_use_discount_amount ?? 0);

        if ($type === '' || $amount <= 0) {
            return '';
        }

        // Formatted the same way PromoCode::formattedDiscount()
        // does, so a survey's own reward and a linked template's
        // read identically to the client.
        return $type === 'percent'
            ? rtrim(rtrim(number_format($amount, 2), '0'), '.') . '%'
            : FormatUtils::currency($amount);
    }

    /**
     * Sample values for a test send, one per CRM tag, for the
     * channel being rendered. The servicer is sampled as the
     * tester, from the same name and photo a real send reads.
     *
     * @return array<string, RawHtml|string>
     */
    public static function sample(string $channel): array
    {
        $user       = wp_get_current_user();
        $senderName = UserSettings::displayName();
        $mms        = $channel === MergeTags::CHANNEL_MMS;

        return [
            'client_name'       => 'Jane Doe',
            'client_first_name' => 'Jane',
            'client_last_name'  => 'Doe',
            'client_email'      => 'jane@example.com',
            'client_phone'      => '(555) 123-4567',
            'client_company'    => 'Doe Industries',
            'client_full_label'       => 'Jane Doe (Doe Industries)',
            'client_admin_link'       => '#client-admin-test',
            'recipient_greeting_name' => 'Jane Doe',
            'proposal_title'      => 'Website Redesign',
            'proposal_id'         => 'QUO-0042',
            'proposal_total'      => '$5,000.00',
            'document_type'       => 'quote',
            'document_type_label' => 'Quote',
            'reject_reason'       => MergeTags::reasonBlock(
                'Going a different direction this year.',
                $channel
            ),
            'project_name'       => 'Website Redesign',
            'project_id'         => 'PROJ-0018',
            'job_reference'      => 'PROJ-0018',
            'project_start_date' => 'April 1, 2026',
            'project_due_date'   => 'May 15, 2026',
            'project_admin_link' => '#project-admin-test',
            'task_title'   => 'Install the new fixtures',
            'task_notes'   => MergeTags::noteBlock(
                'Fixtures installed and tested.',
                $channel,
                'Notes'
            ),
            'completed_by' => 'Alex Rivera',

            // Photo tags render real markup in production. A test
            // send has no files to point at, and a broken image is
            // a worse preview than none.
            'task_photos'        => '',
            'service_log_photos' => '',
            'service_name'          => 'Monthly Maintenance',
            'service_id'            => 'SERV-0007',
            'service_date'          => 'April 15, 2026',
            'service_admin_link'    => '#service-admin-test',
            'visit_admin_link'      => '#visit-admin-test',
            'service_renewed_to'    => 'April 30, 2027',
            'service_log_notes'     => MergeTags::noteBlock(
                'Replaced the filter and cleared the condensate line.',
                $channel,
                'Notes'
            ),
            'visit_date'            => 'April 15, 2026',
            'visit_time'            => ' at 9:00 AM',
            'visit_duration'        => '1 hr 30 min',
            'service_address'       => '123 Main St, New York, NY 10001',
            // Servicer is sampled as the tester, from the same name and
            // photo a real send reads, so the block previews with the
            // details actually configured rather than a placeholder.
            // That makes the tester their own servicer, which is the
            // case the first-person default covers, so the caption
            // previews in that form.
            'servicer_name'         => $senderName,
            'servicer_photo'        => PhotoHtmlBuilder::fromUserPhoto($user->ID),
            'photo_message'         => MergeTags::photoMessageBlock(
                'I will be your servicer.',
                $channel
            ),

            // Self-omitting blocks. Sampled populated so a test send
            // shows the fullest shape the template can take: markup
            // for email, plain text for MMS. The two calls to action
            // take a visit or a service in buildContext, so their
            // text forms are written out here in the words of
            // MergeTags::calendarCta() and renewalTags().
            'visit_address_line'    => MergeTags::addressBlock(
                '123 Main St, New York, NY 10001',
                true,
                $channel
            ),
            'service_visit_details' => MergeTags::noteBlock(
                'Gate code is 1234.',
                $channel
            ),
            'visit_calendar_cta'    => $mms
                ? 'Add to your calendar: #calendar-test'
                : NotifierHtml::button('#calendar-test', 'Add to calendar', 'periwinkle'),
            'renewal_terms_line'    =>
                'Your current term ends on April 30, 2026.',
            'renewal_cta'           => $mms
                ? 'Renew through April 30, 2027: #renew-test'
                : RawHtml::from(
                    NotifierHtml::button('#renew-test', 'Renew my service', 'money')
                    . NotifierHtml::note(
                        'One tap renews your service through April 30, 2027.'
                    )
                ),

            // Leading space is part of the value: these are appended
            // mid-sentence by the visit notifiers.
            'visit_skip_reason' => ' Reason: the site was inaccessible.',
            'reschedule_from'   => 'April 15, 2026',
            'reschedule_to'     => 'April 22, 2026',

            // The field quote request (service-quote-requested).
            'requested_by'      => 'Alex Rivera',
            'request_notes'     => 'The back gate hinge is broken and the fence is leaning.',
            'meeting_title'      => 'Project Kickoff',
            'meeting_date'       => 'April 10, 2026',
            'meeting_time'       => '2:00 PM',
            'meeting_link'       => '#meeting-test',
            'meeting_ics_link'   => '#meeting-ics-test',
            'meeting_admin_link' => '#meeting-admin-test',
            'invoice_number'   => 'INV-4001',
            'invoice_total'    => '$1,250.00',
            'invoice_due_date' => 'April 30, 2026',
            'invoice_balance'  => '$1,250.00',
            'invoice_public_link' => '#invoice-test',
            'invoice_admin_link'  => '#invoice-admin-test',
            'credit_number'       => 'CN-5001',
            'credit_amount'       => '$75.00',
            'credit_reason'       => 'Overpayment on invoice INV-4001',
            'credit_memo_link'    => 'https://example.com/tssg/memo/sample-token',
            'payment_amount'      => '$500.00',
            'payment_method'      => 'Card',
            'receipt_number'      => 'RCP-6001',
            'deposit_amount'      => '$250.00',
            'refund_amount'       => '$125.00',
            'refund_reason'       => 'Scope reduced after review',
            'job_cta_link'        => '#job-test',
            'job_cta_label'       => 'View the job',
            'line_item_titles'    => 'Site prep, Materials, Labor',
            'deposit_cta'         => NotifierHtml::button(
                '#deposit-invoice-test',
                'Pay the deposit',
                'money'
            ),
            'deposit_status_line' => 'Your deposit invoice is ready and is due upon receipt. You can review and pay it here: #deposit-invoice-test',
            'credit_status_line'  => 'Because the agreed scope went down, you have overpaid by $75.00. We will gladly refund it, or keep it on file as a credit toward future work -- just reply to let us know.',

            // The service-plan-activated notice, injected at dispatch
            // by ProposalService.
            'plan_first_bill_line' => 'First recurring invoice on May 1, 2026.',
            'plan_visits_line'     => '12 visits are on the schedule.',
            'plan_setup_fee_line'  => 'The setup fee invoice (INV-4002) went to the client with the signed copy.',
            'payment_link'         => '#payment-test',
            'receipt_link'         => '#receipt-test',
            'proposal_link'        => '#proposal-test',
            'portal_link'          => '#portal-test',
            'proposal_admin_link'      => '#proposal-admin-test',
            'client_new_proposal_link' => '#new-proposal-test',

            // Engagement. survey_score matches the 0-100 scale the
            // response column stores, not a star rating.
            'survey_link'          => '#survey-test',
            'survey_response_link' => '#survey-response-test',
            'survey_score'         => '85 / 100',
            'survey_title'         => 'General Satisfaction Survey',
            'survey_promo_amount'  => '20%',
            'survey_promo_invitation' =>
                'Finish the survey and we will send you a thank-you code.',
            'survey_promo_block' => NotifierHtml::callout(
                'Finish the survey and we will send you a thank-you code.',
                'money'
            ),
            'testimonial_link'         => '#testimonial-test',
            'testimonial_admin_link'   => '#testimonial-admin-test',
            'testimonial_rating_stars' => "\xE2\x98\x85\xE2\x98\x85\xE2\x98\x85\xE2\x98\x85\xE2\x98\x86",
            'testimonial_title'        => 'Showed up when they said they would',
            'testimonial_quote'        => NotifierHtml::quote(
                'They were on time, tidy, and the price matched the quote. '
                . 'I would use them again without hesitating.',
                'Jane D.'
            ),

            // Campaign. Both promo shapes render populated here so a
            // test send shows what a linked code looks like.
            'promo_code'        => 'SAVE20',
            'promo_amount'      => '20%',
            'promo_offer_block' => NotifierHtml::callout(
                'Use code <strong>SAVE20</strong> for 20% off your next '
                . 'service.<br>Expires Dec 12, 2026.',
                'money'
            ),
            'promo_offer_line'  =>
                'Use code SAVE20 for 20% off. Expires Dec 12, 2026.',
        ];
    }
}
