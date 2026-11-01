<?php
// src/Settings/SettingKeys.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Settings;

defined('ABSPATH') || exit;

/**
 * Central list of all setting keys used in the CRM.
 */
final class SettingKeys
{
    // =============================================
    // CATEGORIES (for tabbed interface)
    // =============================================
    const CATEGORY_INTERNAL      = 'internal';
    const CATEGORY_COMPANY       = 'company';
    const CATEGORY_BILLING       = 'billing';
    const CATEGORY_DOCUMENTS     = 'documents';
    const CATEGORY_INTEGRATIONS  = 'integrations';
    const CATEGORY_COMMUNICATION = 'communication';
    const CATEGORY_SYSTEM        = 'system';
    const CATEGORY_AI            = 'ai';

    // =============================================
    // INTERNAL SETTINGS
    // =============================================
    const SETUP_COMPLETED = 'setup_completed';
    const WIZARD_PROGRESS = 'wizard_progress';
    const NOTIFIERS_REVIEWED = 'notifiers_reviewed';

    // =============================================
    // COMPANY DETAILS
    // =============================================
    const COMPANY_NAME        = 'company_name';
    const COMPANY_LEGAL_NAME  = 'company_legal_name';
    const COMPANY_LOGO_URL    = 'company_logo_url';
    const COMPANY_STREET      = 'company_street';
    const COMPANY_STREET_2    = 'company_street_2';
    const COMPANY_CITY        = 'company_city';
    const COMPANY_STATE       = 'company_state';
    const COMPANY_ZIP         = 'company_zip';
    const COMPANY_COUNTRY     = 'company_country';
    const COMPANY_PHONE       = 'company_phone';
    const COMPANY_EIN_TIN     = 'company_ein_tin';
    const DEFAULT_COUNTRY     = 'default_country';
    const OWNER_USER_ID       = 'owner_user_id';
  
    // =============================================
    // CLIENT BILLING
    // =============================================
    const DEFAULT_CURRENCY       = 'default_currency';
    const NUMBER_FORMAT          = 'number_format';
    const CURRENCY_POSITION      = 'currency_position';
    const MULTI_CURRENCY_ENABLED = 'multi_currency_enabled';
    const TAX_ENABLED            = 'tax_enabled';
    const TAX_RATE               = 'tax_rate';
    const DEPOSIT_DEFAULT_TYPE   = 'deposit_default_type';
    const DEPOSIT_DEFAULT_AMOUNT = 'deposit_default_amount';
    const DEPOSIT_DEFAULT_DUE    = 'deposit_default_due';

    // =============================================
    // DOCUMENT SETTINGS
    // =============================================
    const THANK_YOU_NOTE       = 'thank_you_note';
    const PAYMENT_INSTRUCTIONS = 'payment_instructions';
    const TERMS_GENERAL        = 'terms_general';
    const TERMS_ESTIMATE       = 'terms_estimate';
    const TERMS_QUOTE          = 'terms_quote';
    const TERMS_CUSTOM         = 'terms_custom';
    const TERMS_SERVICE_PLAN   = 'terms_service_plan';
    const TERMS_INVOICE        = 'terms_invoice';

    // =============================================
    // PROPOSAL DEFAULTS
    // =============================================
    const DEFAULT_EXPIRY_DAYS    = 'default_expiry_days';
    const DEFAULT_FOLLOWUP_DAYS  = 'default_followup_days';
    const DEFAULT_EXPIRY_REMINDER_DAYS = 'default_expiry_reminder_days';

    // =============================================
    // INVOICE DEFAULTS
    // =============================================
    const DEFAULT_DUE_DATE_PRESET = 'default_due_date_preset';

    // =============================================
    // INVOICE: LATE FEES (Billing tab)
    // =============================================
    const LATE_FEE_TYPE       = 'late_fee_type';
    const LATE_FEE_AMOUNT     = 'late_fee_amount';
    const LATE_FEE_GRACE_DAYS = 'late_fee_grace_days';
    const LATE_FEE_RECURRING  = 'late_fee_recurring';
    const LATE_FEE_CAP        = 'late_fee_cap';

