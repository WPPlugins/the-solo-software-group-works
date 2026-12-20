<?php
// src/Data/CrmStockNotifiers.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Data;

defined('ABSPATH') || exit;

/**
 * The CRM's stock notifiers: the metadata (title, category,
 * recipient, required tags, channel defaults, the event line the
 * editor shows) of every notifier its records give rise to, in
 * the shape core's StockMessages keeps its own. Bodies live beside
 * this class in StockNotifiers/, {slug}-{type}.php, and all()
 * names each entry's file base so core loads them from here.
 * CrmApp::stockNotifiers() hands the result to core, which seeds
 * them, resets to them and falls back to them (MessageSeeder,
 * ResetToDefaultHandler, NotificationService).
 */
final class CrmStockNotifiers
{
    private const REGISTRY = [
        // -- System -------------------------

        'verify-email' => [
            'title'          =>
                'Email Verification',
            'category'       => 'system',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'verify_link',
            ],
            'defaults' => [
                'email' => true,
            ],
            'description'    =>
                'Email verification requested',
        ],
        'welcome-client' => [
            'title'          =>
                'Welcome New Client',
            'category'       => 'system',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'company_name',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'New client created',
        ],

        // -- Proposal -----------------------

        'proposal-sent' => [
            'title'          => 'Proposal Sent',
            'category'       => 'proposal',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'proposal_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Proposal sent to client',
        ],
        'proposal-confirmation' => [
            'title'          => 'Proposal Confirmation',
            'category'       => 'proposal',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Client confirmation after accepting a proposal',
        ],
        'proposal-accepted' => [
            'title'          =>
                'Proposal Accepted (Admin)',
            'category'       => 'proposal',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_name', 'proposal_title',
                'proposal_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Client accepts proposal',
        ],
        'proposal-rejected' => [
            'title'          =>
                'Proposal Rejected (Admin)',
            'category'       => 'proposal',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_name', 'proposal_title',
                'proposal_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Client declines proposal',
        ],
        'proposal-requested' => [
            'title'          =>
                'Quote/Estimate Requested (Admin)',
            'category'       => 'proposal',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_name',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Client requests a proposal',
        ],
        'proposal-expiring' => [
            'title'          =>
                'Proposal Expiring Soon',
            'category'       => 'proposal',
            'recipient_type' => 'both',
            'required_tags'  => [
                'proposal_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Proposal expiration approaching',
        ],
        'proposal-expired' => [
            'title'          =>
                'Proposal Expired (Admin)',
            'category'       => 'proposal',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_name', 'proposal_title',
                'proposal_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Proposal passed expiration date',
        ],
        'proposal-viewed' => [
            'title'          =>
                'Proposal Viewed (Admin)',
            'category'       => 'proposal',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_name', 'proposal_title',
                'proposal_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => false,
            ],
            'description'    =>
                'Client viewed proposal',
        ],
        'proposal-followup' => [
            'title'          =>
                'Proposal Follow-up',
            'category'       => 'proposal',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'proposal_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Follow-up reminder for unanswered proposal',
        ],

        // -- Project ------------------------

        'project-reminder' => [
            'title'          =>
                'Project Reminder',
            'category'       => 'project',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'project_name',
                'project_start_date',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Project start date approaching',
        ],
        'project-due' => [
            'title'          =>
                'Project Due (Admin)',
            'category'       => 'project',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'project_name',
                'project_due_date',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Project due date approaching',
        ],
        'task-due' => [
            'title'          =>
                'Task Due (Admin)',
            'category'       => 'project',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'project_name',
                'task_title',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Task due date approaching',
        ],
        'task-completed' => [
            'title'          => 'Task Completed',
            'category'       => 'project',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name',
                'task_notes',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Notifies client when task completed',
        ],

        // -- Service ------------------------

