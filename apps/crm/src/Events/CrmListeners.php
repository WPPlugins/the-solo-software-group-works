<?php
// src/Events/CrmListeners.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Events;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Triggers\RequestSmsOptinTrigger;
use TSSG\Works\Crm\Triggers\WelcomeClientTrigger;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Notifications\NotificationSuppression;

/**
 * The CRM's subscribers to the legacy hooks, bound through
 * CrmApp::listeners() (EVENTS.md, The six existing hooks). The
 * queue's terminal hooks go straight to
 * CampaignSendService::onQueueRowFinished(); the draft promotion
 * comes here.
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
}