    // =============================================
    // INVOICE: REFUND POLICY (Billing tab)
    // =============================================
    const CLIENT_REFUND_ENABLED = 'client_refund_enabled';
    const REFUND_WINDOW_DAYS    = 'refund_window_days';
    const ALLOW_PARTIAL_REFUNDS = 'allow_partial_refunds';
    const REFUND_AUTO_APPROVE   = 'refund_auto_approve';

    // =============================================
    // INVOICE: RECURRING (Billing tab)
    // =============================================
    const CARRY_FORWARD_ENABLED        = 'carry_forward_enabled';

    // =============================================
    // SERVICE CONTRACTS (Billing tab)
    // =============================================
    // RENEWAL_TERM doubles as the on/off switch: 'none' means
    // contracts do not renew, and RENEWAL_MODE is then moot.
    const RENEWAL_TERM = 'renewal_term';
    const RENEWAL_MODE = 'renewal_mode';

    // =============================================
    // INVOICE: OVERDUE REMINDERS (Billing tab)
    // =============================================
    const OVERDUE_REMINDER_ENABLED  = 'overdue_reminder_enabled';
    const OVERDUE_REMINDER_SCHEDULE = 'overdue_reminder_schedule';

    // =============================================
    // INVOICE: NOTIFICATION PRIVACY (Communication tab)
    // =============================================
    const INCLUDE_LINE_DETAILS_IN_NOTIFICATIONS = 'include_line_details_in_notifications';

    // =============================================
    // INTEGRATIONS (API Keys)
    // =============================================
    const STRIPE_PUBLISHABLE_KEY = 'stripe_publishable_key';
    const STRIPE_SECRET_KEY      = 'stripe_secret_key';
    const STRIPE_WEBHOOK_SECRET  = 'stripe_webhook_secret';
    const TWILIO_ACCOUNT_SID     = 'twilio_account_sid';
    const TWILIO_AUTH_TOKEN       = 'twilio_auth_token';
    const TWILIO_FROM_PHONE       = 'twilio_from_phone';
    const MMS_NOTIFIERS_ENABLED         = 'mms_notifiers_enabled';

    /**
     * Last known toll-free verification status, cached by
     * TwilioVerifyHandler. Read at render to decide whether the
     * submission kit still has a job; a live API call during page
     * load would put a Twilio round trip in front of the tab.
     */
    const TWILIO_TFV_STATUS             = 'twilio_tfv_status';
    const MMS_COMPLIANCE_FOOTER_ENABLED = 'mms_compliance_footer_enabled';
    const MMS_COMPLIANCE_FOOTER_TEXT    = 'mms_compliance_footer_text';

    // =============================================
    // CLIENT ENGAGEMENT & COMMUNICATION
    // =============================================
    const EMAIL_FROM_NAME            = 'email_from_name';
    const EMAIL_FROM_ADDRESS         = 'email_from_address';
    const EMAIL_REPLY_TO             = 'email_reply_to';
    const EMAIL_FOOTER_TEMPLATE      = 'email_footer_template';
    const EMAIL_SIGNOFF_DEFAULT      = 'email_signoff_default';
    const ENABLE_TESTIMONIALS               = 'enable_testimonials';
    const TESTIMONIAL_DELAY_DAYS            = 'testimonial_delay_days';
    const TESTIMONIAL_FOLLOWUP_DAYS         = 'testimonial_followup_days';
    const TESTIMONIAL_RECURRING_TRIGGER_MODE = 'testimonial_recurring_trigger_mode';
    const TESTIMONIAL_COOLDOWN_DAYS         = 'testimonial_cooldown_days';
    const TESTIMONIAL_PROMO_MODE            = 'testimonial_promo_mode';
    const TESTIMONIAL_PROMO_TEMPLATE_ID     = 'testimonial_promo_template_id';
    const ENABLE_CUSTOMER_SURVEYS           = 'enable_customer_surveys';
    const SURVEY_DELAY_DAYS                 = 'survey_delay_days';
    const SURVEY_FOLLOWUP_DAYS              = 'survey_followup_days';
    const SURVEY_RECURRING_TRIGGER_MODE     = 'survey_recurring_trigger_mode';
    const ENABLE_AUTO_WELCOME        = 'enable_auto_welcome';
    const VERIFY_TOKEN_EXPIRY_HOURS  = 'verify_token_expiry_hours';
    const SMS_SERVICE_CONSENT_TEXT   = 'sms_service_consent_text';
    const SMS_MARKETING_CONSENT_TEXT = 'sms_marketing_consent_text';
    const PRIVACY_POLICY_URL         = 'privacy_policy_url';