        'service-visit-reminder' => [
            'title'          => 'Visit Reminder (Client)',
            'category'       => 'service',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'visit_date',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Reminds the client before each scheduled visit',
        ],
        'service-visit-servicer' => [
            'title'          => 'Visit Reminder (Servicer)',
            'category'       => 'service',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'service_name', 'visit_date',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Reminds the assigned servicer before each visit',
        ],
        'service-end' => [
            'title'          => 'Service Ended (Owner)',
            'category'       => 'service',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'service_name', 'client_full_label',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Owner heads-up when a service term ends',
        ],
        'service-log-incomplete' => [
            'title'          => 'Incomplete Service Log (Servicer)',
            'category'       => 'service',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'service_name', 'visit_date',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Reminds the servicer when a visit log is not completed',
        ],
        'service-visit-skipped-servicer' => [
            'title'          => 'Visit Skipped (Servicer)',
            'category'       => 'service',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'service_name', 'visit_date',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Notifies the servicer when a visit is skipped',
        ],
        'service-visit-skipped-client' => [
            'title'          => 'Visit Skipped (Client)',
            'category'       => 'service',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'visit_date',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Courtesy notice to the client when a visit is skipped',
        ],
        'service-visit-rescheduled-servicer' => [
            'title'          => 'Visit Rescheduled (Servicer)',
            'category'       => 'service',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'service_name',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Notifies the servicer when a visit is rescheduled',
        ],
        'service-visit-rescheduled-client' => [
            'title'          => 'Visit Rescheduled (Client)',
            'category'       => 'service',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Courtesy notice to the client when a visit is rescheduled',
        ],
        'service-quote-requested' => [
            'title'          => 'Quote Requested (Service Lead)',
            'category'       => 'service',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'service_name', 'proposal_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'A servicer asks the service lead for a quote from a visit',
        ],
        'service-log-complete' => [
            'title'          =>
                'Service Log Complete',
            'category'       => 'service',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name',
                'service_date',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Notifies client when service log completed',
        ],
        'service-renew' => [
            'title'          => 'Service Renewal (Client)',
            'category'       => 'service',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Renewal reminder to the client near the term end',
        ],
        'service-renewed' => [
            'title'          => 'Service Renewed (Client)',
            'category'       => 'service',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'service_renewed_to',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Confirms to the client that their service is renewed',
        ],
        'service-renewed-owner' => [
            'title'          => 'Service Renewed (Owner)',
            'category'       => 'service',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'service_name', 'service_renewed_to',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Copy for the record when a service contract renews',
        ],
        'service-plan-activated' => [
            'title'          => 'Service Plan Activated (Admin)',
            'category'       => 'service',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'proposal_title',
                'service_name', 'service_admin_link',
                'invoice_number',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Accepted service plan provisioned its service and billing (admin notification)',
        ],
        'service-plan-pending' => [
            'title'          => 'Service Plan Pending (Admin)',
            'category'       => 'service',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'proposal_title',
                'proposal_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Accepted service plan awaiting a provisioning decision (admin notification)',
        ],

        // -- Meeting -----------------------

        'meeting-request' => [
            'title'          =>
                'Meeting Request',
            'category'       => 'meeting',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'meeting_title',
                'meeting_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Meeting request sent to client',
        ],
        'meeting-accepted' => [
            'title'          =>
                'Meeting Accepted (Admin)',
            'category'       => 'meeting',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'meeting_title',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Client accepted meeting',
        ],
        'meeting-rejected' => [
            'title'          =>
                'Meeting Declined (Admin)',
            'category'       => 'meeting',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'meeting_title',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Client declined meeting',
        ],
        'meeting-rescheduled' => [
            'title'          =>
                'Meeting Rescheduled (Admin)',
            'category'       => 'meeting',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'meeting_title',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Client proposed alternative time',
        ],
        'meeting-confirmed' => [
            'title'          =>
                'Meeting Confirmed',
            'category'       => 'meeting',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'meeting_title',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Admin confirmed a meeting: the client\'s proposed time, or one already agreed',
        ],
        'meeting-booked' => [
            'title'          =>
                'Meeting Booked (Client)',
            'category'       => 'meeting',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'meeting_title',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Client accepted meeting (confirmation receipt)',
        ],
        'meeting-cancelled' => [
            'title'          =>
                'Meeting Cancelled',
            'category'       => 'meeting',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Meeting cancelled by admin',
        ],

        // -- Invoice ------------------------

        // -- Invoice ------------------------

