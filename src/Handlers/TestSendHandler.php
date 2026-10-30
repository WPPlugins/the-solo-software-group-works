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
use TSSG\Works\Service\NotificationService;

/**
 * Send a test of the current notifier template to the
 * logged-in admin. Thin wrapper around
 * NotificationService::test() -- the service handles model
 * load, sample context, render, dispatch, and log writing.
 *
 * model_class was accepted and ignored while notifiers were the
 * only thing worth previewing. It now routes: campaigns render
 * through their own service, because their bodies carry promo
 * offers and audience-free sample context that the notifier path
 * knows nothing about. Both land on the operator's own channels
 * via NotificationService::testRendered.
 *
 * The class is read through requireModelClass, which undoes the
 * slashes WordPress adds to POST input. Read raw, the escaped
 * name matches nothing, so every campaign test fell through to
 * the notifier path and looked up a template by the campaign's
 * id: a missing template read as "Template not found", and one
 * that happened to share the id was sent instead.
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

    public static function handle(): array
    {
        $modelId    = self::requireInt('model_id');
        $modelClass = self::requireModelClass();

        $result = is_a($modelClass, Campaign::class, true) && class_exists(CampaignSendService::class)
            ? CampaignSendService::test($modelId)
            : NotificationService::test($modelId);

        if (!$result['success']) {
            throw new AjaxException(
                'Send failed: ' . ($result['error'] ?? 'Unknown')
            );
        }

        $label = $result['recipient'] ?? 'your inbox';

        return ['message' => 'Test sent to ' . $label];
    }
}