    /**
     * Governs both channels. It decided only whether a new client
     * started subscribed to email while it was called
     * marketing_consent_mode; it now also decides whether SMS
     * consent may rest on a business attestation, and the old
     * name understated its reach. See ConsentRegion.
     */
    const CONSENT_REGION_MODE        = 'consent_region_mode';

    // =============================================
    // SMS CONSENT (Communication tab)
    // =============================================
    const SMS_OPTIN_TOKEN_EXPIRY_HOURS = 'sms_optin_token_expiry_hours';

    /**
     * Whether the welcome email carries the promotional SMS ask.
     * It rides inside the welcome rather than sending its own
     * message, so turning it off suppresses a block, not an
     * email. The service-tier ask is not gated by it: a record at
     * none cannot be texted at all.
     */
    const SMS_MARKETING_AUTO_REQUEST   = 'sms_marketing_auto_request';

    /**
     * The business attestation quartet: the owner's standing
     * representation that customers are told, at intake, that
     * they will be texted. Mirrors the managed AI acknowledgement
     * keys deliberately, so a reader who knows one knows the
     * other. See SmsAttestation.
     */
    const SMS_ATTESTATION_ACCEPTED = 'sms_attestation_accepted';
    const SMS_ATTESTATION_AT       = 'sms_attestation_at';
    const SMS_ATTESTATION_BY       = 'sms_attestation_by';
    const SMS_ATTESTATION_VERSION  = 'sms_attestation_version';

    // =============================================
    // SYSTEM SETTINGS
    // =============================================
    const LOG_RETENTION_DAYS         = 'log_retention_days';
    const SOFT_DELETE_RETENTION_DAYS = 'soft_delete_retention_days';
    const DRAFT_RETENTION_HOURS      = 'draft_retention_hours';
    const PROXY_MODE                 = 'proxy_mode';
    const PROXY_TRUSTED              = 'proxy_trusted';
    const PROXY_DETECTED             = 'proxy_detected';
    // Read by uninstall.php straight from the settings table; the
    // enable_ prefix is what makes the save handler treat it as a
    // boolean.
    const DELETE_DATA_ON_UNINSTALL   = 'enable_delete_on_uninstall';

    // =============================================
    // AI ASSISTANT
    // =============================================
    const AI_ENABLED                  = 'ai_enabled';
    const AI_PREFERRED_MODEL          = 'ai_preferred_model';
    const AI_BUSINESS_TYPE            = 'ai_business_type';
    const AI_BUSINESS_SERVICES        = 'ai_business_services';
    const AI_SERVICE_AREA             = 'ai_service_area';
    const AI_TONE                     = 'ai_tone';
    const AI_EXTRA_CONTEXT            = 'ai_extra_context';
    const AI_SMS_INBOUND_ENABLED      = 'ai_sms_inbound_enabled';
    const AI_DAILY_PROMPT_LIMIT_ADMIN = 'ai_daily_prompt_limit_admin';
    const AI_DAILY_PROMPT_LIMIT_USER  = 'ai_daily_prompt_limit_user';
    const AI_RATE_LIMIT_PER_MINUTE    = 'ai_rate_limit_per_minute';
    const AI_SMS_COMMITTED_ENABLED    = 'ai_sms_committed_enabled';

