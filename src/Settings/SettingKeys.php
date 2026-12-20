<?php
// src/Settings/SettingKeys.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Settings;

defined('ABSPATH') || exit;

/**
 * Every setting key core and the apps store, as string constants in
 * one place (ARCHITECTURE.md, Core-only: splitting them is churn with
 * no gate to catch a mistake). The Books block is read by the ledger
 * services and AfApp::settingKeys().
 */
final class SettingKeys
{
    // -- Categories (for the tabbed interface)

    const CATEGORY_INTERNAL      = 'internal';
    const CATEGORY_COMPANY       = 'company';
    const CATEGORY_BILLING       = 'billing';
    const CATEGORY_DOCUMENTS     = 'documents';
    const CATEGORY_INTEGRATIONS  = 'integrations';
    const CATEGORY_COMMUNICATION = 'communication';
    const CATEGORY_SYSTEM        = 'system';
    const CATEGORY_AI            = 'ai';

    // -- Internal settings

    const SETUP_COMPLETED = 'setup_completed';
    const WIZARD_PROGRESS = 'wizard_progress';
    // Not now on an app's setup offer, one key per app
    // (app_setup_declined_af), for the whole site: written by
    // AppSetupHandler, deleted by the app's own Finish, read by
    // Apps::setupDeclined().
    const APP_SETUP_DECLINED_PREFIX = 'app_setup_declined_';
    const NOTIFIERS_REVIEWED = 'notifiers_reviewed';
    // A Works Admin's dismissal of the Library's Suggested from your
    // invoices panel, for everyone; written by the CRM's
    // ItemSuggestions::hide() and never through the settings save.
    const ITEM_SUGGESTIONS_HIDDEN = 'item_suggestions_hidden';
    // The layouts a move keeps (MOVE.md, Layouts), JSON: a header
    // row's signature => the list it is, which column is which, and
    // who made it. Written by MoveHandler when a person picks the
    // columns, and by the assistant's reading once a person confirms
    // it; read when a file is staged. Never through the settings save.
    const MOVE_LAYOUTS = 'move_layouts';

    // -- Company details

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
  
    // -- Client billing

    const DEFAULT_CURRENCY       = 'default_currency';
    const NUMBER_FORMAT          = 'number_format';
    const CURRENCY_POSITION      = 'currency_position';
    const MULTI_CURRENCY_ENABLED = 'multi_currency_enabled';
    const TAX_ENABLED            = 'tax_enabled';
    const TAX_RATE               = 'tax_rate';
    const DEPOSIT_DEFAULT_TYPE   = 'deposit_default_type';
    const DEPOSIT_DEFAULT_AMOUNT = 'deposit_default_amount';
    const DEPOSIT_DEFAULT_DUE    = 'deposit_default_due';

    // -- Document settings

    const THANK_YOU_NOTE       = 'thank_you_note';
    const PAYMENT_INSTRUCTIONS = 'payment_instructions';
    const TERMS_GENERAL        = 'terms_general';
    const TERMS_ESTIMATE       = 'terms_estimate';
    const TERMS_QUOTE          = 'terms_quote';
    const TERMS_CUSTOM         = 'terms_custom';
    const TERMS_SERVICE_PLAN   = 'terms_service_plan';
    const TERMS_INVOICE        = 'terms_invoice';

    // -- Proposal defaults

    const DEFAULT_EXPIRY_DAYS    = 'default_expiry_days';
    const DEFAULT_FOLLOWUP_DAYS  = 'default_followup_days';
    const DEFAULT_EXPIRY_REMINDER_DAYS = 'default_expiry_reminder_days';

    // -- Invoice defaults

    const DEFAULT_DUE_DATE_PRESET = 'default_due_date_preset';

    // -- Invoice: late fees (Billing tab)