        'invoice-sent' => [
            'title'          => 'Invoice Sent',
            'category'       => 'invoice',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'invoice_number',
                'invoice_balance', 'payment_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Invoice delivered to client',
        ],
        'invoice-viewed' => [
            'title'          =>
                'Invoice Viewed (Admin)',
            'category'       => 'invoice',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'invoice_number',
                'invoice_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => false,
            ],
            'description'    =>
                'Client opened the invoice (admin notification)',
        ],
        'invoice-paid' => [
            'title'          =>
                'Invoice Paid (Admin)',
            'category'       => 'invoice',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'invoice_number',
                'payment_amount', 'invoice_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Payment received in full (admin notification)',
        ],
        'invoice-partial-payment' => [
            'title'          =>
                'Partial Payment (Admin)',
            'category'       => 'invoice',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'invoice_number',
                'payment_amount', 'invoice_balance',
                'invoice_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Partial payment received (admin notification)',
        ],
        'invoice-payment-receipt' => [
            'title'          =>
                'Payment Receipt',
            'category'       => 'invoice',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'invoice_number',
                'payment_amount', 'receipt_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Payment receipt sent to client',
        ],
        'invoice-pastdue' => [
            'title'          =>
                'Invoice Past Due',
            'category'       => 'invoice',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'invoice_number',
                'invoice_balance', 'payment_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Invoice past due date',
        ],
        'invoice-overdue' => [
            'title'          =>
                'Invoice Overdue (Admin)',
            'category'       => 'invoice',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'invoice_number',
                'invoice_balance', 'invoice_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Invoice past due (admin notification)',
        ],
        'deposit-paid' => [
            'title'          =>
                'Deposit Paid (Admin)',
            'category'       => 'invoice',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'invoice_number',
                'deposit_amount', 'invoice_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Deposit received on an invoice (admin notification)',
        ],
        'invoice-refund-requested' => [
            'title'          =>
                'Refund Requested (Admin)',
            'category'       => 'invoice',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'invoice_number',
                'refund_amount', 'invoice_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Client requested a refund (admin notification)',
        ],
        'invoice-refund-request-received' => [
            'title'          =>
                'Refund Request Received',
            'category'       => 'invoice',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'invoice_number',
                'refund_amount', 'invoice_public_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Acknowledgment to the client that a refund request was received',
        ],
        'invoice-refund-approved' => [
            'title'          =>
                'Refund Approved',
            'category'       => 'invoice',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'invoice_number',
                'refund_amount', 'receipt_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Refund approved and processed',
        ],
        'invoice-refund-denied' => [
            'title'          =>
                'Refund Denied',
            'category'       => 'invoice',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'invoice_number',
                'refund_reason',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Refund request denied',
        ],
        'invoice-recurring-generated' => [
            'title'          =>
                'Recurring Invoice Generated (Admin)',
            'category'       => 'invoice',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'invoice_number',
                'invoice_total', 'invoice_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => false,
            ],
            'description'    =>
                'Recurring invoice generated and sent (admin notification)',
        ],
        'invoice-ready-review' => [
            'title'          =>
                'Invoice Ready - Review (Admin)',
            'category'       => 'invoice',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'proposal_title',
                'invoice_number', 'invoice_total',
                'invoice_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'A one-time invoice is ready and held for review (admin notification)',
        ],
        'credit-note-issued-client' => [
            'title'          =>
                'Credit Note Issued (Client)',
            'category'       => 'invoice',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'credit_amount',
                'invoice_number', 'invoice_public_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'A credit note was issued to the client',
        ],
        'credit-note-issued-admin' => [
            'title'          =>
                'Credit Note Issued (Admin)',
            'category'       => 'invoice',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label', 'credit_amount',
                'invoice_number', 'invoice_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'A credit note was issued automatically (admin notification)',
        ],

        // -- Engagement ---------------------

        'survey-request' => [
            'title'          =>
                'Survey Request',
            'category'       => 'engagement',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name', 'survey_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Feedback survey sent',
        ],
        'survey-completed' => [
            'title'          =>
                'Survey Completed',
            'category'       => 'engagement',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label',
                'survey_response_link',
                'survey_score',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Client submitted survey response (admin notification)',
        ],
        'survey-followup' => [
            'title'          =>
                'Survey Follow-up',
            'category'       => 'engagement',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name',
                'survey_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Survey follow-up nudge',
        ],
        'testimonial-request' => [
            'title'          =>
                'Testimonial Request',
            'category'       => 'engagement',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name',
                'testimonial_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Testimonial request sent',
        ],
        'testimonial-submitted' => [
            'title'          =>
                'Testimonial Submitted',
            'category'       => 'engagement',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'client_full_label',
                'testimonial_admin_link',
                'testimonial_rating_stars',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Client submitted testimonial',
        ],
        'testimonial-followup' => [
            'title'          =>
                'Testimonial Follow-up',
            'category'       => 'engagement',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name',
                'testimonial_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => true,
            ],
            'description'    =>
                'Testimonial follow-up nudge',
        ],
    ];

    /**
     * Every entry with its audience ('internal', to staff;
     * 'external', to a client) and its content file base.
     *
     * @return array<string, array>
     */
    public static function all(): array
    {
        $all = [];

        foreach (self::REGISTRY as $slug => $entry) {
            $entry['audience'] = $entry['recipient_type'] === 'admin' ? 'internal' : 'external';
            $entry['file']     = __DIR__ . '/StockNotifiers/' . $slug;

            $all[$slug] = $entry;
        }

        return $all;
    }
}