    // AI app connections (the mcp channel). ENABLED and the three
    // ACK keys are written only by AiConnectorAdminHandler, which
    // records the disclosure beside the switch; the rest are
    // ordinary AI-tab autosave settings.
    const AI_CONNECTOR_ENABLED               = 'ai_connector_enabled';
    const AI_CONNECTOR_ACK_AT                = 'ai_connector_ack_at';
    const AI_CONNECTOR_ACK_BY                = 'ai_connector_ack_by';
    const AI_CONNECTOR_ACK_VERSION           = 'ai_connector_ack_version';
    const AI_CONNECTOR_COMMITTED_ENABLED     = 'ai_connector_committed_enabled';
    const AI_CONNECTOR_OTHER_CLIENTS_ENABLED = 'ai_connector_other_clients_enabled';
    const AI_CONNECTOR_KEYS_ENABLED          = 'ai_connector_keys_enabled';
    const AI_CONNECTOR_MINUTE_LIMIT          = 'ai_connector_minute_limit';
    const AI_CONNECTOR_DAILY_LIMIT           = 'ai_connector_daily_limit';

    // =============================================
    // AI PROVIDER MODE AND KEYS (AI tab, driver seam)
    // =============================================
    const AI_PROVIDER_MODE = 'ai_provider_mode';
    const AI_KEYS_PROVIDER = 'ai_keys_provider';
    const AI_KEY_ANTHROPIC = 'ai_key_anthropic';
    const AI_KEY_OPENAI    = 'ai_key_openai';
    const AI_KEY_GEMINI    = 'ai_key_gemini';
    const AI_KEY_GROQ      = 'ai_key_groq';
    const AI_KEY_XAI       = 'ai_key_xai';

    // Cached managed role map from the Worker /ping route.
    // Derived, non-secret state written by ManagedRouting.
    const AI_MANAGED_ROUTING = 'ai_managed_routing';

    // Managed mode disclosure. Managed sends client data to a
    // third party, which makes the admin a controller adding a
    // processor, so the tier alone cannot switch it on. These
    // three record that someone was told and said yes: when,
    // which user, and which version of the disclosure they saw.
    // Written only by ManagedAiConsentHandler.
    const AI_MANAGED_ACK_AT       = 'ai_managed_ack_at';
    const AI_MANAGED_ACK_BY       = 'ai_managed_ack_by';
    const AI_MANAGED_ACK_VERSION  = 'ai_managed_ack_version';

    // Which way it was answered. Separate from ACK_AT because a
    // decline still answers the question: without it the prompt
    // would return on every login for someone who deliberately
    // chose their own keys.
    const AI_MANAGED_ACK_ACCEPTED = 'ai_managed_ack_accepted';

    // =============================================
    // LICENSING
    // =============================================
    // Written and read only by the Pro plugin's license code; the
    // free edition ships the settings table whole and never touches them.
    const LICENSE_KEY               = 'license_key';
    const LICENSE_INSTALL_ID        = 'license_install_id';
    const LICENSE_INSTALL_API_TOKEN = 'license_install_api_token';
    const LICENSE_UID               = 'license_uid';
    const LICENSE_STATE             = 'license_state';
    const INSTALLED_VERSION         = 'installed_version';
    const UPDATED_FROM              = 'updated_from';
    // 'free' or 'pro': the edition that last completed UpgradeRunner's
    // catch-up, so a switch between editions runs it like an update.
    const INSTALLED_EDITION         = 'installed_edition';

    // =============================================
    // SECRET WHITELIST
    // =============================================

    /**
     * Keys encrypted at rest by SettingsRepository through the
     * Crypt utility. Whitelisted values decrypt on read; a value
     * that cannot decrypt reads as empty, so a host salt rotation
     * degrades to a re-enter prompt, never a fatal.
     */
    /**
     * Stand-in rendered instead of a stored secret, with the last
     * four characters kept so a field still identifies which key
     * is in it. A submitted value equal to a mask means the field
     * was never edited, and SettingsRepository leaves the stored
     * secret alone.
     */
    const SECRET_MASK_PREFIX = '________';

    const SECRET_KEYS = [
        self::STRIPE_SECRET_KEY,
        self::STRIPE_WEBHOOK_SECRET,
        self::TWILIO_AUTH_TOKEN,
        self::AI_KEY_ANTHROPIC,
        self::AI_KEY_OPENAI,
        self::AI_KEY_GEMINI,
        self::AI_KEY_GROQ,
        self::AI_KEY_XAI,
        self::LICENSE_KEY,
        self::LICENSE_INSTALL_API_TOKEN,
    ];
}