    const LATE_FEE_TYPE       = 'late_fee_type';
    const LATE_FEE_AMOUNT     = 'late_fee_amount';
    const LATE_FEE_GRACE_DAYS = 'late_fee_grace_days';
    const LATE_FEE_RECURRING  = 'late_fee_recurring';
    const LATE_FEE_CAP        = 'late_fee_cap';

    // -- Invoice: refund policy (Billing tab)

    const CLIENT_REFUND_ENABLED = 'client_refund_enabled';
    const REFUND_WINDOW_DAYS    = 'refund_window_days';
    const ALLOW_PARTIAL_REFUNDS = 'allow_partial_refunds';
    const REFUND_AUTO_APPROVE   = 'refund_auto_approve';

    // -- Invoice: recurring (Billing tab)

    const CARRY_FORWARD_ENABLED        = 'carry_forward_enabled';

    // -- Service contracts (Billing tab)

    // RENEWAL_TERM doubles as the on/off switch: 'none' means
    // contracts do not renew, and RENEWAL_MODE is then moot.
    const RENEWAL_TERM = 'renewal_term';
    const RENEWAL_MODE = 'renewal_mode';

    // -- Invoice: overdue reminders (Billing tab)

    const OVERDUE_REMINDER_ENABLED  = 'overdue_reminder_enabled';
    const OVERDUE_REMINDER_SCHEDULE = 'overdue_reminder_schedule';

    // -- Invoice: notification privacy (Communication tab)

    const INCLUDE_LINE_DETAILS_IN_NOTIFICATIONS = 'include_line_details_in_notifications';

    // -- Integrations (API keys)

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

    // -- Client engagement and communication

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

    // -- SMS consent (Communication tab)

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

    // -- System settings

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

    // -- Mail (MAIL.md)

    // The mailbox automatic mail leaves through, by its row's id.
    // Mail\Mailboxes writes it, never the settings save.
    const MAIL_AUTOMATIC_MAILBOX = 'mail_automatic_mailbox';
    // What one mailbox may send in an hour (MAIL.md, Pacing).
    const MAIL_HOURLY_LIMIT      = 'mail_hourly_limit';
    // When Mail setup's Finish was pressed, and the wizard's own
    // state until then, one JSON value. Mail\MailSetup writes both,
    // never the settings save.
    const MAIL_SETUP_COMPLETED   = 'mail_setup_completed';
    const MAIL_SETUP_PROGRESS    = 'mail_setup_progress';
    // The shared mailbox replies to automatic mail land in, by its
    // row's id (MAIL.md, decision 46). While one is named, automatic
    // mail carries its address as the Reply-To and nothing else.
    // Mail\Mailboxes writes it, never the settings save.
    const MAIL_MAIN_MAILBOX      = 'mail_main_mailbox';
    // A mailbox for each new teammate (MAIL.md, Part 4): the roles
    // that get one the moment they are given, as a list of role
    // slugs, and how its name is made from the person's own.
    const MAIL_NEW_MEMBER_ROLES  = 'mail_new_member_roles';
    const MAIL_ADDRESS_PATTERN   = 'mail_address_pattern';
    // Moving and backups (MAIL.md, Part 15): how often each mailbox's
    // export is written to the private uploads tree (never, monthly or
    // weekly; never until a business chooses), how many are kept, and
    // the days the words of unfiled email are kept before they are
    // fetched again on the next open.
    const MAIL_BACKUP_SCHEDULE   = 'mail_backup_schedule';
    const MAIL_BACKUP_KEEP       = 'mail_backup_keep';
    const MAIL_CACHE_DAYS        = 'mail_cache_days';
    // The extras (MAIL.md, Part 14): the after-hours reply's switch
    // and the hours it keeps, one JSON value read by Mail\AfterHours
    // (days 1 for Monday to 7 for Sunday, a start and an end), and
    // the morning digest's switch. Each starts off.
    const MAIL_AFTER_HOURS_ENABLED = 'mail_after_hours_enabled';
    const MAIL_HOURS               = 'mail_hours_json';
    const MAIL_DIGEST_ENABLED      = 'mail_digest_enabled';

