<?php
// src/Bootstrap/Enqueue/GlobalAssets.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap\Enqueue;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Ajax;
use TSSG\Works\Handlers\AIPromptHandler;
use TSSG\Works\Handlers\BugReportHandler;
use TSSG\Works\Handlers\ManagedAiConsentHandler;
use TSSG\Works\Handlers\SmsAttestationHandler;

/**
 * Global admin assets loaded on every Works page.
 *
 * Core CSS framework, the bundled typefaces, admin header bar,
 * the generic dismissible.js hook, and the centralized
 * tssgNonces map that provides granular per-handler
 * nonces to every JS file on the page.
 */
final class GlobalAssets
{
    public static function load(): void
    {
        // WordPress chrome. Enqueued first, in the head, so the toolbar
        // and admin menu never flash before they are hidden. Paid
        // channel only: the free build strips the sheet and keeps
        // WordPress's toolbar and admin menu around its pages.
        if (is_readable(TSSG_WORKS_PLUGIN_DIR . 'assets/css/admin/wp-chrome.css')) {
            AssetConfig::style('tssg-wp-chrome', 'wp-chrome.css');
        }

        
        AssetConfig::style('tssg-admin', 'admin.css');
        AssetConfig::style('tssg-components', 'components.css', ['tssg-admin']);

        // Bundled typefaces (assets/fonts/), never a font CDN.
        AssetConfig::style('tssg-fonts', 'fonts.css', [], 'shared');

        AssetConfig::style('tssg-admin-header', 'header.css', ['tssg-components']);

        // header.js reads TSSGDom for the modal scroll lock and for the
        // shared outside-click dismissal its dropdowns register with, so
        // dom-core is declared ahead of it rather than left to ordering.
        AssetConfig::script('tssg-dom-core',     'dom-core.js', ['jquery']);
        AssetConfig::script('tssg-admin-header', 'header.js',   ['jquery', 'tssg-dom-core']);
        AssetConfig::localize('tssg-admin-header', 'tssgHeaderData', ['ajaxurl' => admin_url('admin-ajax.php')]);

        // Centralized nonce map: every JS file reads its
        // handler nonce from this object by WP action name.
        // save-core.js posts through TSSGAjax, whose nonce(action)
        // reads tssgNonces[action] and sends '' when it is unmapped.
        AssetConfig::localize(
            'tssg-admin-header',
            'tssgNonces',
            self::nonceMap()
        );

        // Shared cores (must load before any consumer). ajax-core depends on
        // header.js for TSSGModal; toast-core and file-core are standalone.
        // modal-swipe depends on dom-core for lockBodyScroll, enqueued with
        // the header above. list-ops-core wraps TSSGAjax for the
        // list-mutation surface used by paginated-search, edit-trash-banner,
        // header, list-tabs, activity-refresh, and dismissible.
        AssetConfig::script('tssg-ajax-core',     'ajax-core.js',     ['tssg-admin-header']);
        AssetConfig::script('tssg-toast-core',    'toast-core.js',    ['jquery']);
        AssetConfig::script('tssg-undo-core',     'undo-core.js',     ['jquery', 'tssg-toast-core']);
        AssetConfig::script('tssg-modal-swipe',   'modal-swipe.js',   ['jquery', 'tssg-dom-core']);
        AssetConfig::script('tssg-file-core',     'file-core.js',     [], 'shared');
        AssetConfig::script('tssg-list-ops-core', 'list-ops-core.js', ['jquery', 'tssg-ajax-core']);
        AssetConfig::script('tssg-view-refresh-core', 'view-refresh-core.js', ['jquery', 'tssg-ajax-core']);

        // Generic dismissible hook
        AssetConfig::script('tssg-dismissible', 'dismissible.js', ['jquery', 'tssg-list-ops-core']);

        // Managed AI disclosure. Global rather than settings-only:
        // it opens on the dashboard, off a license activation on
        // the System tab, and off the provider toggle on the AI
        // tab, and the toggle interceptor has to be listening
        // before the first click lands anywhere.
        if (class_exists(ManagedAiConsentHandler::class)) {
            AssetConfig::script(
                'tssg-managed-ai-consent', 'managed-ai-consent.js',
                ['jquery', 'tssg-dom-core', 'tssg-ajax-core']
            );
        }

        // SMS attestation. Global for the same reason: it opens
        // from the Twilio section, from the wizard's Connections
        // step, and off a credential save that happens over AJAX
        // on a page rendered before the credentials existed.
        if (class_exists(SmsAttestationHandler::class)) {
            AssetConfig::script(
                'tssg-sms-attestation', 'sms-attestation.js',
                ['jquery', 'tssg-dom-core', 'tssg-ajax-core']
            );
        }

        // Native-button navigation (data-nav-href): for the one
        // control that navigates and must also be disabled. Every
        // other page-to-page control is an anchor (components.css,
        // Anchor controls).
        AssetConfig::script('tssg-nav-button', 'nav-button.js', ['jquery']);

        // Bug reporting. The form-modal harness is global so the report
        // modal works on every page; it is also enqueued per-page where
        // other modals use it, and WP dedupes by handle. It loads after
        // modal-swipe: a modal bound with history joins its overlay
        // stack, and every form modal checks the stack's Escape mark.
        AssetConfig::script('tssg-form-modal', 'form-modal.js', ['jquery', 'tssg-dom-core', 'tssg-modal-swipe']);
        if (class_exists(BugReportHandler::class)) {
            AssetConfig::style('tssg-bug-report', 'bug-report.css', ['tssg-components']);
            AssetConfig::script(
                'tssg-bug-report', 'bug-report.js',
                ['jquery', 'tssg-ajax-core', 'tssg-form-modal']
            );
        }

        // AI assistant pill and sheet
        if (class_exists(AIPromptHandler::class)) {
            AssetConfig::style('tssg-ai-widget', 'ai-widget.css', ['tssg-components']);
            AssetConfig::script('tssg-ai-widget', 'ai-widget.js', ['jquery', 'tssg-ajax-core', 'tssg-dom-core']);
        }
    }

