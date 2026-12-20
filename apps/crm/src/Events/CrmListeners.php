<?php
// src/Events/CrmListeners.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Events;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\ClientActivityLog;
use TSSG\Works\Crm\Model\ResidentialClient;
use TSSG\Works\Crm\Repository\ContactRepository;
use TSSG\Works\Crm\Triggers\RequestSmsOptinTrigger;
use TSSG\Works\Crm\Triggers\WelcomeClientTrigger;
use TSSG\Works\Events\Mail\MailBounced;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Notifications\NotificationSuppression;

/**
 * The CRM's subscribers, bound through CrmApp::listeners(): the
 * legacy hooks (EVENTS.md, The six existing hooks) and the one
 * event of core's the CRM listens for, an address marked bounced.
 * The queue's terminal hooks go straight to
 * CampaignSendService::onQueueRowFinished(); the draft promotion
 * and the bounce come here.
 */
final class CrmListeners
{
    /**
     * tssg_draft_promoted, fired by AbstractModel::save() when a
     * draft meets its criteria on an update. For a client: the
     * client_created event, then the welcome and the SMS opt-in
     * request. The event is a fact and always goes out; the two
     * sends stand down for a suppressed caller (a bulk import
     * promoting hundreds of drafts, an assistant write that must
     * reach no client), which offers the welcome as an explicit
     * choice afterwards through WelcomeClientTrigger::queue(). Both
     * triggers return void and report themselves to SentNotifierLog
     * for the AJAX handler to read on the way out. The welcome
     * carries the marketing opt-in link in GDPR mode; the SMS
     * opt-in is keyed on the phone and gets its own request.
     */
    public static function onDraftPromoted(AbstractModel $model): void
    {
        if (!$model instanceof AbstractClient) {
            return;
        }

        CrmEvents::clientCreated($model);

        if (NotificationSuppression::suppressed()) {
            return;
        }

        WelcomeClientTrigger::handle($model);

        if (class_exists(RequestSmsOptinTrigger::class)) {
            RequestSmsOptinTrigger::handle($model);
        }
    }

    /**
     * An address was marked bounced (core's MAIL.md, Part 8,
     * Bounces): a mail server said it is dead. Every client and
     * contact that keeps the address loses its verified mark, since
     * what was verified takes no mail now, and each one's client is
     * told in its activity with the server's words. The warning
     * under the address is not kept here. The status row reads the
     * mark itself (Components\ContactStatus), so it shows on a
     * record made after the bounce too.
     */
    public static function onMailBounced(MailBounced $event): void
    {
        $told = [];

        foreach (ResidentialClient::repo()->findAllByEmail($event->address) as $client) {
            self::unverify($client);

            $told[(int) $client->id] = $client;
        }

        foreach ((new ContactRepository())->findByEmail($event->address) as $contact) {
            self::unverify($contact);

            $clientId          = (int) $contact->client_id;
            $told[$clientId] ??= AbstractClient::resolveById($clientId);
        }

        // One line a client, though the address may be the client's
        // own and a contact's of the same client at once.
        foreach (array_filter($told) as $client) {
            self::recordBounce($client, $event);
        }
    }

    /** A bounced address is no verified address. */
    private static function unverify(object $record): void
    {
        if (empty($record->email_verified_at)) {
            return;
        }

        $record->email_verified_at = null;
        $record->save();
    }

    private static function recordBounce(AbstractClient $client, MailBounced $event): void
    {
        $title = trim((string) ($client->title ?? ''));
        $words = trim($event->words);

        ActivityLog::record(
            $client,
            ClientActivityLog::ACTION_EMAIL_BOUNCED,
            'Email to ' . $event->address . ($title !== '' ? ' (' . $title . ')' : '') . ' bounced.'
                . ($words !== '' ? ' The mail server answered: ' . $words : ''),
            [
                'email' => $event->address,
                'links' => $title !== ''
                    ? [ActivityLog::link('client', (int) $client->id, $title, ['client_type' => $client->type ?? 'residential'])]
                    : [],
            ]
        );
    }
}
