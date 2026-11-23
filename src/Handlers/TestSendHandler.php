<?php
// src/Handlers/TestSendHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\Campaign;
use TSSG\Works\Crm\Service\CampaignSendService;
use TSSG\Works\Model\AbstractMessage;
use TSSG\Works\Service\NotificationService;

/**
 * Send a test of the notifier template or the campaign on the page
 * to the person who asked. Thin wrapper: NotificationService::test()
 * and CampaignSendService::test() load, render over sample context
 * and send through NotificationService::testRendered(), which is
 * what keeps a test on the asker's own channels.
 *
 * A campaign renders through its own service, because its body
 * carries a promo offer and audience-free sample context that the
 * notifier path knows nothing about.
 *
 * The tier is the tier of what is tested (security pass 5, D17): a
 * campaign is a Works Manager's, as sending it is, and a notifier
 * template stays a Works Admin's. capability() reads it from the
 * posted class and handle() routes on the same class, refusing a
 * class that is neither, so no class can lower the tier of a test
 * it does not lead to. Before, any class but a campaign fell through
 * to the notifier path, which a per-class tier would have opened.
 *
 * The class is read through requireModelClass, which undoes the
 * slashes WordPress adds to POST input and refuses a class of an app
 * the person may not enter. Read raw, the escaped name matched
 * nothing, so every campaign test fell through to the notifier path
 * and looked up a template by the campaign's id.
 */
final class TestSendHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_test_send_template';
    }

    protected static function actions(): array
    {
        return ['tssg_test_send_template' => 'handle'];
    }

    /**
     * The posted model's own tier (Access::capabilityForModel()): a
     * campaign's for a campaign, a notifier's for a template. A
     * missing or unknown class fails closed to the admin tier, and
     * the action then reports the real error.
     */
    protected static function capability(): string
    {
        return self::capabilityFromPostedModel();
    }

    public static function handle(): array
    {
        $modelId    = self::requireInt('model_id');
        $modelClass = self::requireModelClass();

        if (is_a($modelClass, Campaign::class, true) && class_exists(CampaignSendService::class)) {
            $result = CampaignSendService::test($modelId);
        } elseif (is_a($modelClass, AbstractMessage::class, true)) {
            $result = NotificationService::test($modelId);
        } else {
            throw new AjaxException('Only a notifier or a campaign sends a test.');
        }

        if (!$result['success']) {
            throw new AjaxException(
                'Send failed: ' . ($result['error'] ?? 'Unknown')
            );
        }

        $label = $result['recipient'] ?? 'your inbox';

        return ['message' => 'Test sent to ' . $label];
    }
}
