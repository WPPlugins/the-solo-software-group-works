<?php
// src/Service/MarketingOptinService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Public\MarketingOptinController;
use TSSG\Works\Data\MergeTags;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Model\ClientActivityLog;
use TSSG\Works\Model\ConsentRecord;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Notifications\SentNotifierLog;
use TSSG\Works\Utils\ClientIp;

/**
 * Marketing opt-in service (GDPR mode).
 *
 * Companion to SmsOptinService. Marketing consent is per
 * recipient: residential clients are individuals and carry it
 * themselves, while each contact under a commercial client
 * consents independently. The opt-in and unsubscribe pages are
 * reached by the record's own public_token, so no separate
 * token is minted.
 *
 * generateAndSend() sends the standalone email-marketing-optin
 * email
 * (the admin "Send opt-in" pill). New clients are not handled
 * here: their opt-in link rides inside the welcome email
 * (WelcomeClientTrigger), so they get one email instead of two.
 *
 * grant()/revoke() flip consent, stamp the audit columns, and
 * write the consent ledger; the public opt-in and unsubscribe
 * controllers route through them so proof-of-consent is recorded
 * in one place. The columns describe the current state and are
 * lost with the record; the ledger row is the evidence that
 * outlives it.
 *
 * marketing_optin_requested_at records that a request went out,
 * separate from marketing_optin_at, which records the answer. The
 * status pill reads it to say Resend instead of offering a first
 * send that already happened.
 */
final class MarketingOptinService
{
    /**
     * Build the opt-in URL for the record and dispatch the
     * email-marketing-optin email. The record is a residential client
     * or a contact; the link and the email both target it.
     *
     * @param AbstractClient|Contact $record Recipient to opt in
     * @param AbstractClient         $client Parent client (context)
     */
    public static function generateAndSend(
        object $record,
        AbstractClient $client
    ): bool {
        if (empty($record->email)) {
            return false;
        }

        $url = MarketingOptinController::urlForRecipient($record);
        if ($url === '') {
            return false;
        }

        $target = $record instanceof AbstractClient
            ? $record->asDirectRecipient()
            : $record;

        $results = NotificationService::dispatch(
            slug:          'email-marketing-optin',
            recipient:     $target,
            objects:       ['client' => $client],
            extraCtx:      array_merge(
                ['marketing_optin_link' => $url],
                MergeTags::directRecipientContext($target)
            ),
            forceChannels: ['email']
        );

        $sent = (bool) ($results['email'] ?? false);

        if ($sent) {
            // Marks that this recipient has been asked, which is what
            // drives Resend on the pill. Independent of the answer.
            $record->marketing_optin_requested_at = current_time('mysql');
            $record->save();

            SentNotifierLog::record(SentNotifierLog::MARKETING);

            $label = trim((string) ($record->email ?? ''))
                ?: trim((string) ($client->title ?? ''))
                ?: 'recipient';

            ActivityLog::recordAdmin(
                $client,
                ClientActivityLog::ACTION_MARKETING_OPTIN_REQUESTED,
                'Marketing opt-in request sent to ' . $label,
                ['target_type' => $record instanceof Contact ? 'contact' : 'client',
                 'target_id'   => (int) $record->id,
                 'email'       => $record->email,
                 'links'       => [ActivityLog::link(
                     'client',
                     (int) $client->id,
                     trim((string) ($client->title ?? '')) ?: $label,
                     ['client_type' => $client->type ?? 'residential']
                 )]]
            );
        }

        return $sent;
    }

    /**
     * Subscribe a record. Stamps the consent columns and records
     * the event in the ledger.
     *
     * @param AbstractClient|Contact $record
     */
    public static function grant(object $record, ConsentEvidence $evidence): bool
    {
        // Already subscribed: a repeated POST writes no second ledger row.
        if ((int) ($record->marketing_optin ?? 0) === 1) {
            return true;
        }

        $record->marketing_optin    = 1;
        $record->marketing_optin_at = current_time('mysql');
        $record->marketing_optin_ip = $evidence->ip ?: (ClientIp::get() ?? '');

        $saved = $record->save();

        if ($saved) {
            ConsentLedger::record(
                ConsentRecord::TYPE_MARKETING,
                ConsentRecord::EVENT_GRANTED,
                $record,
                $evidence
            );
            self::logActivity($record, true, $evidence);
        }

        return $saved;
    }

    /**
     * Unsubscribe a record. Clears the consent stamp, which is
     * why the ledger row matters: nothing on the record survives
     * to show the unsubscribe was honoured.
     *
     * @param AbstractClient|Contact $record
     */
    public static function revoke(object $record, ConsentEvidence $evidence): bool
    {
        // Already unsubscribed: a repeated POST writes no second ledger row.
        if ((int) ($record->marketing_optin ?? 1) === 0) {
            return true;
        }

        $record->marketing_optin    = 0;
        $record->marketing_optin_at = null;
        $record->marketing_optin_ip = null;

        $saved = $record->save();

        if ($saved) {
            ConsentLedger::record(
                ConsentRecord::TYPE_MARKETING,
                ConsentRecord::EVENT_REVOKED,
                $record,
                $evidence
            );
            self::logActivity($record, false, $evidence);
        }

        return $saved;
    }

    /**
     * The client's timeline says a subscribe or an unsubscribe, as it
     * says a text opt-in or opt-out (SmsOptinService::recordConsentEvent()):
     * the ledger row is the proof, the activity is where a person reads
     * it. Both pages that reach here are the client's own, so the
     * client is the actor; a contact's answer is written on its client.
     *
     * @param AbstractClient|Contact $record
     */
    private static function logActivity(object $record, bool $granted, ConsentEvidence $evidence): void
    {
        $client = $record instanceof AbstractClient
            ? $record
            : AbstractClient::resolveById((int) ($record->client_id ?? 0));

        if (!$client instanceof AbstractClient) {
            return;
        }

        $label = trim((string) ($record->email ?? ''))
            ?: trim((string) ($client->title ?? ''))
            ?: 'recipient';

        ActivityLog::record(
            $client,
            $granted ? ClientActivityLog::ACTION_MARKETING_OPTIN_GRANTED : ClientActivityLog::ACTION_MARKETING_OPTIN_REVOKED,
            $label . ($granted ? ' subscribed to marketing email (' : ' unsubscribed from marketing email (') . $evidence->describe() . ')',
            ['target_type' => $record instanceof Contact ? 'contact' : 'client',
             'target_id'   => (int) $record->id,
             'ip'          => $evidence->ip ?: null,
             'links'       => [ActivityLog::link(
                 'client',
                 (int) $client->id,
                 $label,
                 ['client_type' => $client->type ?? 'residential']
             )]],
            'client',
            (int) $client->id
        );
    }
}