    // -- AI assistant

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

    // -- AI provider mode and keys (AI tab, driver seam)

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

    // -- Licensing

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

    // -- Books: the ledger (the Books repo's modules/ledger.md 13)

    // The three the Accounting tab edits, listed in AfApp::settingKeys().
    const AF_FISCAL_YEAR_START         = 'af_fiscal_year_start';
    const AF_BOOKS_START_DATE          = 'af_books_start_date';
    const AF_DEFAULT_INCOME_ACCOUNT_ID = 'af_default_income_account_id';
    // Written by the period service, the reconciliation task and the
    // Books setup wizard only, never through the generic settings
    // save; the cursor is one JSON value holding the four streams.
    const AF_LOCK_DATE       = 'af_lock_date';
    const AF_BILLING_CURSOR  = 'af_billing_cursor';
    const AF_SETUP_COMPLETED = 'af_setup_completed';

    // -- Books: the receipt inbox (the Books repo's modules/expenses.md 13)

    // The Accounting tab's Receipt inbox section, listed in
    // AfApp::settingKeys(); the signing key is a secret (SECRET_KEYS).
    const AF_RECEIPT_INBOX_PROVIDER    = 'af_receipt_inbox_provider';
    const AF_RECEIPT_INBOX_SIGNING_KEY = 'af_receipt_inbox_signing_key';
    const AF_RECEIPT_INBOX_BLOCKLIST   = 'af_receipt_inbox_blocklist';
    // The addresses and domains whose mail is read on arrival, beside
    // the team's own; anyone else's waits unread for a person.
    const AF_RECEIPT_INBOX_ALWAYS_READ = 'af_receipt_inbox_always_read';
    // Minted by the Books receipt handler's rotate action and never
    // written through the generic settings save; shown as the webhook
    // URL, never as itself, and encrypted at rest (SECRET_KEYS).
    const AF_RECEIPT_INBOX_TOKEN       = 'af_receipt_inbox_token';

    // -- Secret whitelist

    /**
     * Keys encrypted at rest by SettingsRepository through the
     * Crypt utility. Whitelisted values decrypt on read; a value
     * that cannot decrypt reads as empty, so a host salt rotation
     * degrades to a re-enter prompt, never a fatal.
     */
    /**
     * The leader of the stand-in a settings field held for a stored
     * secret until 3.0.0, before its last four characters. A saved
     * key is drawn as words now (x-tssg.secret-input), but a page
     * drawn before the update can still post a stand-in back, and
     * SettingsRepository leaves the stored secret alone when it does.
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
        self::AF_RECEIPT_INBOX_SIGNING_KEY,
        self::AF_RECEIPT_INBOX_TOKEN,
    ];

    /**
     * The saved secrets a Works Admin may remove from their own field
     * (x-tssg.secret-input's Remove), each with the name the question
     * before it uses. An empty field never clears a key, so Remove is
     * the one way off for these; SettingsSaveHandler refuses it for
     * any other key. Twilio's token and the license key are left out,
     * since each page has its own way off (Detach, Deactivate), as is
     * the inbox token, which is rotated and never removed.
     */
    const REMOVABLE_SECRETS = [
        self::STRIPE_SECRET_KEY            => 'Stripe secret key',
        self::STRIPE_WEBHOOK_SECRET        => 'Stripe webhook signing secret',
        self::AI_KEY_ANTHROPIC             => 'Anthropic key',
        self::AI_KEY_OPENAI                => 'OpenAI key',
        self::AI_KEY_GEMINI                => 'Gemini key',
        self::AI_KEY_GROQ                  => 'Groq key',
        self::AI_KEY_XAI                   => 'xAI key',
        self::AF_RECEIPT_INBOX_SIGNING_KEY => 'receipt inbox signing key',
    ];
}