    /**
     * Flat map of WP AJAX action name to its handler's
     * granular nonce token. Key = the `action` value JS
     * sends in $.post. Value = wp_create_nonce(handler
     * nonceAction return value). Core's rows are the literal
     * below; each installed app's nonces() adds its own as
     * action => nonce action, minted the same way.
     *
     * Multi-action handlers share a single nonce, so
     * multiple keys may map to the same token.
     */
    private static function nonceMap(): array
    {
        $map = [
            // -- Public AJAX (AbstractPublicAjaxHandler::NONCE_ACTION).
            // Not an action: TSSGAjax sends it as _tssg_nonce on every
            // call, so a handler that serves client pages and the
            // admin alike holds the page nonce whoever the caller is.
            'tssg_public_ajax' => wp_create_nonce('tssg_public_ajax'),

            // -- Save-flow (HandlesSaveSequence)
            'tssg_autosave_field'        => wp_create_nonce('tssg_model_save'),
            'tssg_autosave_setting'      => wp_create_nonce('tssg_settings_save'),
            'tssg_autosave_user_setting' => wp_create_nonce('tssg_user_settings_save'),

            // -- Install wizard flow
            'tssg_wizard_progress'   => wp_create_nonce('tssg_wizard'),
            'tssg_wizard_audience'   => wp_create_nonce('tssg_wizard'),
            'tssg_wizard_skip'       => wp_create_nonce('tssg_wizard'),
            'tssg_wizard_finish'     => wp_create_nonce('tssg_wizard'),
            'tssg_wizard_env'        => wp_create_nonce('tssg_wizard'),
            'tssg_wizard_permalinks' => wp_create_nonce('tssg_wizard'),

            // -- An app's setup offer (Not now)
            'tssg_app_setup_decline' => wp_create_nonce('tssg_app_setup'),

            // -- Mail setup's flow, and a mailbox's own actions
            'tssg_mail_setup_progress' => wp_create_nonce('tssg_mail_setup'),
            'tssg_mail_setup_locate'   => wp_create_nonce('tssg_mail_setup'),
            'tssg_mail_setup_status'   => wp_create_nonce('tssg_mail_setup'),
            'tssg_mail_setup_finish'   => wp_create_nonce('tssg_mail_setup'),
            'tssg_mailbox_servers'     => wp_create_nonce('tssg_mailbox'),
            'tssg_mailbox_connect'     => wp_create_nonce('tssg_mailbox'),
            'tssg_mailbox_test'        => wp_create_nonce('tssg_mailbox'),
            'tssg_mailbox_automatic'   => wp_create_nonce('tssg_mailbox'),
            'tssg_mailbox_disconnect'  => wp_create_nonce('tssg_mailbox'),
            'tssg_mail_host_create'    => wp_create_nonce('tssg_mail_host'),
            'tssg_mail_host_password'  => wp_create_nonce('tssg_mail_host'),
            'tssg_mail_host_confirm'   => wp_create_nonce('tssg_mail_host'),
            'tssg_mail_checkup_run'    => wp_create_nonce('tssg_mail_checkup'),

            // -- File handlers
            'tssg_upload_file'      => wp_create_nonce('tssg_file_upload'),
            'tssg_detach_file'      => wp_create_nonce('tssg_file_action'),
            'tssg_reattach_file'    => wp_create_nonce('tssg_file_action'),
            'tssg_update_file_meta' => wp_create_nonce('tssg_file_action'),

            // -- Utility
            'tssg_zip_lookup'           => wp_create_nonce('tssg_zip_lookup'),
            'tssg_dismiss'              => wp_create_nonce('tssg_dismiss'),
            'tssg_bug_report'           => wp_create_nonce('tssg_bug_report'),
            'tssg_set_team_role'        => wp_create_nonce('tssg_team_roles'),
            'tssg_set_field_grant'      => wp_create_nonce('tssg_team_roles'),
            'tssg_set_app_grant'        => wp_create_nonce('tssg_team_roles'),
            'tssg_disable_team_feed'    => wp_create_nonce('tssg_team_roles'),
            'tssg_staff_optin_toggle'   => wp_create_nonce('tssg_staff_optin'),
            'tssg_staff_optin_send_all' => wp_create_nonce('tssg_staff_optin'),

            // Handler registration alone is not enough. Without a
            // map entry TSSGAjax.post sends an empty nonce and
            // every call fails verification, which is how the
            // staff opt-in work lost an afternoon.
            'tssg_sms_attestation_accept'   => wp_create_nonce('tssg_sms_attestation'),
            'tssg_sms_attestation_decline'  => wp_create_nonce('tssg_sms_attestation'),
            'tssg_sms_attestation_apply'    => wp_create_nonce('tssg_sms_attestation'),
            'tssg_sms_attestation_withdraw' => wp_create_nonce('tssg_sms_attestation'),
            'tssg_notifier_promo_ack'       => wp_create_nonce('tssg_notifier_promo_ack'),
            'tssg_twilio_detach'            => wp_create_nonce('tssg_verify_twilio'),

            // -- Import / export
            'tssg_import_stage'        => wp_create_nonce('tssg_import'),
            'tssg_import_run'          => wp_create_nonce('tssg_import'),
            'tssg_import_finalize'     => wp_create_nonce('tssg_import'),
            'tssg_import_errors'       => wp_create_nonce('tssg_import'),
            'tssg_import_welcome'      => wp_create_nonce('tssg_import'),
            'tssg_import_single_parse' => wp_create_nonce('tssg_import'),
            'tssg_export_stream'       => wp_create_nonce('tssg_export'),
            'tssg_export_preflight'    => wp_create_nonce('tssg_export'),

            // -- The move from another product
            'tssg_move_stage'    => wp_create_nonce('tssg_move'),
            'tssg_move_assign'   => wp_create_nonce('tssg_move'),
            'tssg_move_run'      => wp_create_nonce('tssg_move'),
            'tssg_move_finalize' => wp_create_nonce('tssg_move'),
            'tssg_move_report'   => wp_create_nonce('tssg_move'),
            // Read this file with AI: the reading, and Looks right.
            'tssg_move_layout_read' => wp_create_nonce('tssg_move_layout'),
            'tssg_move_layout_keep' => wp_create_nonce('tssg_move_layout'),

            // -- Calendar (one action, routed by action_type)
            'tssg_calendar' => wp_create_nonce('tssg_calendar'),

            // -- Dashboard: the person's order for its panels
            'tssg_dashboard_order'       => wp_create_nonce('tssg_dashboard'),
            'tssg_dashboard_order_reset' => wp_create_nonce('tssg_dashboard'),

            // -- Messaging
            'tssg_send_notifier'          => wp_create_nonce('tssg_send_notifier'),
            'tssg_test_send_template'     => wp_create_nonce('tssg_test_send_template'),
            // ResetToDefaultHandler dispatches single + bulk under one nonce.
            'tssg_reset_default'          => wp_create_nonce('tssg_reset_default'),
            'tssg_reset_template_default' => wp_create_nonce('tssg_reset_default'),
            'tssg_bulk_reset_default'     => wp_create_nonce('tssg_reset_default'),
            'tssg_reset_all_defaults'     => wp_create_nonce('tssg_reset_default'),
            'tssg_bulk_resend'            => wp_create_nonce('tssg_bulk_resend'),
            'tssg_bulk_cancel_queue'      => wp_create_nonce('tssg_bulk_cancel_queue'),
            'tssg_activity_refresh'       => wp_create_nonce('tssg_activity_refresh'),

            // -- Settings
            'tssg_verify_twilio'   => wp_create_nonce('tssg_verify_twilio'),
            'tssg_cron_run'        => wp_create_nonce('tssg_cron_action'),
            'tssg_cron_regenerate' => wp_create_nonce('tssg_cron_action'),
            'tssg_update_check'    => wp_create_nonce('tssg_update'),

            // -- ListHandler (per-action nonces, standalone)
            'tssg_list_partial'     => wp_create_nonce('tssg_list_partial'),
            'tssg_list_delete'      => wp_create_nonce('tssg_list_delete'),
            'tssg_list_bulk_delete' => wp_create_nonce('tssg_list_bulk_delete'),
            'tssg_list_bot_search'  => wp_create_nonce('tssg_bot_search'),
            'tssg_list_restore'     => wp_create_nonce('tssg_list_restore'),
            'tssg_list_hard_delete' => wp_create_nonce('tssg_list_hard_delete'),
            'tssg_list_counts'      => wp_create_nonce('tssg_list_counts'),
            'tssg_list_tab_counts'  => wp_create_nonce('tssg_list_counts'),

            // -- AI assistant, AI settings, AI app connections
            'tssg_ai_prompt'                 => wp_create_nonce('tssg_ai_prompt'),
            'tssg_ai_reset'                  => wp_create_nonce('tssg_ai_prompt'),
            'tssg_omni_refresh'              => wp_create_nonce('tssg_omni_refresh'),
            'tssg_ai_undo'                   => wp_create_nonce('tssg_ai_undo'),
            'tssg_ai_confirm'                => wp_create_nonce('tssg_ai_confirm'),
            'tssg_ai_connection_test'        => wp_create_nonce('tssg_ai_connection_test'),
            'tssg_ai_connector_revoke'       => wp_create_nonce('tssg_ai_connector'),
            'tssg_ai_connector_create_key'   => wp_create_nonce('tssg_ai_connector'),
            'tssg_ai_connector_enable'       => wp_create_nonce('tssg_ai_connector_admin'),
            'tssg_ai_connector_disable'      => wp_create_nonce('tssg_ai_connector_admin'),
            'tssg_ai_connector_selftest'     => wp_create_nonce('tssg_ai_connector_admin'),
            'tssg_ai_connector_admin_revoke' => wp_create_nonce('tssg_ai_connector_admin'),
            'tssg_ai_connector_revoke_all'   => wp_create_nonce('tssg_ai_connector_admin'),
            'tssg_ai_usage_refresh'          => wp_create_nonce('tssg_ai_usage_refresh'),
            'tssg_managed_ai_accept'         => wp_create_nonce('tssg_managed_ai_consent'),
            'tssg_managed_ai_decline'        => wp_create_nonce('tssg_managed_ai_consent'),
            'tssg_report_explain'            => wp_create_nonce('tssg_report_explain'),

            // -- License
            'tssg_license_activate'   => wp_create_nonce('tssg_license'),
            'tssg_license_deactivate' => wp_create_nonce('tssg_license'),
            'tssg_license_recheck'    => wp_create_nonce('tssg_license'),
        ];

        // Each installed app's actions, minted the same way.
        foreach (Apps::merged('nonces') as $action => $nonceAction) {
            $map[$action] = wp_create_nonce($nonceAction);
        }

        // A nonce is minted only for an action a handler this build
        // carries registers. The free build strips whole handlers, and
        // a map that still named their actions would advertise
        // endpoints the build does not have; the page nonce is the one
        // key that is not an action.
        $registered = array_fill_keys(Ajax::registeredActions(), true);
        $registered['tssg_public_ajax'] = true;

        return array_intersect_key($map, $registered);
    }
}
